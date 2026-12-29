<?php

namespace Tests\Feature\Kehadiran;

use App\Models\AbsensiSiswa;
use App\Models\IzinGuru;
use App\Models\JadwalPelajaran;
use App\Models\Madrasah;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\PenugasanJabatan;
use App\Models\Rombel;
use App\Models\SesiTatapMuka;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SRS Bab 10 poin 13 — guru pengganti tidak perlu punya jadwal sendiri. */
class GuruPenggantiTest extends TestCase
{
    use RefreshDatabase;

    private const TANGGAL = '2026-12-28';

    private array $ini;

    private array $lain;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ini = $this->madrasahBaru('1111111111111111');
        $this->lain = $this->madrasahBaru('2222222222222222');
    }

    private function madrasahBaru(string $nik): array
    {
        $id = Madrasah::factory()->create()->id_madrasah;
        $tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027', 'status_aktif' => true]);
        [$guru, $pengganti] = Pegawai::factory()->count(2)->create(['id_madrasah' => $id, 'tugas_utama' => 'Guru'])->all();
        $tendik = Pegawai::factory()->create(['id_madrasah' => $id, 'tugas_utama' => 'Tendik']);
        $tingkat = TingkatPendidikan::firstOrCreate(['nama_tingkat' => 'Kelas 7'], ['urutan' => 1]);
        $rombel = Rombel::create([
            'id_madrasah' => $id, 'nama_rombel' => '7-A', 'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $guru->id_pegawai, 'id_tahun' => $tahun->id_tahun,
        ]);
        $mapel = MataPelajaran::create([
            'id_madrasah' => $id, 'kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kelompok_mapel' => 'Umum',
        ]);
        $jadwal = JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel, 'id_pegawai' => $guru->id_pegawai, 'id_mapel' => $mapel->id_mapel,
            'semester' => 'Ganjil', 'hari' => 'Senin', 'jam_mulai' => '07:30', 'jam_selesai' => '09:00',
        ]);
        $siswa = Siswa::create([
            'id_madrasah' => $id, 'nik' => $nik, 'nisn' => substr($nik, 0, 10), 'nama_lengkap' => 'Siswa Uji',
            'tempat_lahir' => 'Malang', 'tanggal_lahir' => '2012-01-01', 'jenis_kelamin' => 'L', 'agama' => 'Islam',
            'nama_ibu_kandung' => 'Ibu', 'status_siswa' => 'Aktif', 'jalur_masuk' => 'PPDB Reguler',
        ]);

        return compact('guru', 'pengganti', 'tendik', 'jadwal', 'siswa', 'rombel');
    }

    private function catat(Pegawai $sebagai, ?JadwalPelajaran $jadwal = null, ?Siswa $siswa = null)
    {
        return $this->actingAs($sebagai, 'sanctum')->postJson('/api/v1/sesi-tatap-muka', [
            'id_jadwal' => ($jadwal ?? $this->ini['jadwal'])->id_jadwal, 'tanggal' => self::TANGGAL,
            'absensi_siswa' => [['id_siswa' => ($siswa ?? $this->ini['siswa'])->id_siswa, 'status' => 'Hadir']],
        ]);
    }

    private function izinkan(): void
    {
        IzinGuru::create([
            'id_pegawai' => $this->ini['guru']->id_pegawai, 'tanggal_izin' => self::TANGGAL,
            'jenis_izin' => 'Mendesak-Darurat', 'alasan' => 'Sakit', 'saluran_pelaporan' => 'WA Pribadi Kepala Madrasah',
            'dilaporkan_pada' => self::TANGGAL.' 06:00:00', 'dicatat_oleh' => $this->ini['guru']->id_pegawai,
            'status_rekonsiliasi' => 'Tepat Waktu',
        ]);
    }

    public function test_guru_tanpa_jadwal_dapat_mencatat_dan_ditandai_mendadak_bila_tanpa_izin(): void
    {
        $this->catat($this->ini['pengganti'])->assertCreated()
            ->assertJsonPath('data.id_pegawai_pelaksana', $this->ini['pengganti']->id_pegawai)
            ->assertJsonPath('data.is_guru_pengganti', true)
            ->assertJsonPath('data.status_kehadiran_guru', 'Digantikan Mendadak');
    }

    public function test_ditandai_terjadwal_bila_ada_izin(): void
    {
        $this->izinkan();

        $this->catat($this->ini['pengganti'])->assertCreated()
            ->assertJsonPath('data.status_kehadiran_guru', 'Digantikan Terjadwal');
    }

    public function test_guru_tanpa_jadwal_dapat_membaca_jadwal_dan_sesi_madrasahnya_saja(): void
    {
        $this->catat($this->lain['guru'], $this->lain['jadwal'], $this->lain['siswa'])->assertCreated();
        $this->catat($this->ini['pengganti'])->assertCreated();
        $asing = SesiTatapMuka::where('id_jadwal', $this->lain['jadwal']->id_jadwal)->value('id_sesi');
        $sebagai = $this->actingAs($this->ini['pengganti'], 'sanctum');

        $sebagai->getJson('/api/v1/jadwal')->assertOk()->assertJsonCount(1, 'data');
        $sebagai->getJson('/api/v1/sesi-tatap-muka?tanggal='.self::TANGGAL)->assertOk()->assertJsonCount(1, 'data');
        $sebagai->getJson('/api/v1/sesi-tatap-muka/rekap-tanggal?tanggal='.self::TANGGAL)
            ->assertOk()->assertJsonPath('data.terjadwal', 1);
        $sebagai->getJson("/api/v1/sesi-tatap-muka/{$asing}")->assertNotFound();
    }

    public function test_tendik_ditolak(): void
    {
        $this->catat($this->ini['tendik'])->assertForbidden();

        $this->assertSame(0, SesiTatapMuka::count());
    }

    public function test_guru_madrasah_lain_ditolak(): void
    {
        $this->catat($this->lain['pengganti'], null, $this->lain['siswa'])->assertNotFound();

        $this->assertSame(0, SesiTatapMuka::count());
    }

    public function test_siswa_madrasah_lain_ditolak(): void
    {
        $this->catat($this->ini['pengganti'], null, $this->lain['siswa'])
            ->assertStatus(422)->assertJsonValidationErrors('absensi_siswa.0.id_siswa');
    }

    public function test_koreksi_batch_lintas_madrasah_ditolak(): void
    {
        $this->catat($this->ini['guru'])->assertCreated();
        $sesi = SesiTatapMuka::sole();
        PenugasanJabatan::create([
            'id_pegawai' => $this->lain['guru']->id_pegawai, 'jenis_jabatan' => 'Admin Madrasah',
            'id_tahun' => $this->lain['rombel']->id_tahun, 'tanggal_mulai' => '2026-07-01', 'status' => 'Aktif',
        ]);

        $this->actingAs($this->lain['guru'], 'sanctum')->postJson('/api/v1/absensi-siswa/batch', [
            'id_sesi' => $sesi->id_sesi, 'id_rombel' => $this->ini['rombel']->id_rombel, 'tanggal' => self::TANGGAL,
            'items' => [['id_siswa' => $this->ini['siswa']->id_siswa, 'status' => 'Alpa']],
        ])->assertNotFound();

        $this->assertSame('Hadir', AbsensiSiswa::sole()->status);
    }
}
