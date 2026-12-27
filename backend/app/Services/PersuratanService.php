<?php

namespace App\Services;

use App\Models\Pegawai;
use App\Models\ProfilMadrasah;
use App\Models\Surat;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PersuratanService
 *
 * Menangani penerbitan surat dengan nomor berurutan per-tenant
 * dan snapshot meta_penandatangan untuk kekekalan arsip legal.
 *
 * @see doc/backend.md Bab 4.7
 * @see doc/SIM_Madrasah_Terpadu_SRS_v2.md Bab 9O
 */
class PersuratanService
{
    /**
     * Tandatangani surat dan buat snapshot meta_penandatangan.
     * Setelah status = 'Diterbitkan', meta_penandatangan TIDAK BOLEH berubah lagi.
     *
     * @see doc/SIM_Madrasah_Terpadu_SRS_v2.md Bab 9O — Prinsip kekekalan arsip legal
     */
    public function tandatangani(Surat $surat, string $idPenandatangan): Surat
    {
        // Hanya boleh ditandatangani jika masih 'Menunggu TTD'
        if ($surat->status !== 'Menunggu TTD') {
            abort(422, 'Surat hanya bisa ditandatangani dalam status "Menunggu TTD".');
        }

        $penandatangan = \App\Models\Pegawai::with('penugasanAktif')
            ->findOrFail($idPenandatangan);

        $jabatanAktif = $penandatangan->penugasanAktif
            ->where('jenis_jabatan', 'Kepala Madrasah')
            ->first();

        // Jabatan bisa berakhir setelah surat diajukan, jadi diperiksa lagi saat tanda tangan.
        if (! $jabatanAktif) {
            abort(422, 'Penandatangan tidak memiliki penugasan Kepala Madrasah yang aktif.');
        }

        return DB::transaction(function () use ($surat, $penandatangan, $jabatanAktif) {
            $surat->forceFill([
                'status'              => 'Diterbitkan',
                'tanggal_surat'       => Carbon::now()->toDateString(),
                // SNAPSHOT — tidak berubah meski data pegawai diedit kemudian
                'meta_penandatangan'  => [
                    'id_pegawai'  => $penandatangan->id_pegawai,
                    'nama'        => $penandatangan->nama_lengkap_gelar,
                    'nip'         => $penandatangan->nip,
                    'jabatan'     => $jabatanAktif->jenis_jabatan,
                    'tanggal_ttd' => Carbon::now()->toDateString(),
                ],
            ])->save();

            return $surat->fresh();
        });

    }

    /**
     * Buat nomor surat berurutan per madrasah.
     * Format: 421/{urutan}/{kode_instansi}/{tahun}
     * Berurutan per id_madrasah, bukan global lintas tenant.
     */
    public function generateNomorSurat(string $idMadrasah): string
    {
        $profil = ProfilMadrasah::where('id_madrasah', $idMadrasah)->firstOrFail();

        $urutan = Surat::where('id_madrasah', $idMadrasah)->count() + 1;
        $kodeInstansi = preg_replace('/\s+/', '', $profil->kode_instansi);
        $tahun = Carbon::now()->year;

        return "421/" . str_pad($urutan, 3, '0', STR_PAD_LEFT) . "/{$kodeInstansi}/{$tahun}";
    }

    /**
     * Surat yang menunggu tanda tangan mantan Kepala Madrasah dikembalikan ke Draf
     * agar dapat diajukan ulang (ADR 0004).
     */
    public function kembalikanSuratMenungguKeDraf(Pegawai $pegawai): void
    {
        if ($pegawai->penugasanAktif()->where('jenis_jabatan', 'Kepala Madrasah')->exists()) {
            return;
        }

        Surat::where('id_penandatangan', $pegawai->id_pegawai)
            ->where('status', 'Menunggu TTD')
            ->get()
            ->each->update(['status' => 'Draf', 'id_penandatangan' => null]);
    }
}
