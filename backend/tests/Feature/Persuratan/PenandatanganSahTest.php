<?php

namespace Tests\Feature\Persuratan;

use App\Models\Madrasah;
use App\Models\Pegawai;
use App\Models\PenugasanJabatan;
use App\Models\Surat;
use App\Models\TahunAjaran;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Surat tidak pernah mencetak jabatan yang tidak dimiliki penandatangannya. */
class PenandatanganSahTest extends TestCase
{
    use RefreshDatabase;

    private Pegawai $admin;

    private Pegawai $kamad;

    private PenugasanJabatan $jabatanKamad;

    private Surat $surat;

    protected function setUp(): void
    {
        parent::setUp();
        $idMadrasah = Madrasah::factory()->create()->id_madrasah;
        $tahun = TahunAjaran::create(['id_madrasah' => $idMadrasah, 'nama_tahun' => '2026/2027', 'status_aktif' => true]);
        [$this->admin, $this->kamad] = Pegawai::factory()->count(2)->create(['id_madrasah' => $idMadrasah])->all();
        $tugaskan = fn (Pegawai $p, string $jabatan) => PenugasanJabatan::create([
            'id_pegawai' => $p->id_pegawai, 'jenis_jabatan' => $jabatan,
            'id_tahun' => $tahun->id_tahun, 'tanggal_mulai' => '2026-07-01', 'status' => 'Aktif',
        ]);
        $tugaskan($this->admin, 'Admin Madrasah');
        $this->jabatanKamad = $tugaskan($this->kamad, 'Kepala Madrasah');
        // Rangkap jabatan: aksesnya ke rute surat tetap ada setelah jabatan Kamad berakhir.
        $tugaskan($this->kamad, 'Operator Kesiswaan');
        $this->surat = Surat::create([
            'id_madrasah' => $idMadrasah, 'nomor_surat' => '421/001/TEST/2026', 'perihal' => 'Surat Tugas',
            'isi_surat' => 'Isi', 'jenis_surat' => 'Surat Tugas', 'dibuat_oleh' => $this->admin->id_pegawai,
            'status' => 'Draf',
        ]);
    }

    private function surat(Pegawai $sebagai, string $aksi, array $data = [])
    {
        return $this->actingAs($sebagai, 'sanctum')->postJson("/api/v1/surat/{$this->surat->id_surat}/{$aksi}", $data);
    }

    private function ajukanKeKamad(): void
    {
        $this->surat($this->admin, 'aju-ttd', ['id_penandatangan' => $this->kamad->id_pegawai])->assertOk();
    }

    private function akhiriJabatanKamad(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/penugasan-jabatan/{$this->jabatanKamad->id_penugasan}")->assertOk();
    }

    public function test_bukan_kepala_madrasah_tidak_bisa_ditunjuk(): void
    {
        $this->surat($this->admin, 'aju-ttd', ['id_penandatangan' => $this->admin->id_pegawai])->assertStatus(422);
    }

    public function test_jabatan_diakhiri_mengembalikan_surat_menunggu_ke_draf(): void
    {
        $this->ajukanKeKamad();
        $this->akhiriJabatanKamad();

        $surat = $this->surat->fresh();
        $this->assertSame('Draf', $surat->status);
        $this->assertNull($surat->id_penandatangan);

        // Kepala Madrasah baru dapat menerima pengajuan ulang dan menerbitkannya.
        PenugasanJabatan::create([
            'id_pegawai' => $this->admin->id_pegawai, 'jenis_jabatan' => 'Kepala Madrasah',
            'id_tahun' => $this->jabatanKamad->id_tahun, 'tanggal_mulai' => '2026-12-01', 'status' => 'Aktif',
        ]);
        $this->surat($this->admin, 'aju-ttd', ['id_penandatangan' => $this->admin->id_pegawai])->assertOk();
        $this->surat($this->admin, 'tandatangani')->assertOk();
    }

    public function test_surat_tetap_menunggu_bila_masih_punya_penugasan_kamad_lain(): void
    {
        $tahunLain = TahunAjaran::create([
            'id_madrasah' => $this->surat->id_madrasah, 'nama_tahun' => '2027/2028', 'status_aktif' => false,
        ]);
        PenugasanJabatan::create([
            'id_pegawai' => $this->kamad->id_pegawai, 'jenis_jabatan' => 'Kepala Madrasah',
            'id_tahun' => $tahunLain->id_tahun, 'tanggal_mulai' => '2026-12-01', 'status' => 'Aktif',
        ]);
        $this->ajukanKeKamad();
        $this->akhiriJabatanKamad();

        $this->assertSame('Menunggu TTD', $this->surat->fresh()->status);
    }

    public function test_surat_yang_telanjur_macet_tetap_tidak_bisa_ditandatangani(): void
    {
        $this->ajukanKeKamad();
        // Data lama: jabatan sudah berakhir tanpa surat dikembalikan ke Draf.
        $this->jabatanKamad->update(['status' => 'Berakhir']);

        $this->surat($this->kamad, 'tandatangani')->assertStatus(422);

        $this->assertNull($this->surat->fresh()->meta_penandatangan);
    }

    public function test_surat_terbit_tidak_berubah(): void
    {
        $this->ajukanKeKamad();
        $this->surat($this->kamad, 'tandatangani')->assertOk()
            ->assertJsonPath('data.meta_penandatangan.jabatan', 'Kepala Madrasah');
        $terbit = $this->surat->fresh()->getAttributes();

        $this->travel(1)->days();
        $this->surat($this->kamad, 'tolak')->assertStatus(422);
        $this->akhiriJabatanKamad();
        $this->surat($this->kamad, 'tandatangani')->assertStatus(422);

        $this->assertSame($terbit, $this->surat->fresh()->getAttributes());
    }
}
