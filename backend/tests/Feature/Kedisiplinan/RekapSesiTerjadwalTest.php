<?php

namespace Tests\Feature\Kedisiplinan;

use App\Models\HariLibur;
use App\Models\JadwalPelajaran;
use App\Models\Madrasah;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\PenugasanJabatan;
use App\Models\Rombel;
use App\Models\SesiTatapMuka;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * SRS Bab 10 poin 15: pembagi = seluruh sesi terjadwal.
 * Senin di Agustus 2026: 3, 10, 17, 24, 31.
 */
class RekapSesiTerjadwalTest extends TestCase
{
    use RefreshDatabase;

    private Madrasah $madrasah;
    private TahunAjaran $tahun;
    private Pegawai $admin;
    private Pegawai $guru;
    private JadwalPelajaran $jadwal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->madrasah = Madrasah::factory()->create();
        $id = $this->madrasah->id_madrasah;
        $this->tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027', 'status_aktif' => true]);
        $this->admin = Pegawai::factory()->create(['id_madrasah' => $id]);
        $this->jabatan($this->admin, 'Admin Madrasah');
        $this->guru = Pegawai::factory()->create(['id_madrasah' => $id, 'tugas_utama' => 'Guru']);
        $tingkat = TingkatPendidikan::create(['nama_tingkat' => 'Kelas 7', 'urutan' => 1]);
        $rombel = Rombel::create([
            'id_madrasah' => $id, 'nama_rombel' => '7-A', 'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $this->guru->id_pegawai, 'id_tahun' => $this->tahun->id_tahun,
        ]);
        $mapel = MataPelajaran::create([
            'id_madrasah' => $id, 'kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika', 'kelompok_mapel' => 'Umum',
        ]);
        $this->jadwal = JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel, 'id_pegawai' => $this->guru->id_pegawai, 'id_mapel' => $mapel->id_mapel,
            'semester' => 'Ganjil', 'hari' => 'Senin', 'jam_mulai' => '07:30', 'jam_selesai' => '09:00',
        ]);
    }

    private function jabatan(Pegawai $pegawai, string $jenis, string $mulai = '2026-07-01'): void
    {
        PenugasanJabatan::create([
            'id_pegawai' => $pegawai->id_pegawai, 'jenis_jabatan' => $jenis,
            'id_tahun' => $this->tahun->id_tahun, 'tanggal_mulai' => $mulai, 'status' => 'Aktif',
        ]);
    }

    private function sekarang(string $waktu): void
    {
        Carbon::setTestNow(Carbon::parse($waktu, config('app.zona_waktu_madrasah')));
    }

    private function hadir(string $tanggal): void
    {
        SesiTatapMuka::create([
            'id_jadwal' => $this->jadwal->id_jadwal, 'tanggal' => $tanggal,
            'id_pegawai_pelaksana' => $this->guru->id_pegawai, 'waktu_input' => $tanggal . ' 00:30:00',
            'status_kehadiran_guru' => 'Tepat Waktu',
        ]);
    }

    private function rekap(string $bulan = '2026-08'): ?array
    {
        $data = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/kedisiplinan/rekap?bulan=' . $bulan)->assertOk()->json('data');

        return collect($data)->firstWhere('id_pegawai', $this->guru->id_pegawai);
    }

    public function test_guru_yang_tidak_pernah_menginput_terbaca_nol_persen(): void
    {
        $this->sekarang('2026-09-05 10:00');

        $baris = $this->rekap();

        $this->assertSame(5, $baris['totalSesi']);
        $this->assertEquals(0, $baris['realisasiJtmPersen']);
        $this->assertTrue($baris['isFlagged']);
    }

    public function test_hari_libur_dikeluarkan_dari_pembagi(): void
    {
        $this->sekarang('2026-09-05 10:00');
        HariLibur::create([
            'id_madrasah' => $this->madrasah->id_madrasah, 'tanggal' => '2026-08-17', 'keterangan' => 'HUT RI',
        ]);
        $this->hadir('2026-08-03');

        $baris = $this->rekap();

        $this->assertSame(4, $baris['totalSesi']);
        $this->assertEquals(25, $baris['realisasiJtmPersen']);
    }

    public function test_hanya_sampai_waktu_berjalan(): void
    {
        $this->sekarang('2026-08-10 08:00'); // sesi 10 Agustus belum selesai

        $this->assertSame(1, $this->rekap()['totalSesi']);

        $this->sekarang('2026-08-10 09:00');

        $this->assertSame(2, $this->rekap()['totalSesi']);
    }

    public function test_jadwal_semester_lain_tidak_ikut_dihitung(): void
    {
        $this->sekarang('2027-02-28 10:00');

        $this->assertSame(0, $this->rekap('2027-02')['totalSesi']);
    }

    public function test_kepala_madrasah_dikecualikan(): void
    {
        $this->sekarang('2026-09-05 10:00');
        $this->jabatan($this->guru, 'Kepala Madrasah');

        $this->assertNull($this->rekap());
    }

    public function test_sesi_sebelum_menjabat_kepala_madrasah_tetap_dihitung(): void
    {
        $this->sekarang('2026-09-05 10:00');
        $this->jabatan($this->guru, 'Kepala Madrasah', '2026-08-15');

        $this->assertSame(2, $this->rekap()['totalSesi']);
    }

    public function test_guru_bk_yang_mengajar_tetap_dihitung(): void
    {
        $this->sekarang('2026-09-05 10:00');
        $this->jabatan($this->guru, 'Guru BK');

        $this->assertSame(5, $this->rekap()['totalSesi']);
    }

    private function rekapHarian(string $tanggal): array
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/sesi-tatap-muka/rekap-tanggal?tanggal=' . $tanggal)->assertOk()->json('data');
    }

    public function test_rekap_harian_kosong_pada_hari_libur(): void
    {
        HariLibur::create([
            'id_madrasah' => $this->madrasah->id_madrasah, 'tanggal' => '2026-08-17', 'keterangan' => 'HUT RI',
        ]);

        $this->assertSame(1, $this->rekapHarian('2026-08-10')['terjadwal']);
        $this->assertSame(0, $this->rekapHarian('2026-08-17')['terjadwal']);
    }

    public function test_rekap_harian_hanya_memuat_jadwal_semester_berjalan(): void
    {
        $this->assertSame(0, $this->rekapHarian('2027-01-04')['terjadwal']);
    }

    public function test_rekap_harian_tidak_memuat_jadwal_madrasah_lain(): void
    {
        $lain = Pegawai::factory()->create(['id_madrasah' => Madrasah::factory()->create()->id_madrasah]);
        $this->jabatan($lain, 'Admin Madrasah'); // penugasan_jabatan menempel pada pegawai madrasah lain
        $data = $this->actingAs($lain, 'sanctum')
            ->getJson('/api/v1/sesi-tatap-muka/rekap-tanggal?tanggal=2026-08-10');

        $data->assertOk()->assertJsonPath('data.terjadwal', 0);
    }

    public function test_tanggal_hari_libur_dikirim_tanpa_jam(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/referensi/hari-libur', ['tanggal' => '2026-08-17', 'keterangan' => 'HUT RI'])
            ->assertCreated()->assertJsonPath('data.tanggal', '2026-08-17');
    }
}
