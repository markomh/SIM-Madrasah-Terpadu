<?php

namespace Tests\Feature\Kesiswaan;

use App\Models\AnggotaRombel;
use App\Models\Madrasah;
use App\Models\Pegawai;
use App\Models\PengajuanMutasiMasuk;
use App\Models\PenugasanJabatan;
use App\Models\RiwayatMutasi;
use App\Models\Rombel;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** @see docs/adr/0002-pengajuan-mutasi-masuk-terpisah-dari-siswa.md */
class MutasiMasukTest extends TestCase
{
    use RefreshDatabase;

    private const NIK = '3201010101010001';

    private Pegawai $ops;
    private Pegawai $kamad;
    private TahunAjaran $tahun;
    private Rombel $rombel;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->tahun, $this->rombel, $this->ops, $this->kamad] = $this->madrasahBaru();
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

        return [$tahun, $rombel, $ops, $kamad];
    }

    private function ajukan(array $ubah = [])
    {
        return $this->actingAs($this->ops, 'sanctum')->postJson('/api/v1/mutasi', array_merge([
            'jenis_mutasi' => 'Masuk', 'sekolah_asal' => 'MI Asal', 'tanggal_mutasi' => '2026-08-01',
            'alasan' => 'Pindah domisili', 'id_tahun_ajaran' => $this->tahun->id_tahun,
            'nama_lengkap' => 'Calon Siswa', 'tempat_lahir' => 'Malang', 'tanggal_lahir' => '2012-01-01',
            'jenis_kelamin' => 'L', 'agama' => 'Islam', 'nama_ibu_kandung' => 'Ibu',
            'nik' => self::NIK, 'id_rombel_tujuan' => $this->rombel->id_rombel,
        ], $ubah));
    }

    private function sebagaiKamad(string $url, array $data = [])
    {
        return $this->actingAs($this->kamad, 'sanctum')->postJson("/api/v1/persetujuan/{$url}", $data);
    }

    public function test_pengajuan_tidak_membuat_siswa(): void
    {
        $this->ajukan()->assertCreated()
            ->assertJsonPath('data.id_siswa', null)
            ->assertJsonPath('data.calon.nama_lengkap', 'Calon Siswa')
            ->assertJsonMissingPath('data.pengajuan');

        $this->assertSame(0, Siswa::count());
        $this->assertSame(0, AnggotaRombel::count());
        $this->assertSame(1, PengajuanMutasiMasuk::count());
    }

    public function test_daftar_dan_antrean_memuat_nama_calon(): void
    {
        $this->ajukan()->assertCreated();

        $this->getJson('/api/v1/mutasi')->assertOk()->assertJsonPath('data.0.calon.nama_lengkap', 'Calon Siswa');
        $this->getJson('/api/v1/persetujuan/pending')->assertOk()->assertJsonPath('data.0.data.calon.nama_lengkap', 'Calon Siswa');
    }

    public function test_persetujuan_membuat_siswa_aktif_dan_menghapus_pengajuan(): void
    {
        $id = $this->ajukan()->json('data.id_mutasi');

        $this->sebagaiKamad("mutasi/{$id}/setujui")->assertOk();

        $siswa = Siswa::sole();
        $this->assertSame('Aktif', $siswa->status_siswa);
        $this->assertSame(self::NIK, $siswa->nik);
        $this->assertSame($siswa->id_siswa, RiwayatMutasi::find($id)->id_siswa);
        $this->assertSame('Disetujui', AnggotaRombel::sole()->status_persetujuan);
        $this->assertSame(0, PengajuanMutasiMasuk::count());
    }

    public function test_persetujuan_massal_juga_membuat_siswa(): void
    {
        $id = $this->ajukan()->json('data.id_mutasi');

        $this->sebagaiKamad('batch-approve', ['id_mutasi_list' => [$id]])->assertOk();

        $this->assertSame('Aktif', Siswa::sole()->status_siswa);
    }

    public function test_penolakan_tidak_membuat_siswa(): void
    {
        $id = $this->ajukan()->json('data.id_mutasi');

        $this->sebagaiKamad("mutasi/{$id}/tolak")->assertOk();

        $this->assertSame(0, Siswa::count());
        $this->assertSame('Ditolak', RiwayatMutasi::find($id)->status_persetujuan);
        $this->ajukan()->assertCreated();
    }

    public function test_nik_yang_sedang_diajukan_ditolak(): void
    {
        $this->ajukan()->assertCreated();

        $this->ajukan()->assertUnprocessable();
    }

    public function test_rombel_madrasah_lain_ditolak(): void
    {
        [, $rombelLain] = $this->madrasahBaru();

        $this->ajukan(['id_rombel_tujuan' => $rombelLain->id_rombel])
            ->assertJsonValidationErrors('id_rombel_tujuan');
    }

    public function test_madrasah_lain_tidak_melihat_pengajuan(): void
    {
        // Dibuat sebelum request: setelah tenant aktif, Madrasah baru akan mewarisi ID tenant tersebut.
        [, , $opsLain] = $this->madrasahBaru();
        $id = $this->ajukan()->json('data.id_mutasi');

        $this->actingAs($opsLain, 'sanctum')->getJson('/api/v1/mutasi')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/mutasi/{$id}")->assertNotFound();
    }

    public function test_skp_ditolak_untuk_mutasi_masuk(): void
    {
        $id = $this->ajukan()->json('data.id_mutasi');

        $this->sebagaiKamad("mutasi/{$id}/approve-sign-skp")->assertUnprocessable();
    }
}
