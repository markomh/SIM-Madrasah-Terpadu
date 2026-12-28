<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Enums\JenisJabatan;
use App\Models\PenugasanJabatan;
use App\Services\PersuratanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PenugasanJabatanController
 *
 * Menangani penugasan jabatan aditif pegawai (Kepala Madrasah, Admin, Ops Kesiswaan, Guru BK).
 * Model aditif — pegawai bisa memiliki multiple penugasan aktif secara bersamaan.
 *
 * Otorisasi (SRS Bab 12):
 * - index: Kepala Madrasah (read-only) dan Admin Madrasah
 * - store/destroy: HANYA Admin Madrasah ("manajemen pengguna")
 * Ditegakkan via PenugasanJabatanPolicy.
 *
 * @see doc/SIM_Madrasah_Terpadu_SRS_v2.md Bab 12 — Matriks Hak Akses
 * @see doc/backend.md Bab 7 — Penugasan Jabatan
 */
class PenugasanJabatanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PenugasanJabatan::class);

        $query = PenugasanJabatan::whereHas('pegawai')->with(['pegawai', 'tahunAjaran']);

        if ($request->has('id_pegawai')) {
            $query->where('id_pegawai', $request->id_pegawai);
        }

        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', PenugasanJabatan::class);

        $request->validate([
            'id_pegawai'    => 'required|exists:pegawai,id_pegawai',
            'jenis_jabatan' => ['required', 'in:' . implode(',', JenisJabatan::validValues())],
            'id_tahun'      => 'required|exists:tahun_ajaran,id_tahun',
            'tanggal_mulai' => 'required|date',
        ]);

        // Enforce tenant scoping on foreign keys
        $pegawai = \App\Models\Pegawai::findOrFail($request->id_pegawai);
        $tahun   = \App\Models\TahunAjaran::findOrFail($request->id_tahun);

        $existing = PenugasanJabatan::where('id_pegawai', $request->id_pegawai)
            ->where('jenis_jabatan', $request->jenis_jabatan)
            ->where('id_tahun', $request->id_tahun)
            ->where('status', 'Aktif')
            ->first();

        if ($existing) {
            return response()->json([
                'message' => "Pegawai ini sudah memiliki penugasan aktif untuk jabatan \"{$request->jenis_jabatan}\" pada tahun ajaran tersebut.",
                'data'    => $existing->load(['pegawai', 'tahunAjaran']),
            ], 422);
        }

        $penugasan = PenugasanJabatan::create([
            'id_pegawai'    => $pegawai->id_pegawai,
            'jenis_jabatan' => $request->jenis_jabatan,
            'id_tahun'      => $tahun->id_tahun,
            'tanggal_mulai' => $request->tanggal_mulai,
            'status'        => 'Aktif',
        ]);

        return response()->json(['data' => $penugasan->load(['pegawai', 'tahunAjaran'])], 201);
    }

    public function destroy(string $id, PersuratanService $persuratan): JsonResponse
    {
        $penugasan = PenugasanJabatan::whereHas('pegawai')->findOrFail($id);
        $this->authorize('delete', $penugasan);

        DB::transaction(function () use ($penugasan, $persuratan) {
            $penugasan->update(['status' => 'Berakhir', 'tanggal_selesai' => now()->toDateString()]);
            $persuratan->kembalikanSuratMenungguKeDraf($penugasan->pegawai);
        });

        return response()->json(['message' => 'Penugasan jabatan diakhiri.']);
    }
}

