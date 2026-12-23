<?php

namespace App\Http\Controllers;

use App\Exports\AuditAnomaliExport;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Services\AuditAnomaliService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class AuditAnomaliController extends Controller
{
    public function __construct(private readonly AuditAnomaliService $service) {}

    /** GET /api/audit-anomali — laporan anomali nilai & mapel lintas semester (Admin & Waka). */
    public function index(Request $request)
    {
        if ($tolak = $this->cekRole(['admin', 'waka'], 'Fitur Audit Anomali hanya dapat diakses oleh Administrator dan Waka Kurikulum.')) {
            return $tolak;
        }

        $user = $request->user();
        $semesterId = (string) ($request->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $hasil = $this->service->scan($user->sekolah_id, $semesterId);
        $periode = Semester::where('periode_aktif', 1)->value('nama');
        $hasil['can_fix'] = (bool) ($periode && $user->hasRole('admin', $periode));

        return response()->json($hasil);
    }

    /** POST /api/audit-anomali/fix — auto-fix aman (KHUSUS Administrator). */
    public function fix(Request $request)
    {
        if ($tolak = $this->cekRole(['admin'], 'Auto-Fix anomali hanya dapat dijalankan oleh Administrator.')) {
            return $tolak;
        }

        $validated = $request->validate([
            'kategori' => ['required', 'string'],
            'semester_id' => ['nullable', 'string'],
            'ids' => ['sometimes', 'array'],
            'ids.*' => ['string'],
        ]);

        $user = $request->user();
        $semesterId = (string) ($validated['semester_id'] ?? Semester::where('periode_aktif', 1)->value('semester_id'));

        try {
            $res = $this->service->fix(
                $user->sekolah_id,
                $semesterId,
                $validated['kategori'],
                $validated['ids'] ?? [],
                $user->email
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'color' => 'error',
                'title' => 'Tidak didukung',
                'text' => $e->getMessage(),
            ], 422);
        }

        \App\Services\AuditLogService::record(
            'anomali',
            'auto_fix',
            'Auto-Fix anomali '.$validated['kategori'].': '.$res['pesan'],
            [
                'kategori' => $validated['kategori'],
                'semester_id' => $semesterId,
                'ids_count' => count($validated['ids'] ?? []),
            ],
            $user->sekolah_id,
            $user
        );

        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil',
            'text' => $res['pesan'],
            'hasil' => $res,
        ]);
    }

    /** GET /downloads/audit-anomali/{sekolah_id}/{semester_id} — unduh Excel laporan audit (signed:relative). */
    public function excel(string $sekolah_id, string $semester_id)
    {
        $hasil = $this->service->scan($sekolah_id, $semester_id);
        $sekolah = Sekolah::find($sekolah_id);
        $namaFile = Str::slug("audit-anomali-{$semester_id}") . '.xlsx';

        return Excel::download(
            new AuditAnomaliExport($hasil, $sekolah),
            $namaFile
        );
    }

    private function cekRole(array $roles, string $pesan)
    {
        $user = request()->user();
        $periode = Semester::where('periode_aktif', 1)->value('nama');
        if (! $user || ! $periode || ! $user->hasRole($roles, $periode)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Akses ditolak',
                'text' => $pesan,
            ], 403);
        }

        return null;
    }
}
