<?php

namespace Tests\Feature\Kehadiran;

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

/** SRS Bab 10 poin 30 — Admin Madrasah menginput presensi atas nama guru. */
class InputPresensiAdminTest extends TestCase
{
    use RefreshDatabase;

    private Pegawai $admin;

    private Pegawai $guru;

    private Pegawai $guruLain;

    private JadwalPelajaran $jadwal;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();
        $id = Madrasah::factory()->create()->id_madrasah;
        $tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027', 'status_aktif' => true]);
        [$this->guru, $this->guruLain] = Pegawai::factory()->count(2)->create(['id_madrasah' => $id, 'tugas_utama' => 'Guru'])->all();
        $this->admin = Pegawai::factory()->create(['id_madrasah' => $id, 'tugas_utama' => 'Tendik']);
        PenugasanJabatan::create([
            'id_pegawai' => $this->admin->id_pegawai, 'jenis_jabatan' => 'Admin Madrasah',
            'id_tahun' => $tahun->id_tahun, 'tanggal_mulai' => '2026-07-01', 'status' => 'Aktif',
        ]);
        $tingkat = TingkatPendidikan::create(['nama_tingkat' => 'Kelas 7', 'urutan' => 1]);
        $rombel = Rombel::create([
            'id_madrasah' => $id, 'nama_rombel' => '7-A', 'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $this->guru->id_pegawai, 'id_tahun' => $tahun->id_tahun,
        ]);
        $mapel = MataPelajaran::create([
            'id_madrasah' => $id, 'kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kelompok_mapel' => 'Umum',
        ]);
        $jadwalUntuk = fn (Pegawai $p, string $hari) => JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel, 'id_pegawai' => $p->id_pegawai, 'id_mapel' => $mapel->id_mapel,
            'semester' => 'Ganjil', 'hari' => $hari, 'jam_mulai' => '07:30', 'jam_selesai' => '09:00',
        ]);
        $this->jadwal = $jadwalUntuk($this->guru, 'Senin');
        $jadwalUntuk($this->guruLain, 'Selasa');
        $this->siswa = Siswa::create([
            'id_madrasah' => $id, 'nik' => '1234567890123456', 'nisn' => '0001234567', 'nama_lengkap' => 'Siswa Uji',
            'tempat_lahir' => 'Malang', 'tanggal_lahir' => '2012-01-01', 'jenis_kelamin' => 'L', 'agama' => 'Islam',
            'nama_ibu_kandung' => 'Ibu', 'status_siswa' => 'Aktif', 'jalur_masuk' => 'PPDB Reguler',
        ]);
    }

    private function catat(Pegawai $sebagai, array $tambahan = [])
    {
        return $this->actingAs($sebagai, 'sanctum')->postJson('/api/v1/sesi-tatap-muka', $tambahan + [
            'id_jadwal' => $this->jadwal->id_jadwal, 'tanggal' => '2026-12-28',
            'absensi_siswa' => [['id_siswa' => $this->siswa->id_siswa, 'status' => 'Hadir']],
        ]);
    }

    private function atasNama(Pegawai $guru, ?string $alasan = 'Perangkat guru rusak'): array
    {
        return ['id_pegawai_pelaksana' => $guru->id_pegawai, 'alasan_input_admin' => $alasan];
    }

    public function test_alasan_wajib_bila_pelaksana_bukan_akun_yang_login(): void
    {
        foreach ([null, '   '] as $alasan) {
            $this->catat($this->admin, $this->atasNama($this->guru, $alasan))
                ->assertStatus(422)->assertJsonValidationErrors('alasan_input_admin');
        }

        $this->assertSame(0, SesiTatapMuka::count());
    }

    public function test_sesi_ditandai_diinput_oleh_admin(): void
    {
        $this->catat($this->admin, $this->atasNama($this->guru))->assertCreated()
            ->assertJsonPath('data.id_pegawai_pelaksana', $this->guru->id_pegawai)
            ->assertJsonPath('data.alasan_input_admin', 'Perangkat guru rusak');

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/sesi-tatap-muka/rekap-tanggal?tanggal=2026-12-28')
            ->assertOk()->assertJsonPath('data.daftarDetail.0.diinput_admin', true);
    }

    public function test_selain_admin_pilihan_pelaksana_dan_alasan_diabaikan(): void
    {
        $this->catat($this->guruLain, $this->atasNama($this->guru))->assertCreated()
            ->assertJsonPath('data.id_pegawai_pelaksana', $this->guruLain->id_pegawai);

        $this->assertNull(SesiTatapMuka::sole()->alasan_input_admin);
    }

    public function test_admin_menginput_atas_nama_sendiri_tidak_ditandai(): void
    {
        $this->catat($this->admin, ['alasan_input_admin' => 'tidak perlu'])->assertCreated();

        $this->assertNull(SesiTatapMuka::sole()->alasan_input_admin);
    }

    public function test_admin_hanya_boleh_mengatasnamakan_guru(): void
    {
        $tendik = Pegawai::factory()->create(['id_madrasah' => $this->admin->id_madrasah, 'tugas_utama' => 'Tendik']);

        $this->catat($this->admin, $this->atasNama($tendik))
            ->assertStatus(422)->assertJsonValidationErrors('id_pegawai_pelaksana');
    }

    public function test_koreksi_tidak_meminta_alasan_dan_tidak_mengubah_tanda_maupun_jurnal(): void
    {
        $this->catat($this->guru, ['jurnal_materi' => 'Aljabar'])->assertCreated();

        $this->catat($this->admin, ['id_pegawai_pelaksana' => $this->guru->id_pegawai, 'jurnal_materi' => 'Ditimpa'])
            ->assertCreated();

        $sesi = SesiTatapMuka::sole();
        $this->assertNull($sesi->alasan_input_admin);
        $this->assertSame('Aljabar', $sesi->jurnal_materi);
    }
}
