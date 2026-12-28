<?php

namespace Tests\Feature\Kehadiran;

use App\Models\AbsensiSiswa;
use App\Models\AuditLog;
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
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SRS Bab 10 poin 28 — Koreksi Presensi tidak mengubah catatan kehadiran guru. */
class KoreksiPresensiTest extends TestCase
{
    use RefreshDatabase;

    private Madrasah $madrasah;

    private Pegawai $guruUtama;

    private Pegawai $guruPengganti;

    private Pegawai $kamad;

    private JadwalPelajaran $jadwal;

    private Siswa $siswa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->madrasah = Madrasah::create([
            'nama_madrasah' => 'MTs Kehadiran Test',
            'npsn' => '77700001',
        ]);

        $tahun = TahunAjaran::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_tahun' => '2026/2027',
            'status_aktif' => true,
        ]);

        $tingkat = TingkatPendidikan::create([
            'nama_tingkat' => 'Kelas 7',
            'urutan' => 1,
        ]);

        $this->guruUtama = Pegawai::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_lengkap_gelar' => 'Ahmad Guru Utama, S.Pd',
            'status_kepegawaian' => 'PNS',
            'tugas_utama' => 'Guru',
            'email' => 'guru1@test.com',
            'password' => 'password',
        ]);

        $this->guruPengganti = Pegawai::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_lengkap_gelar' => 'Budi Guru Pengganti, S.Pd',
            'status_kepegawaian' => 'Non-PNS',
            'tugas_utama' => 'Guru',
            'email' => 'guru2@test.com',
            'password' => 'password',
        ]);

        $this->kamad = Pegawai::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_lengkap_gelar' => 'Dr. H. Kepala Madrasah, M.Pd',
            'status_kepegawaian' => 'PNS',
            'tugas_utama' => 'Guru',
            'email' => 'kamad@test.com',
            'password' => 'password',
        ]);

        PenugasanJabatan::create([
            'id_pegawai' => $this->kamad->id_pegawai,
            'jenis_jabatan' => 'Kepala Madrasah',
            'id_tahun' => $tahun->id_tahun,
            'tanggal_mulai' => '2026-07-01',
            'status' => 'Aktif',
        ]);

        $rombel = Rombel::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_rombel' => '7-A',
            'id_tingkat' => $tingkat->id_tingkat,
            'id_wali_kelas' => $this->guruUtama->id_pegawai,
            'id_tahun' => $tahun->id_tahun,
        ]);

        $mapel = MataPelajaran::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'kode_mapel' => 'MTK-7',
            'nama_mapel' => 'Matematika 7',
        ]);

        $this->jadwal = JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel,
            'id_pegawai' => $this->guruUtama->id_pegawai,
            'id_mapel' => $mapel->id_mapel,
            'semester' => 'Ganjil',
            'hari' => 'Senin',
            'jam_mulai' => '07:30',
            'jam_selesai' => '09:00',
        ]);

        // Guru pengganti juga mengajar, sehingga boleh mengakses rute presensi.
        JadwalPelajaran::create([
            'id_rombel' => $rombel->id_rombel, 'id_pegawai' => $this->guruPengganti->id_pegawai,
            'id_mapel' => $mapel->id_mapel, 'semester' => 'Ganjil', 'hari' => 'Selasa',
            'jam_mulai' => '07:30', 'jam_selesai' => '09:00',
        ]);

        $this->siswa = Siswa::create([
            'id_madrasah' => $this->madrasah->id_madrasah,
            'nama_lengkap' => 'Santri Test',
            'tempat_lahir' => 'Malang',
            'tanggal_lahir' => '2012-05-05',
            'jenis_kelamin' => 'L',
            'agama' => 'Islam',
            'nama_ibu_kandung' => 'Fatimah',
            'status_siswa' => 'Aktif',
        ]);
    }

    private const TANGGAL = '2026-08-17';

    private function catat(Pegawai $sebagai, string $status, ?string $jurnal = null): void
    {
        $this->actingAs($sebagai, 'sanctum')->postJson('/api/v1/sesi-tatap-muka', array_filter([
            'id_jadwal' => $this->jadwal->id_jadwal,
            'tanggal' => self::TANGGAL,
            'absensi_siswa' => [['id_siswa' => $this->siswa->id_siswa, 'status' => $status]],
            'jurnal_materi' => $jurnal,
        ]))->assertCreated();
    }

    /** Jam setempat madrasah (WIB); jam server tetap UTC seperti di produksi. */
    private function pada(string $jam): void
    {
        $this->travelTo(Carbon::parse(self::TANGGAL.' '.$jam, 'Asia/Jakarta')->utc());
    }

    private function catatanGuru(): array
    {
        return SesiTatapMuka::sole()->only([
            'id_pegawai_pelaksana', 'waktu_input', 'is_guru_pengganti', 'id_izin_terkait', 'status_kehadiran_guru',
        ]);
    }

    private function statusSiswa(): string
    {
        return AbsensiSiswa::sole()->status;
    }

    private function laporkanIzin(): void
    {
        $this->actingAs($this->kamad, 'sanctum')->postJson('/api/v1/izin-guru', [
            'id_pegawai' => $this->guruUtama->id_pegawai, 'tanggal_izin' => self::TANGGAL,
            'jenis_izin' => 'Mendesak-Darurat', 'alasan' => 'Sakit',
            'saluran_pelaporan' => 'WA Pribadi Kepala Madrasah', 'dilaporkan_pada' => self::TANGGAL.' 06:00:00',
        ])->assertCreated();
    }

    public function test_input_ulang_hanya_mengubah_status_siswa(): void
    {
        $this->pada('07:35');
        $this->catat($this->guruUtama, 'Hadir', 'Aljabar');
        $awal = $this->catatanGuru();

        $this->pada('10:00');
        $this->catat($this->guruPengganti, 'Sakit', 'Ditimpa');

        $this->assertEquals($awal, $this->catatanGuru());
        $this->assertSame('Tepat Waktu', $awal['status_kehadiran_guru']);
        $this->assertSame('Aljabar', SesiTatapMuka::sole()->jurnal_materi);
        $this->assertSame('Sakit', $this->statusSiswa());
    }

    public function test_guru_pelaksana_tetap_bisa_mengisi_jurnal_setelah_presensi(): void
    {
        $this->pada('07:35');
        $this->catat($this->guruUtama, 'Hadir');

        $this->pada('09:05');
        $this->catat($this->guruUtama, 'Hadir', 'Aljabar');
        $this->catat($this->guruUtama, 'Izin');

        $this->assertSame('Aljabar', SesiTatapMuka::sole()->jurnal_materi);
    }

    public function test_koreksi_tercatat_di_log_audit(): void
    {
        $this->pada('07:35');
        $this->catat($this->guruUtama, 'Hadir');
        $this->catat($this->guruPengganti, 'Alpa');

        $log = AuditLog::where('nama_tabel', 'absensi_siswa')->where('aksi', 'Update')->sole();
        $this->assertSame($this->guruPengganti->id_pegawai, $log->id_user);
        $this->assertSame(['status' => 'Hadir'], $log->data_sebelum);
        $this->assertSame(['status' => 'Alpa'], $log->data_sesudah);
    }

    public function test_koreksi_lewat_batch_hanya_mengubah_status_siswa(): void
    {
        $this->pada('07:35');
        $this->catat($this->guruUtama, 'Hadir');
        $awal = $this->catatanGuru();
        $sebelum = AbsensiSiswa::sole();

        $this->actingAs($this->kamad, 'sanctum')->postJson('/api/v1/absensi-siswa/batch', [
            'id_sesi' => $sebelum->id_sesi, 'id_rombel' => $sebelum->id_rombel, 'tanggal' => '2026-08-01',
            'items' => [['id_siswa' => $this->siswa->id_siswa, 'status' => 'Izin']],
        ])->assertOk();

        $sesudah = AbsensiSiswa::sole();
        $this->assertSame('Izin', $sesudah->status);
        $this->assertEquals($sebelum->tanggal, $sesudah->tanggal);
        $this->assertEquals($awal, $this->catatanGuru());
    }

    public function test_rekonsiliasi_izin_tetap_mengubah_status_dan_bertahan_saat_dikoreksi(): void
    {
        $this->pada('07:35');
        $this->catat($this->guruPengganti, 'Hadir');
        $this->assertSame('Digantikan Mendadak', $this->catatanGuru()['status_kehadiran_guru']);

        $this->laporkanIzin();
        $direkonsiliasi = $this->catatanGuru();
        $this->assertSame('Digantikan Terjadwal', $direkonsiliasi['status_kehadiran_guru']);

        $this->catat($this->guruUtama, 'Sakit');

        $this->assertEquals($direkonsiliasi, $this->catatanGuru());
    }

    public static function jamInput(): array
    {
        return [
            'sebelum jam mulai' => ['07:20', 'Tepat Waktu'],
            'tepat di batas toleransi' => ['07:45', 'Tepat Waktu'],
            'semenit lewat toleransi' => ['07:46', 'Terlambat'],
            'jauh sesudahnya' => ['10:00', 'Terlambat'],
        ];
    }

    #[DataProvider('jamInput')]
    public function test_keterlambatan_dihitung_dari_jam_setempat(string $jam, string $status): void
    {
        $this->pada($jam);
        $this->catat($this->guruUtama, 'Hadir');

        $this->assertSame($status, $this->catatanGuru()['status_kehadiran_guru']);
    }
}
