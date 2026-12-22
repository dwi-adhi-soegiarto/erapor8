<?php

namespace App\Http\Controllers;

use App\Models\Semester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Throwable;

class SignedUrlController extends Controller
{
    private const TTL_MINUTES = 5;

    /**
     * Allowlist of routes permitted for temporary signed URL generation
     * mapped to the roles allowed to request them.
     */
    private const ALLOWED_ROUTES = [
        'unduh-pengguna' => ['admin'],
        'unduh-leger-nilai-kurmer' => ['admin', 'waka', 'wali', 'pilihan'],
        'unduh-leger-nilai-bulk-semua' => ['admin', 'waka'],
        'unduh-leger-nilai-akhir' => ['admin', 'waka', 'wali'],
        'unduh-leger-nilai-akhir-bulk' => ['admin', 'waka'],
        'rekap-eligible-excel' => ['admin', 'waka'],
        'rekap-pdss-excel' => ['admin', 'waka'],
        'audit-anomali-excel' => ['admin', 'waka'],
        'ketidakhadiran-template' => ['admin', 'waka', 'wali'],
        'pusat-ekskul-excel' => ['admin', 'waka'],
        'system-log-download' => ['admin'],
        'sepuluh-besar-excel' => ['admin', 'waka'],
        'sepuluh-besar-pdf' => ['admin', 'waka'],
        'sertifikat' => ['admin', 'waka', 'wali', 'guru'],
        'rapor-cover' => ['admin', 'waka', 'wali'],
        'rapor-cover-new' => ['admin', 'waka', 'wali'],
        'rapor-semester' => ['admin', 'waka', 'wali'],
        'rapor-nilai-akhir' => ['admin', 'waka', 'wali'],
        'rapor-p5' => ['admin', 'waka', 'wali'],
        'rapor_pkl' => ['admin', 'waka', 'wali', 'guru', 'pembimbing'],
        'rapor-akademik' => ['admin', 'waka', 'wali'],
        'rapor-pelengkap' => ['admin', 'waka', 'wali'],
        'bulk-rapor-download' => ['admin', 'waka', 'wali'],
    ];

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', Rule::in(array_keys(self::ALLOWED_ROUTES))],
            'params' => ['sometimes', 'array'],
        ]);

        $routeName = $validated['name'];
        $params = $validated['params'] ?? [];
        $allowedRoles = self::ALLOWED_ROUTES[$routeName];

        $user = $request->user();
        if (!$this->userHasAllowedRole($user, $allowedRoles)) {
            return response()->json([
                'message' => 'Akses ditolak. Anda tidak memiliki hak akses untuk tautan ini.',
            ], 403);
        }

        // Prevent cross-school requests when sekolah_id is provided.
        if (isset($params['sekolah_id']) && $user->sekolah_id && $params['sekolah_id'] !== $user->sekolah_id) {
            return response()->json([
                'message' => 'Akses ditolak. Sekolah tidak sesuai dengan akun Anda.',
            ], 403);
        }

        // Prevent a Wali Kelas from generating a ketidakhadiran template URL for another teacher's rombel.
        if ($routeName === 'ketidakhadiran-template' && !$this->userHasAllowedRole($user, ['admin', 'waka'])) {
            $rombelId = $params['rombongan_belajar_id'] ?? null;
            $ownsRombel = $rombelId && $user->guru_id && \App\Models\RombonganBelajar::where('rombongan_belajar_id', $rombelId)
                ->where('guru_id', $user->guru_id)
                ->exists();
            if (!$ownsRombel) {
                return response()->json([
                    'message' => 'Akses ditolak. Anda bukan wali kelas rombel tersebut.',
                ], 403);
            }
        }

        try {
            $url = URL::temporarySignedRoute(
                $routeName,
                now()->addMinutes(self::TTL_MINUTES),
                $params,
                false
            );
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Parameter tautan tidak valid.',
                'error' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'url' => $url,
            'expires_in' => self::TTL_MINUTES * 60,
        ]);
    }

    private function userHasAllowedRole($user, array $allowedRoles): bool
    {
        if (!$user) {
            return false;
        }

        $activeSemester = Semester::where('periode_aktif', 1)->first();
        if ($activeSemester && $user->hasRole($allowedRoles, $activeSemester->nama)) {
            return true;
        }

        return $user->roles()
            ->whereIn('name', $allowedRoles)
            ->exists();
    }
}
