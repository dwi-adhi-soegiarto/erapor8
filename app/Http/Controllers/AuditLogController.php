<?php

namespace App\Http\Controllers;

use App\Services\AuditLogService;
use App\Services\DapodikSnapshotService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(
        private AuditLogService $auditLogService,
        private DapodikSnapshotService $snapshotService,
    ) {
    }

    private function ensureAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        $semester = \App\Models\Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole('admin', $semester->nama)) {
            return response()->json([
                'message' => 'Akses ditolak. Fitur ini hanya untuk Admin.',
            ], 403);
        }

        return null;
    }

    /** GET /api/audit-log/logs */
    public function logs(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $user = $request->user();
        $result = $this->auditLogService->list(
            sekolahId: $user->sekolah_id ?? null,
            category: $request->query('category'),
            search: $request->query('search'),
            perPage: (int) $request->query('per_page', 25),
            page: (int) $request->query('page', 1),
        );

        return response()->json($result);
    }

    /** GET /api/audit-log/snapshots */
    public function snapshots(Request $request): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $user = $request->user();
        $semesterId = (string) ($request->query('semester_id')
            ?: get_setting('semester_id', $user->sekolah_id)
            ?: \App\Models\Semester::where('periode_aktif', 1)->value('semester_id'));
        $result = $this->snapshotService->summaryByRombel((string) $user->sekolah_id, $semesterId);

        return response()->json(array_merge($result, [
            'semester_id' => $semesterId,
        ]));
    }

    /** GET /api/audit-log/snapshots/{rombonganBelajarId} */
    public function snapshotDiff(Request $request, string $rombonganBelajarId): JsonResponse
    {
        if ($denied = $this->ensureAdmin($request)) {
            return $denied;
        }

        $user = $request->user();
        $semesterId = (string) ($request->query('semester_id')
            ?: get_setting('semester_id', $user->sekolah_id)
            ?: \App\Models\Semester::where('periode_aktif', 1)->value('semester_id'));
        $diffs = $this->snapshotService->diffByRombel(
            (string) $user->sekolah_id,
            $semesterId,
            $rombonganBelajarId,
        );

        return response()->json([
            'rombongan_belajar_id' => $rombonganBelajarId,
            'semester_id' => $semesterId,
            'data' => $diffs,
        ]);
    }
}
