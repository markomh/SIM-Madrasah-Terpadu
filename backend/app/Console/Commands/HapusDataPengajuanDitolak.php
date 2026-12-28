<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\PengajuanMutasiMasuk;
use App\Models\RiwayatMutasi;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Retensi pengajuan mutasi masuk yang ditolak (SRS Bab 10 poin 31).
 * Yang tersisa hanya tanggal, keputusan, dan penyetuju.
 */
class HapusDataPengajuanDitolak extends Command
{
    private const HARI_RETENSI = 60;

    /** Kolom riwayat_mutasi yang dapat memuat data pribadi calon. */
    private const KOLOM_PRIBADI = ['alasan', 'sekolah_asal', 'sekolah_tujuan', 'no_surat_mutasi'];

    protected $signature = 'mutasi:hapus-data-ditolak';

    protected $description = 'Hapus data pribadi pengajuan mutasi masuk yang ditolak lebih dari 60 hari';

    public function handle(): int
    {
        // Proses sistem berlaku untuk semua madrasah. Query builder (tanpa event model)
        // dipakai agar nilai lama tidak tersalin lagi ke audit_log.
        $ids = RiwayatMutasi::withoutGlobalScope('tenant')
            ->where('jenis_mutasi', 'Masuk')
            ->where('status_persetujuan', 'Ditolak')
            ->where('tanggal_persetujuan', '<=', now()->subDays(self::HARI_RETENSI))
            ->pluck('id_mutasi');

        foreach ($ids->chunk(500) as $potongan) {
            DB::transaction(function () use ($potongan) {
                $pengajuan = PengajuanMutasiMasuk::withoutGlobalScope('tenant')->whereIn('id_mutasi', $potongan);

                // Harus sebelum baris pengajuan dihapus: id-nya dipakai mencari salinan di audit_log.
                $this->kosongkanAuditLog($potongan->all(), (clone $pengajuan)->pluck('id_pengajuan')->all());

                $pengajuan->toBase()->delete();

                RiwayatMutasi::withoutGlobalScope('tenant')
                    ->whereIn('id_mutasi', $potongan)
                    ->toBase()
                    ->update(array_fill_keys(self::KOLOM_PRIBADI, null));
            });
        }

        $this->info("Pengajuan ditolak yang lewat masa retensi: {$ids->count()}.");

        return self::SUCCESS;
    }

    private function kosongkanAuditLog(array $idMutasi, array $idPengajuan): void
    {
        // Seluruh isi baris pengajuan adalah data calon.
        AuditLog::where('nama_tabel', 'pengajuan_mutasi_masuk')
            ->whereIn('id_record', $idPengajuan)
            ->update(['data_sebelum' => null, 'data_sesudah' => null]);

        // Pada riwayat_mutasi, keputusan dan penyetuju harus tetap ada.
        AuditLog::where('nama_tabel', 'riwayat_mutasi')
            ->whereIn('id_record', $idMutasi)
            ->each(function (AuditLog $log) {
                foreach (['data_sebelum', 'data_sesudah'] as $kolom) {
                    if ($log->$kolom !== null) {
                        $log->$kolom = array_diff_key($log->$kolom, array_flip(self::KOLOM_PRIBADI));
                    }
                }
                $log->save();
            });
    }
}
