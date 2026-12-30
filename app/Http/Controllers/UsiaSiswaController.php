<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use App\Services\UsiaSiswaService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UsiaSiswaController extends Controller
{
    public function __construct(private readonly UsiaSiswaService $service) {}

    /** GET /api/monitoring/usia-siswa (khusus Administrator) */
    public function index(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeAdmin($request)) {
            return $denied;
        }

        $user = $request->user();
        $semesterId = $this->resolveSemesterId($request, (string) $user->sekolah_id);
        if ($semesterId === '') {
            return response()->json(['message' => 'Semester aktif tidak ditemukan.'], 422);
        }

        $refDate = $this->parseRefDate($request->query('ref_date'));
        $filters = [
            'status' => $request->query('status', 'all'),
            'tingkat' => $request->query('tingkat'),
            'rombongan_belajar_id' => $request->query('rombongan_belajar_id'),
            'q' => $request->query('q'),
            'sort' => $request->query('sort', 'usia_desc'),
            'per_page' => $request->query('per_page', 25),
            'page' => $request->query('page', 1),
        ];

        $result = $this->service->hitung((string) $user->sekolah_id, $semesterId, $refDate, $filters);
        $result['semester_id'] = $semesterId;

        return response()->json($result);
    }

    /** GET /api/monitoring/usia-siswa/count (khusus Administrator — badge sidebar) */
    public function count(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeAdmin($request)) {
            return $denied;
        }

        $user = $request->user();
        $semesterId = $this->resolveSemesterId($request, (string) $user->sekolah_id);
        if ($semesterId === '') {
            return response()->json(['count' => 0, 'batas_usia' => UsiaSiswaService::BATAS_USIA_TAHUN]);
        }

        $refDate = $this->parseRefDate($request->query('ref_date'));
        $count = $this->service->countOver20((string) $user->sekolah_id, $semesterId, $refDate);

        return response()->json([
            'count' => $count,
            'batas_usia' => UsiaSiswaService::BATAS_USIA_TAHUN,
            'ref_date' => $refDate->format('Y-m-d'),
        ]);
    }

    private function authorizeAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak. Fitur ini khusus Administrator.'], 403);
        }

        $semester = Semester::where('periode_aktif', 1)->first();
        $isAdmin = ($semester && $user->hasRole('admin', $semester->nama))
            || $user->hasRole('admin')
            || DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('role_user.user_id', $user->user_id)
                ->where('roles.name', 'admin')
                ->exists();

        if (!$isAdmin) {
            return response()->json(['message' => 'Akses ditolak. Fitur ini khusus Administrator.'], 403);
        }

        return null;
    }

    private function resolveSemesterId(Request $request, string $sekolahId): string
    {
        $fromRequest = trim((string) $request->query('semester_id', ''));
        if ($fromRequest !== '') {
            return $fromRequest;
        }

        $fromSetting = get_setting('semester_id', $sekolahId);
        if ($fromSetting) {
            return (string) $fromSetting;
        }

        return (string) (Semester::where('periode_aktif', 1)->value('semester_id') ?? '');
    }

    private function parseRefDate(mixed $raw): CarbonImmutable
    {
        if (is_string($raw) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($raw))) {
            try {
                return CarbonImmutable::createFromFormat('Y-m-d', trim($raw))->startOfDay();
            } catch (\Throwable) {
                // fallback to today
            }
        }

        return CarbonImmutable::today()->startOfDay();
    }
}
