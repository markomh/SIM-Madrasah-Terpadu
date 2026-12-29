<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\JadwalPelajaran;
use App\Models\SesiTatapMuka;
use App\Services\SesiTatapMukaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

use App\Services\PegawaiAccessService;

class SesiTatapMukaController extends Controller
{
    public function __construct(
        private SesiTatapMukaService $sesiService,
        private PegawaiAccessService $accessService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = SesiTatapMuka::whereHas('jadwal.rombel')
            ->with(['jadwal.rombel', 'jadwal.mataPelajaran', 'pegawaiPelaksana', 'izinTerkait']);

        if ($request->has('tanggal')) {
            $query->whereDate('tanggal', $request->tanggal);
        }

        return response()->json(['data' => $query->orderBy('created_at', 'desc')->get()]);
    }

    public function rekapTanggal(Request $request): JsonResponse
    {
        $tanggal = $request->input('tanggal', now()->toDateString());
        $rekap = $this->sesiService->getRekapTanggal($tanggal);

        return response()->json(['data' => $rekap]);
    }

    public function show(string $id): JsonResponse
    {
        $sesi = SesiTatapMuka::whereHas('jadwal.rombel')
            ->with(['jadwal.rombel', 'jadwal.mataPelajaran', 'pegawaiPelaksana', 'absensiSiswa.siswa'])
            ->findOrFail($id);

        return response()->json(['data' => $sesi]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = auth()->user();
        if (! $this->accessService->canCatatPresensi($user)) {
            abort(403, 'Akses ditolak: Hanya Guru atau Admin Madrasah yang dapat mencatat sesi tatap muka.');
        }

        $isAdmin = $this->accessService->isAdminMadrasah($user);

        // Admin hanya boleh mengatasnamakan seorang guru (SRS Bab 10 poin 30).
        $aturanPelaksana = Rule::exists('pegawai', 'id_pegawai')->where('id_madrasah', $user->id_madrasah);
        if ($isAdmin && $request->input('id_pegawai_pelaksana') !== $user->id_pegawai) {
            $aturanPelaksana->where('tugas_utama', 'Guru');
        }

        $request->validate([
            'id_jadwal'             => 'required|exists:jadwal_pelajaran,id_jadwal',
            'tanggal'               => 'required|date',
            'id_pegawai_pelaksana'  => ['nullable', $aturanPelaksana],
            'alasan_input_admin'    => 'nullable|string|max:1000',
            'absensi_siswa'         => 'required|array|min:1',
            'absensi_siswa.*.id_siswa' => ['required', Rule::exists('siswa', 'id_siswa')->where('id_madrasah', $user->id_madrasah)],
            'absensi_siswa.*.status'   => 'required|in:Hadir,Sakit,Izin,Alpa',
            'jurnal_materi'         => 'nullable|string',
        ]);

        // JadwalPelajaran tidak punya scope tenant; batasi lewat rombel.
        $jadwal = JadwalPelajaran::whereHas('rombel')->findOrFail($request->id_jadwal);

        // Guru Pelaksana diambil dari akun login; hanya Admin Madrasah yang boleh memilih (SRS Bab 10 poin 30).
        $idPelaksana = $isAdmin
            ? ($request->input('id_pegawai_pelaksana') ?? $user->id_pegawai)
            : $user->id_pegawai;

        $sesi = $this->sesiService->catatPresensi(
            jadwal: $jadwal,
            tanggal: $request->tanggal,
            idPegawaiPelaksana: $idPelaksana,
            absensiSiswa: $request->absensi_siswa,
            jurnalMateri: $request->jurnal_materi,
            idPenginput: $user->id_pegawai,
            alasanInputAdmin: $request->alasan_input_admin
        );

        return response()->json(['data' => $sesi->load(['jadwal', 'absensiSiswa'])], 201);
    }
}
