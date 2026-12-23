<?php

namespace App\Services;

use App\Models\AnggotaRombel;
use App\Models\PengajuanMutasiMasuk;
use App\Models\RiwayatMutasi;
use App\Models\Siswa;

/** Menjadikan calon sebagai Siswa saat mutasi masuk disetujui (SRS Bab 10 poin 10). */
class MutasiMasukService
{
    /** Harus dipanggil di dalam transaksi, setelah mutasi berstatus Disetujui. */
    public function terima(RiwayatMutasi $mutasi): void
    {
        $calon = $mutasi->pengajuan;
        abort_unless($calon, 422, 'Data calon siswa untuk pengajuan ini tidak ditemukan.');
        abort_if(
            $calon->nik_hash && Siswa::where('nik_hash', $calon->nik_hash)->exists(),
            422,
            'NIK siswa sudah terdaftar di sistem.'
        );

        $siswa = Siswa::create([
            ...$calon->only([
                'id_madrasah', 'nik', 'nik_hash', 'nisn', 'nama_lengkap', 'tempat_lahir',
                'tanggal_lahir', 'jenis_kelamin', 'agama', 'nama_ibu_kandung',
            ]),
            'status_siswa' => 'Aktif',
            'jalur_masuk' => 'Mutasi Masuk',
        ]);

        AnggotaRombel::create([
            'id_siswa' => $siswa->id_siswa,
            'id_rombel' => $calon->id_rombel_tujuan,
            'tanggal_mulai' => $mutasi->tanggal_mutasi,
            'status_keanggotaan' => 'Aktif',
            'jenis_perpindahan' => 'Mutasi Masuk',
            'status_persetujuan' => 'Disetujui',
            'diajukan_oleh' => $mutasi->diajukan_oleh,
            'disetujui_oleh' => $mutasi->disetujui_oleh,
            'tanggal_persetujuan' => $mutasi->tanggal_persetujuan,
        ]);

        $mutasi->update(['id_siswa' => $siswa->id_siswa]);
        $calon->delete();
        $mutasi->unsetRelation('pengajuan');
    }

    public function nikSedangDipakai(string $nikHash): bool
    {
        return Siswa::where('nik_hash', $nikHash)->exists()
            || PengajuanMutasiMasuk::where('nik_hash', $nikHash)
                ->whereIn('id_mutasi', RiwayatMutasi::where('status_persetujuan', 'Menunggu Persetujuan')->select('id_mutasi'))
                ->exists();
    }
}
