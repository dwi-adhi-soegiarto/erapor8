<?php

namespace App\Http\Controllers;

use App\Services\AnalisisKetuntasanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalisisKetuntasanController extends Controller
{
    public function __construct(private AnalisisKetuntasanService $service)
    {
    }

    /** GET /api/analisis-ketuntasan */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isAllowed = $user && (
            $user->hasRole(['admin', 'waka']) ||
            \Illuminate\Support\Facades\DB::table('role_user')
                ->join('roles', 'roles.id', '=', 'role_user.role_id')
                ->where('role_user.user_id', $user->user_id)
                ->whereIn('roles.name', ['admin', 'waka'])
                ->exists()
        );
        if (!$isAllowed) {
            return response()->json([
                'message' => 'Akses ditolak. Fitur ini hanya untuk Admin dan Waka Kurikulum.',
            ], 403);
        }

        $semesterId = (string) ($request->query('semester_id')
            ?: get_setting('semester_id', $user->sekolah_id)
            ?: \App\Models\Semester::where('periode_aktif', 1)->value('semester_id'));
        $batas = is_numeric($request->query('batas')) ? (float) $request->query('batas') : 75.0;
        $tingkat = $request->query('tingkat') ? (int) $request->query('tingkat') : null;
        $search = $request->query('search');
        $batasMapelRaw = $request->query('batas_mapel');
        $batasMapel = [];
        if (is_string($batasMapelRaw) && $batasMapelRaw !== '') {
            $decoded = json_decode($batasMapelRaw, true);
            if (is_array($decoded)) {
                $batasMapel = $decoded;
            }
        }

        $result = $this->service->hitung(
            (string) $user->sekolah_id,
            $semesterId,
            $batas,
            $tingkat,
            $search ? (string) $search : null,
            $batasMapel,
        );

        return response()->json($result);
    }
}
