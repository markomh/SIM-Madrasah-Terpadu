<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PengajuanMutasiMasuk;
use App\Models\RiwayatMutasi;
use App\Services\MutasiMasukService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * MutasiController
 *
 * Menangani Riwayat Mutasi Siswa (Mutasi Masuk & Mutasi Keluar).
 * Workflow: Pengajuan -> Menunggu Persetujuan -> Disetujui (Status Siswa diupdate) / Ditolak.
 *
 * @see doc/backend.md Bab 7 — Mutasi Workflow
 */
class MutasiController extends Controller
{
    public function __construct(private MutasiMasukService $mutasiMasuk) {}

    public function index(Request $request): JsonResponse
    {
        $data = RiwayatMutasi::with(['siswa', 'pengajuan', 'tahunAjaran'])
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['data' => $data]);
    }

    public function show(string $id): JsonResponse
    {
        $mutasi = RiwayatMutasi::with(['siswa', 'pengajuan', 'tahunAjaran'])->findOrFail($id);
        return response()->json(['data' => $mutasi]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', RiwayatMutasi::class);

        $isMasuk = $request->input('jenis_mutasi') === 'Masuk';

        $milikTenant = fn (string $tabel, string $kolom) => Rule::exists($tabel, $kolom)
            ->where('id_madrasah', auth()->user()->id_madrasah);

        $rules = [
            'jenis_mutasi'     => 'required|in:Masuk,Keluar',
            'sekolah_asal'     => $isMasuk ? 'required|string|max:150' : 'nullable|string|max:150',
            'sekolah_tujuan'   => ! $isMasuk ? 'required|string|max:150' : 'nullable|string|max:150',
            'tanggal_mutasi'   => 'required|date',
            'no_surat_mutasi'  => $isMasuk ? 'nullable|string|max:100' : 'required|string|max:100',
            'alasan'           => 'required|string',
            'id_tahun_ajaran'  => ['required', $milikTenant('tahun_ajaran', 'id_tahun')],
        ];

        if ($isMasuk) {
            $rules['nama_lengkap']     = 'required|string|max:150';
            $rules['tempat_lahir']     = 'required|string|max:100';
            $rules['tanggal_lahir']    = 'required|date';
            $rules['jenis_kelamin']    = 'required|in:L,P';
            $rules['agama']            = 'required|string|max:50';
            $rules['nama_ibu_kandung'] = 'required|string|max:150';
            $rules['id_rombel_tujuan'] = ['required', $milikTenant('rombel', 'id_rombel')];
            $rules['nik']              = 'nullable|string|size:16';
            $rules['nisn']             = 'nullable|string|max:20';
        } else {
            $rules['id_siswa']         = ['required', $milikTenant('siswa', 'id_siswa')];
        }

        $request->validate($rules);

        return DB::transaction(function () use ($request, $isMasuk) {
            $nikHash = $isMasuk && $request->nik ? hash('sha256', $request->nik) : null;
            if ($nikHash && $this->mutasiMasuk->nikSedangDipakai($nikHash)) {
                return response()->json(['message' => 'NIK siswa sudah terdaftar atau sedang diajukan.'], 422);
            }

            $mutasi = RiwayatMutasi::create([
                'id_siswa'           => $isMasuk ? null : $request->id_siswa,
                'jenis_mutasi'       => $request->jenis_mutasi,
                'sekolah_asal'       => $request->sekolah_asal,
                'sekolah_tujuan'     => $request->sekolah_tujuan,
                'tanggal_mutasi'     => $request->tanggal_mutasi,
                'no_surat_mutasi'    => $request->no_surat_mutasi,
                'alasan'             => $request->alasan,
                'id_tahun_ajaran'    => $request->id_tahun_ajaran,
                'status_persetujuan' => 'Menunggu Persetujuan',
                'diajukan_oleh'      => auth()->user()->id_pegawai,
            ]);

            if ($isMasuk) {
                PengajuanMutasiMasuk::create([
                    ...$request->only([
                        'nik', 'nisn', 'nama_lengkap', 'tempat_lahir', 'tanggal_lahir',
                        'jenis_kelamin', 'agama', 'nama_ibu_kandung', 'id_rombel_tujuan',
                    ]),
                    'id_madrasah' => auth()->user()->id_madrasah,
                    'id_mutasi' => $mutasi->id_mutasi,
                    'nik_hash' => $nikHash,
                ]);
            }

            return response()->json(['data' => $mutasi->load(['siswa', 'pengajuan'])], 201);
        });
    }


}
