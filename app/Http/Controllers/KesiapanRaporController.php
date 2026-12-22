<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Services\KesiapanRaporService;

class KesiapanRaporController extends Controller
{
    public function __construct(private readonly KesiapanRaporService $service) {}

    /** GET /api/kesiapan-rapor — ringkasan & daftar kesiapan rapor semua rombel (Admin/Waka). */
    public function index()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }

        $user = request()->user();
        $semesterId = (string) (request()->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $tingkat = request()->filled('tingkat') ? (int) request()->input('tingkat') : null;
        $status = request()->filled('status') ? (string) request()->input('status') : null;

        return response()->json($this->service->ringkasanSekolah($user->sekolah_id, $semesterId, $tingkat, $status));
    }

    /** GET /api/kesiapan-rapor/detail?rombongan_belajar_id= — rincian per mapel & guru untuk 1 rombel. */
    public function detail()
    {
        if ($tolak = $this->bukanAdmin()) {
            return $tolak;
        }

        $user = request()->user();
        $rombelId = (string) request()->input('rombongan_belajar_id');
        if (! $rombelId) {
            return response()->json(['color' => 'error', 'title' => 'Gagal', 'text' => 'Rombongan belajar wajib dipilih.'], 422);
        }

        $detail = $this->service->detailRombel($user->sekolah_id, $rombelId);
        if (! $detail) {
            return response()->json(['color' => 'error', 'title' => 'Tidak ditemukan', 'text' => 'Rombongan belajar tidak ditemukan.'], 404);
        }

        return response()->json($detail);
    }

    /** GET /api/kesiapan-rapor/walas — checklist pra-cetak rapor khusus rombel yang diampu wali kelas login. */
    public function walas()
    {
        $user = request()->user();
        $guruId = $user?->guru_id;
        $semesterId = (string) (request()->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));

        if (! $guruId) {
            return response()->json([
                'semester_id' => $semesterId,
                'ringkasan' => [
                    'total_rombel' => 0,
                    'siap_cetak' => 0,
                    'belum_siap' => 0,
                    'rombel_pkl_belum_generate' => 0,
                    'total_pkl_belum_generate' => 0,
                ],
                'rombel' => [],
            ]);
        }

        return response()->json($this->service->untukWalas($user->sekolah_id, $semesterId, $guruId));
    }

    private function bukanAdmin()
    {
        $user = request()->user();
        $periode = Semester::where('periode_aktif', 1)->value('nama');
        if (! $user || ! $periode || ! $user->hasRole(['admin', 'waka'], $periode)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Akses ditolak',
                'text' => 'Fitur Kesiapan Rapor hanya dapat diakses oleh Administrator dan Waka Kurikulum.',
            ], 403);
        }

        return null;
    }
}
