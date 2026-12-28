<?php

namespace Tests\Feature\Kesiswaan;

use App\Models\AuditLog;
use App\Models\Madrasah;
use App\Models\Pegawai;
use App\Models\PengajuanMutasiMasuk;
use App\Models\PenugasanJabatan;
use App\Models\RiwayatMutasi;
use App\Models\Rombel;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** SRS Bab 10 poin 31 — retensi pengajuan mutasi masuk yang ditolak. */
class RetensiPengajuanDitolakTest extends TestCase
{
    use RefreshDatabase;

    private array $sekolah;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sekolah = $this->madrasahBaru();
    }

    private function madrasahBaru(): array
    {
        $id = Madrasah::factory()->create()->id_madrasah;
        $tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027']);
        $tingkat = TingkatPendidikan::firstOrCreate(['nama_tingkat' => 'Kelas 7'], ['urutan' => 1]);
        [$ops, $kamad] = Pegawai::factory()->count(2)->create(['id_madrasah' => $id])->all();
        foreach ([[$ops, 'Operator Kesiswaan'], [$kamad, 'Kepala Madrasah']] as [$pegawai, $jabatan]) {
            PenugasanJabatan::create([
                'id_pegawai' => $pegawai->id_pegawai, 'jenis_jabatan' => $jabatan,
                'id_tahun' => $tahun->id_tahun, 'tanggal_mulai' => '2026-07-01', 'status' => 'Aktif',
            ]);
        }
        $rombel = Rombel::create([
            'id_madrasah' => $id, 'nama_rombel' => '7-A', 'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $ops->id_pegawai, 'id_tahun' => $tahun->id_tahun,
        ]);

        return compact('tahun', 'rombel', 'ops', 'kamad');
    }

    private function ajukan(?array $sekolah = null): string
    {
        $sekolah ??= $this->sekolah;

        return $this->actingAs($sekolah['ops'], 'sanctum')->postJson('/api/v1/mutasi', [
            'jenis_mutasi' => 'Masuk', 'sekolah_asal' => 'MI Asal', 'sekolah_tujuan' => 'MTs Ini',
            'no_surat_mutasi' => '01/MI/2026', 'tanggal_mutasi' => '2026-08-01', 'alasan' => 'Pindah domisili',
            'id_tahun_ajaran' => $sekolah['tahun']->id_tahun, 'id_rombel_tujuan' => $sekolah['rombel']->id_rombel,
            'nama_lengkap' => 'Calon Siswa', 'tempat_lahir' => 'Malang', 'tanggal_lahir' => '2012-01-01',
            'jenis_kelamin' => 'L', 'agama' => 'Islam', 'nama_ibu_kandung' => 'Ibu',
        ])->assertCreated()->json('data.id_mutasi');
    }

    private function putuskan(string $id, string $aksi, ?array $sekolah = null): void
    {
        $sekolah ??= $this->sekolah;
        $this->actingAs($sekolah['kamad'], 'sanctum')->postJson("/api/v1/persetujuan/mutasi/{$id}/{$aksi}")->assertOk();
    }

    private function jalankan(): void
    {
        $this->artisan('mutasi:hapus-data-ditolak')->assertSuccessful();
    }

    private function mutasi(string $id): RiwayatMutasi
    {
        return RiwayatMutasi::withoutGlobalScopes()->findOrFail($id);
    }

    private function adaPengajuan(string $idMutasi): bool
    {
        return PengajuanMutasiMasuk::withoutGlobalScopes()->where('id_mutasi', $idMutasi)->exists();
    }

    public function test_data_calon_terhapus_60_hari_setelah_ditolak(): void
    {
        $this->freezeSecond();
        $id = $this->ajukan();
        $this->putuskan($id, 'tolak');
        $ditolak = $this->mutasi($id);

        $this->travel(60)->days();
        $this->jalankan();

        $this->assertFalse($this->adaPengajuan($id));
        $sisa = $this->mutasi($id);
        foreach (['alasan', 'sekolah_asal', 'sekolah_tujuan', 'no_surat_mutasi'] as $kolom) {
            $this->assertNull($sisa->$kolom, $kolom);
        }
        $this->assertSame('Ditolak', $sisa->status_persetujuan);
        $this->assertSame($this->sekolah['kamad']->id_pegawai, $sisa->disetujui_oleh);
        $this->assertEquals($ditolak->tanggal_persetujuan, $sisa->tanggal_persetujuan);
        $this->assertEquals($ditolak->tanggal_mutasi, $sisa->tanggal_mutasi);
    }

    public function test_salinan_data_pribadi_di_audit_log_dikosongkan(): void
    {
        $id = $this->ajukan();
        $this->putuskan($id, 'tolak');
        $idPengajuan = PengajuanMutasiMasuk::withoutGlobalScopes()->where('id_mutasi', $id)->value('id_pengajuan');
        $isi = [
            'alasan' => 'Pindah domisili', 'sekolah_asal' => 'MI Asal', 'no_surat_mutasi' => '01/MI/2026',
            'status_persetujuan' => 'Ditolak', 'disetujui_oleh' => $this->sekolah['kamad']->id_pegawai,
        ];
        $catat = fn (string $tabel, string $idRecord, array $data) => AuditLog::create([
            'id_user' => $this->sekolah['ops']->id_pegawai, 'nama_tabel' => $tabel, 'id_record' => $idRecord,
            'aksi' => 'Update', 'data_sebelum' => $data, 'data_sesudah' => $data,
        ]);
        $logMutasi = $catat('riwayat_mutasi', $id, $isi);
        $logPengajuan = $catat('pengajuan_mutasi_masuk', $idPengajuan, ['nama_lengkap' => 'Calon Siswa']);

        $this->travel(61)->days();
        $this->jalankan();

        $sisa = ['status_persetujuan' => 'Ditolak', 'disetujui_oleh' => $this->sekolah['kamad']->id_pegawai];
        $this->assertEquals($sisa, $logMutasi->fresh()->data_sebelum);
        $this->assertEquals($sisa, $logMutasi->fresh()->data_sesudah);
        $this->assertNull($logPengajuan->fresh()->data_sebelum);
        $this->assertNull($logPengajuan->fresh()->data_sesudah);
        $this->assertSame($this->sekolah['ops']->id_pegawai, $logPengajuan->fresh()->id_user);
    }

    public function test_belum_60_hari_menunggu_dan_disetujui_tidak_tersentuh(): void
    {
        $this->freezeSecond();
        $menunggu = $this->ajukan();
        $disetujui = $this->ajukan();
        $this->putuskan($disetujui, 'setujui');
        $baruDitolak = $this->ajukan();
        $this->travel(1)->days();
        $this->putuskan($baruDitolak, 'tolak');

        // Menunggu dan disetujui sudah berumur 60 hari; penolakan baru 59 hari.
        $this->travel(59)->days();
        $this->jalankan();

        foreach ([$menunggu, $disetujui, $baruDitolak] as $id) {
            $this->assertSame('Pindah domisili', $this->mutasi($id)->alasan);
            $this->assertSame('MI Asal', $this->mutasi($id)->sekolah_asal);
        }
        $this->assertTrue($this->adaPengajuan($menunggu));
        $this->assertTrue($this->adaPengajuan($baruDitolak));
    }

    public function test_berlaku_untuk_semua_madrasah_dan_aman_diulang(): void
    {
        // Dibuat sebelum request pertama agar tidak mewarisi tenant aktif.
        $lain = $this->madrasahBaru();
        $idLain = $this->ajukan($lain);
        $this->putuskan($idLain, 'tolak', $lain);
        $id = $this->ajukan();
        $this->putuskan($id, 'tolak');

        $this->travel(61)->days();
        $this->jalankan();
        $this->jalankan();

        foreach ([$id, $idLain] as $idMutasi) {
            $this->assertFalse($this->adaPengajuan($idMutasi));
            $this->assertNull($this->mutasi($idMutasi)->alasan);
            $this->assertSame('Ditolak', $this->mutasi($idMutasi)->status_persetujuan);
        }
    }

    public function test_dijadwalkan_harian(): void
    {
        $this->app->make(Kernel::class)->bootstrap();

        $jadwal = collect($this->app->make(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'mutasi:hapus-data-ditolak'));

        $this->assertNotNull($jadwal);
        $this->assertSame('0 0 * * *', $jadwal->expression);
    }
}
