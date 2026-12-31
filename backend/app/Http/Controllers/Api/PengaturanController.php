<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Madrasah;
use App\Models\ProfilMadrasah;
use App\Services\PegawaiAccessService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * PengaturanController
 *
 * Menangani pengaturan ambang kedisiplinan operasional madrasah.
 *
 * @see doc/SIM_Madrasah_Terpadu_SRS_v2.md Bab 10 poin 15
 */
class PengaturanController extends Controller
{
    public const DEFAULT_TOLERANSI_TERLAMBAT_MENIT = 15;
    public const DEFAULT_FLAG_DIGANTIKAN_MENDADAK = 3;
    public const DEFAULT_REALISASI_JTM_PERSEN = 80;

    public function __construct(private PegawaiAccessService $accessService) {}

    public function get(): JsonResponse
    {
        $profil = ProfilMadrasah::first();

        return response()->json(['data' => $this->format($profil)]);
    }

    public function update(Request $request): JsonResponse
    {
        // Perluasan ADR 0005 ke /pengaturan ditunda sementara (tetap Admin & Kepala Madrasah).
        if (! $this->accessService->isAdminOrKamad($request->user())) {
            abort(403, 'Akses ditolak: Hanya Admin Madrasah atau Kepala Madrasah yang berhak mengubah pengaturan.');
        }

        $validated = $request->validate([
            'ambang_toleransi_terlambat_menit' => 'sometimes|integer|min:0|max:120',
            'ambang_flag_digantikan_mendadak' => 'sometimes|integer|min:1|max:30',
            'ambang_realisasi_jtm_persen' => 'sometimes|integer|min:0|max:100',
        ]);

        $profil = ProfilMadrasah::first();

        if (! $profil) {
            $madrasah = Madrasah::findOrFail(app('currentTenant')->id_madrasah);
            $profil = ProfilMadrasah::create([
                'id_madrasah' => $madrasah->id_madrasah,
                'nama_madrasah' => $madrasah->nama_madrasah,
                'kode_instansi' => $madrasah->npsn,
                'ambang_toleransi_terlambat_menit' => $validated['ambang_toleransi_terlambat_menit'] ?? self::DEFAULT_TOLERANSI_TERLAMBAT_MENIT,
                'ambang_flag_digantikan_mendadak' => $validated['ambang_flag_digantikan_mendadak'] ?? self::DEFAULT_FLAG_DIGANTIKAN_MENDADAK,
                'ambang_realisasi_jtm_persen' => $validated['ambang_realisasi_jtm_persen'] ?? self::DEFAULT_REALISASI_JTM_PERSEN,
            ]);
        } else {
            $profil->update([
                'ambang_toleransi_terlambat_menit' => $validated['ambang_toleransi_terlambat_menit'] ?? $profil->ambang_toleransi_terlambat_menit,
                'ambang_flag_digantikan_mendadak' => $validated['ambang_flag_digantikan_mendadak'] ?? $profil->ambang_flag_digantikan_mendadak,
                'ambang_realisasi_jtm_persen' => $validated['ambang_realisasi_jtm_persen'] ?? $profil->ambang_realisasi_jtm_persen,
            ]);
        }

        return response()->json(['data' => $this->format($profil->fresh())]);
    }

    private function format(?ProfilMadrasah $profil): array
    {
        return [
            'ambang_toleransi_terlambat_menit' => (int) ($profil?->ambang_toleransi_terlambat_menit ?? self::DEFAULT_TOLERANSI_TERLAMBAT_MENIT),
            'ambang_flag_digantikan_mendadak' => (int) ($profil?->ambang_flag_digantikan_mendadak ?? self::DEFAULT_FLAG_DIGANTIKAN_MENDADAK),
            'ambang_realisasi_jtm_persen' => (int) ($profil?->ambang_realisasi_jtm_persen ?? self::DEFAULT_REALISASI_JTM_PERSEN),
        ];
    }
}
