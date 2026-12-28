<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Services\SystemHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemHealthController extends Controller
{
    public function __construct(
        private readonly SystemHealthService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request->user())) {
            return response()->json(['message' => 'Hanya Administrator yang dapat mengakses halaman ini.'], 403);
        }

        $semesterId = (string) ($request->query('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $sekolahId = (string) ($request->user()?->sekolah_id ?? '');
        if ($sekolahId === '') {
            return response()->json(['message' => 'Akses ditolak: akun tidak terhubung ke sekolah.'], 403);
        }

        return response()->json($this->service->diagnostics($sekolahId, $semesterId));
    }

    public function logs(Request $request): JsonResponse
    {
        if (! $this->isAdmin($request->user())) {
            return response()->json(['message' => 'Hanya Administrator yang dapat mengakses log sistem.'], 403);
        }

        $lines = (int) $request->query('lines', 300);
        $level = $request->query('level');
        $env = $request->query('env');
        $q = $request->query('q');

        return response()->json($this->service->tailLogs($lines, $level, $q, null, $env));
    }

    public function downloadLog(): BinaryFileResponse
    {
        $path = storage_path('logs/laravel.log');
        abort_unless(is_file($path), 404, 'Berkas laravel.log belum tersedia.');

        return response()->download($path, 'laravel-'.date('Ymd-His').'.log');
    }

    private function isAdmin($user): bool
    {
        if (! $user) {
            return false;
        }
        $nama = Semester::where('periode_aktif', 1)->value('nama');
        if ($nama && $user->hasRole(['admin'], $nama)) {
            return true;
        }

        return $user->roles()->where('name', 'admin')->exists();
    }
}
