<?php

namespace Tests\Feature\Governance;

use App\Models\AnggotaRombel;
use App\Models\JadwalPelajaran;
use App\Models\Madrasah;
use App\Models\MataPelajaran;
use App\Models\Pegawai;
use App\Models\PenugasanJabatan;
use App\Models\ProfilMadrasah;
use App\Models\RiwayatMutasi;
use App\Models\Rombel;
use App\Models\SesiTatapMuka;
use App\Models\Siswa;
use App\Models\TahunAjaran;
use App\Models\TingkatPendidikan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Identitas pelaku diambil dari akun yang login, bukan dari isi request.
 *
 * @see doc/SIM_Madrasah_Terpadu_SRS_v2.md Bab 10 poin 10, 11, 30
 */
class IdentitasPelakuTest extends TestCase
{
    use RefreshDatabase;

    private Madrasah $madrasah;
    private TahunAjaran $tahun;
    private Rombel $rombel;
    private Pegawai $kamad;
    private Pegawai $guru;
    private Pegawai $guruLain;
    private Pegawai $admin;
    private Siswa $siswa;
    private JadwalPelajaran $jadwal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->madrasah = Madrasah::factory()->create();
        $id = $this->madrasah->id_madrasah;
        $this->tahun = TahunAjaran::create(['id_madrasah' => $id, 'nama_tahun' => '2026/2027']);
        $tingkat = TingkatPendidikan::create(['nama_tingkat' => 'Kelas 7', 'urutan' => 1]);

        [$this->kamad, $this->guru, $this->guruLain, $this->admin] = Pegawai::factory()
            ->count(4)
            ->create(['id_madrasah' => $id, 'tugas_utama' => 'Guru'])
            ->all();
        $this->jabat($this->kamad, 'Kepala Madrasah');
        $this->jabat($this->admin, 'Admin Madrasah');

        $this->rombel = Rombel::create([
            'id_madrasah' => $id, 'nama_rombel' => '7-A', 'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $this->guru->id_pegawai, 'id_tahun' => $this->tahun->id_tahun,
        ]);
        $mapel = MataPelajaran::create(['id_madrasah' => $id, 'kode_mapel' => 'MTK', 'nama_mapel' => 'Matematika']);
        $this->jadwal = JadwalPelajaran::create([
            'id_rombel' => $this->rombel->id_rombel, 'id_pegawai' => $this->guru->id_pegawai,
            'id_mapel' => $mapel->id_mapel, 'semester' => 'Ganjil', 'hari' => 'Senin',
            'jam_mulai' => '07:30', 'jam_selesai' => '09:00',
        ]);
        $this->siswa = Siswa::create([
            'id_madrasah' => $id, 'nama_lengkap' => 'Siswa', 'tempat_lahir' => 'Malang',
            'tanggal_lahir' => '2012-05-05', 'jenis_kelamin' => 'L', 'agama' => 'Islam',
            'nama_ibu_kandung' => 'Ibu', 'status_siswa' => 'Aktif',
        ]);
    }

    private function jabat(Pegawai $pegawai, string $jabatan): void
    {
        PenugasanJabatan::create([
            'id_pegawai' => $pegawai->id_pegawai, 'jenis_jabatan' => $jabatan,
            'id_tahun' => $this->tahun->id_tahun, 'tanggal_mulai' => '2026-07-01', 'status' => 'Aktif',
        ]);
    }

    private function presensi(Pegawai $sebagai, array $tambahan = [])
    {
        return $this->actingAs($sebagai, 'sanctum')->postJson('/api/v1/sesi-tatap-muka', array_merge([
            'id_jadwal' => $this->jadwal->id_jadwal,
            'tanggal' => '2026-08-17',
            'absensi_siswa' => [['id_siswa' => $this->siswa->id_siswa, 'status' => 'Hadir']],
        ], $tambahan));
    }

    public function test_guru_tidak_bisa_mencatat_kehadiran_atas_nama_guru_lain(): void
    {
        $this->presensi($this->guru, ['id_pegawai_pelaksana' => $this->guruLain->id_pegawai])->assertCreated();

        $this->assertSame($this->guru->id_pegawai, SesiTatapMuka::sole()->id_pegawai_pelaksana);
    }

    public function test_pelaksana_terisi_dari_akun_login_bila_tidak_dikirim(): void
    {
        $this->presensi($this->guru)->assertCreated();

        $this->assertSame($this->guru->id_pegawai, SesiTatapMuka::sole()->id_pegawai_pelaksana);
    }

    public function test_admin_boleh_memilih_guru_pelaksana(): void
    {
        $this->presensi($this->admin, [
            'id_pegawai_pelaksana' => $this->guru->id_pegawai, 'alasan_input_admin' => 'Perangkat guru rusak',
        ])->assertCreated();

        $this->assertSame($this->guru->id_pegawai, SesiTatapMuka::sole()->id_pegawai_pelaksana);
    }

    public function test_admin_tidak_bisa_memilih_pegawai_madrasah_lain(): void
    {
        $luar = Pegawai::factory()->create(['id_madrasah' => Madrasah::factory()->create()->id_madrasah]);

        $this->presensi($this->admin, ['id_pegawai_pelaksana' => $luar->id_pegawai])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('id_pegawai_pelaksana');
    }

    public function test_skp_ditandatangani_oleh_akun_yang_login(): void
    {
        ProfilMadrasah::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_madrasah' => 'MTs Uji', 'kode_instansi' => 'MTs.01',
        ]);
        AnggotaRombel::create([
            'id_siswa' => $this->siswa->id_siswa, 'id_rombel' => $this->rombel->id_rombel,
            'tanggal_mulai' => '2026-07-01', 'status_keanggotaan' => 'Aktif',
            'jenis_perpindahan' => 'Awal Masuk', 'status_persetujuan' => 'Tidak Perlu',
        ]);
        $mutasi = RiwayatMutasi::create([
            'id_siswa' => $this->siswa->id_siswa, 'jenis_mutasi' => 'Keluar', 'sekolah_tujuan' => 'SMP 1',
            'tanggal_mutasi' => '2026-08-01', 'no_surat_mutasi' => 'SRT/1', 'alasan' => 'Pindah',
            'id_tahun_ajaran' => $this->tahun->id_tahun, 'status_persetujuan' => 'Menunggu Persetujuan',
            'diajukan_oleh' => $this->admin->id_pegawai,
        ]);

        $this->actingAs($this->kamad, 'sanctum')
            ->postJson("/api/v1/persetujuan/mutasi/{$mutasi->id_mutasi}/approve-sign-skp", [
                'id_penandatangan' => $this->guruLain->id_pegawai,
            ])
            ->assertSuccessful();

        $mutasi->refresh();
        $this->assertSame($this->kamad->id_pegawai, $mutasi->disetujui_oleh);
        $surat = \App\Models\Surat::findOrFail($mutasi->id_surat_skp);
        $this->assertSame($this->kamad->id_pegawai, $surat->meta_penandatangan['id_pegawai']);
    }
}
