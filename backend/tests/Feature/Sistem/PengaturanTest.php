<?php

namespace Tests\Feature\Sistem;

use App\Models\JadwalPelajaran;
use App\Models\Madrasah;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\PenugasanJabatan;
use App\Models\ProfilMadrasah;
use App\Models\Rombel;
use App\Models\SesiTatapMuka;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use App\Services\SesiTatapMukaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PengaturanTest extends TestCase
{
    use RefreshDatabase;

    private Madrasah $madrasah;
    private TahunAjaran $tahun;
    private Pegawai $admin;
    private Pegawai $kamad;
    private Pegawai $guru;

    protected function setUp(): void
    {
        parent::setUp();

        $this->madrasah = Madrasah::factory()->create();
        $id = $this->madrasah->id_madrasah;
        $this->tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027', 'status_aktif' => true]);

        $this->admin = Pegawai::factory()->create(['id_madrasah' => $id]);
        $this->jabatan($this->admin, 'Admin Madrasah');

        $this->kamad = Pegawai::factory()->create(['id_madrasah' => $id]);
        $this->jabatan($this->kamad, 'Kepala Madrasah');

        $this->guru = Pegawai::factory()->create(['id_madrasah' => $id, 'tugas_utama' => 'Guru']);
    }

    private function jabatan(Pegawai $pegawai, string $jenis): void
    {
        PenugasanJabatan::create([
            'id_pegawai' => $pegawai->id_pegawai,
            'jenis_jabatan' => $jenis,
            'status' => 'Aktif',
            'tanggal_mulai' => '2026-07-01',
            'id_tahun' => $this->tahun->id_tahun,
        ]);
    }

    private function buatJadwal(Pegawai $guru): JadwalPelajaran
    {
        $id = $this->madrasah->id_madrasah;
        $tingkat = TingkatPendidikan::firstOrCreate(['nama_tingkat' => 'Kelas 7'], ['urutan' => 1]);
        $rombel = Rombel::create([
            'id_madrasah' => $id,
            'nama_rombel' => '7-A',
            'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $guru->id_pegawai,
            'id_tahun' => $this->tahun->id_tahun,
        ]);
        $mapel = MataPelajaran::create([
            'id_madrasah' => $id,
            'kode_mapel' => 'MTK',
            'nama_mapel' => 'Matematika',
            'kelompok_mapel' => 'Umum',
        ]);

        return JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel,
            'id_pegawai' => $guru->id_pegawai,
            'id_mapel' => $mapel->id_mapel,
            'semester' => 'Ganjil',
            'hari' => 'Senin',
            'jam_mulai' => '07:30',
            'jam_selesai' => '09:00',
        ]);
    }

    public function test_can_get_default_pengaturan_in_snake_case(): void
    {
        $this->actingAs($this->guru, 'sanctum')
            ->getJson('/api/v1/pengaturan')
            ->assertOk()
            ->assertJsonPath('data.ambang_toleransi_terlambat_menit', 15)
            ->assertJsonPath('data.ambang_flag_digantikan_mendadak', 3)
            ->assertJsonPath('data.ambang_realisasi_jtm_persen', 80);
    }

    public function test_admin_can_update_and_autocreate_profil_madrasah(): void
    {
        $this->assertDatabaseMissing('profil_madrasah', ['id_madrasah' => $this->madrasah->id_madrasah]);

        $payload = [
            'ambang_toleransi_terlambat_menit' => 25,
            'ambang_flag_digantikan_mendadak' => 5,
            'ambang_realisasi_jtm_persen' => 70,
        ];

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pengaturan', $payload)
            ->assertOk()
            ->assertJsonPath('data.ambang_toleransi_terlambat_menit', 25)
            ->assertJsonPath('data.ambang_flag_digantikan_mendadak', 5)
            ->assertJsonPath('data.ambang_realisasi_jtm_persen', 70);

        $this->assertDatabaseHas('profil_madrasah', [
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_madrasah' => $this->madrasah->nama_madrasah,
            'kode_instansi' => $this->madrasah->npsn,
            'ambang_toleransi_terlambat_menit' => 25,
            'ambang_flag_digantikan_mendadak' => 5,
            'ambang_realisasi_jtm_persen' => 70,
        ]);
    }

    public function test_kepala_madrasah_can_update_pengaturan(): void
    {
        ProfilMadrasah::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_madrasah' => 'MTs 1',
            'kode_instansi' => 'MT01',
        ]);

        $this->actingAs($this->kamad, 'sanctum')
            ->putJson('/api/v1/pengaturan', [
                'ambang_toleransi_terlambat_menit' => 10,
                'ambang_flag_digantikan_mendadak' => 2,
                'ambang_realisasi_jtm_persen' => 90,
            ])
            ->assertOk()
            ->assertJsonPath('data.ambang_realisasi_jtm_persen', 90);

        $this->assertDatabaseHas('profil_madrasah', [
            'id_madrasah' => $this->madrasah->id_madrasah,
            'ambang_toleransi_terlambat_menit' => 10,
            'ambang_flag_digantikan_mendadak' => 2,
            'ambang_realisasi_jtm_persen' => 90,
        ]);
    }

    public function test_cannot_update_pengaturan_as_guru(): void
    {
        $this->actingAs($this->guru, 'sanctum')
            ->putJson('/api/v1/pengaturan', ['ambang_toleransi_terlambat_menit' => 20])
            ->assertForbidden();
    }

    public function test_validates_threshold_ranges(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pengaturan', [
                'ambang_toleransi_terlambat_menit' => 121,
                'ambang_flag_digantikan_mendadak' => 0,
                'ambang_realisasi_jtm_persen' => 101,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors([
                'ambang_toleransi_terlambat_menit',
                'ambang_flag_digantikan_mendadak',
                'ambang_realisasi_jtm_persen',
            ]);
    }

    public function test_pengaturan_is_isolated_per_madrasah(): void
    {
        $madrasahLain = Madrasah::factory()->create();
        $guruLain = Pegawai::factory()->create(['id_madrasah' => $madrasahLain->id_madrasah]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pengaturan', [
                'ambang_toleransi_terlambat_menit' => 30,
                'ambang_flag_digantikan_mendadak' => 6,
                'ambang_realisasi_jtm_persen' => 60,
            ])
            ->assertOk();

        $this->actingAs($guruLain, 'sanctum')
            ->getJson('/api/v1/pengaturan')
            ->assertOk()
            ->assertJsonPath('data.ambang_toleransi_terlambat_menit', 15)
            ->assertJsonPath('data.ambang_flag_digantikan_mendadak', 3)
            ->assertJsonPath('data.ambang_realisasi_jtm_persen', 80);
    }

    public function test_presensi_uses_saved_toleransi_terlambat(): void
    {
        $jadwal = $this->buatJadwal($this->guru);
        app()->instance('currentTenant', $this->madrasah);

        ProfilMadrasah::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_madrasah' => 'MTs 1',
            'kode_instansi' => 'MT01',
            'ambang_toleransi_terlambat_menit' => 30,
        ]);

        Carbon::setTestNow(Carbon::parse('2026-08-03 07:55', config('app.zona_waktu_madrasah')));

        $sesi = app(SesiTatapMukaService::class)->catatPresensi(
            jadwal: $jadwal,
            tanggal: '2026-08-03',
            idPegawaiPelaksana: $this->guru->id_pegawai,
            absensiSiswa: []
        );

        $this->assertSame('Tepat Waktu', $sesi->status_kehadiran_guru);
    }

    public function test_rekap_uses_saved_ambang_realisasi_and_digantikan_mendadak(): void
    {
        $jadwal = $this->buatJadwal($this->guru);
        Carbon::setTestNow(Carbon::parse('2026-09-05 10:00', config('app.zona_waktu_madrasah')));

        // 5 Senin di Agustus 2026: 3 hadir tepat waktu (60%), 1 digantikan mendadak, 1 tidak diinput.
        foreach (['2026-08-03', '2026-08-10', '2026-08-17'] as $tgl) {
            SesiTatapMuka::create([
                'id_jadwal' => $jadwal->id_jadwal,
                'tanggal' => $tgl,
                'id_pegawai_pelaksana' => $this->guru->id_pegawai,
                'waktu_input' => $tgl . ' 00:30:00',
                'status_kehadiran_guru' => 'Tepat Waktu',
            ]);
        }
        SesiTatapMuka::create([
            'id_jadwal' => $jadwal->id_jadwal,
            'tanggal' => '2026-08-24',
            'id_pegawai_pelaksana' => $this->admin->id_pegawai,
            'waktu_input' => '2026-08-24 00:30:00',
            'is_guru_pengganti' => true,
            'status_kehadiran_guru' => 'Digantikan Mendadak',
        ]);

        // Ambang bawaan (80%, 3x): realisasi 60% < 80% -> flagged karena realisasi rendah saja.
        $dataDefault = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/kedisiplinan/rekap?bulan=2026-08')
            ->assertOk()
            ->json('data');
        $rowDefault = collect($dataDefault)->firstWhere('id_pegawai', $this->guru->id_pegawai);

        $this->assertTrue($rowDefault['isFlagged']);
        $this->assertTrue($rowDefault['flag_realisasi_rendah']);
        $this->assertFalse($rowDefault['flag_digantikan_mendadak']);

        // Ubah ambang: realisasi 50% (aman), digantikan mendadak 1x (kena flag!).
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pengaturan', [
                'ambang_realisasi_jtm_persen' => 50,
                'ambang_flag_digantikan_mendadak' => 1,
            ])
            ->assertOk();

        $dataCustom = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/kedisiplinan/rekap?bulan=2026-08')
            ->assertOk()
            ->json('data');
        $rowCustom = collect($dataCustom)->firstWhere('id_pegawai', $this->guru->id_pegawai);

        $this->assertTrue($rowCustom['isFlagged']);
        $this->assertFalse($rowCustom['flag_realisasi_rendah']);
        $this->assertTrue($rowCustom['flag_digantikan_mendadak']);

        // Naikkan ambang digantikan mendadak ke 2x -> tidak lagi di-flag sama sekali.
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/pengaturan', [
                'ambang_flag_digantikan_mendadak' => 2,
            ])
            ->assertOk();

        $dataClean = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/kedisiplinan/rekap?bulan=2026-08')
            ->assertOk()
            ->json('data');
        $rowClean = collect($dataClean)->firstWhere('id_pegawai', $this->guru->id_pegawai);

        $this->assertFalse($rowClean['isFlagged']);
        $this->assertFalse($rowClean['flag_realisasi_rendah']);
        $this->assertFalse($rowClean['flag_digantikan_mendadak']);
    }
}
