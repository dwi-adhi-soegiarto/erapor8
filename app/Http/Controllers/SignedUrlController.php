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
        'template-tp' => ['admin', 'waka', 'guru', 'wali', 'pembimbing'],
        'template-sumatif-lingkup-materi' => ['admin', 'waka', 'guru', 'wali', 'pembimbing'],
        'template-sumatif-akhir-semester' => ['admin', 'waka', 'guru', 'wali', 'pembimbing'],
        'template-nilai-akhir' => ['admin', 'waka', 'guru', 'wali', 'pembimbing'],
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
        'sertifikat' => ['admin', 'waka', 'wali', 'guru', 'kaprog', 'internal'],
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
        if (!$user || empty($user->sekolah_id)) {
            return response()->json([
                'message' => 'Akses ditolak. Akun Anda tidak terhubung dengan sekolah.',
            ], 403);
        }

        if (!$this->userHasAllowedRole($user, $allowedRoles, $params['semester_id'] ?? null)) {
            return response()->json([
                'message' => 'Akses ditolak. Anda tidak memiliki hak akses untuk tautan ini.',
            ], 403);
        }

        // Prevent cross-school requests when sekolah_id is provided.
        if (isset($params['sekolah_id']) && (string) $params['sekolah_id'] !== (string) $user->sekolah_id) {
            return response()->json([
                'message' => 'Akses ditolak. Sekolah tidak sesuai dengan akun Anda.',
            ], 403);
        }

        if (!$this->userOwnsTargetRecords($user, $routeName, $params)) {
            return response()->json([
                'message' => 'Akses ditolak. Data tidak berada pada sekolah Anda.',
            ], 403);
        }

        // Prevent non-privileged roles from generating signed URLs for other teachers' records.
        if (!$this->userHasAllowedRole($user, ['admin', 'waka'])) {
            $semesterId = $params['semester_id'] ?? null;

            if (in_array($routeName, ['ketidakhadiran-template', 'unduh-leger-nilai-kurmer', 'unduh-leger-nilai-akhir'], true)) {
                $rombelId = $params['rombongan_belajar_id'] ?? null;
                $ownsRombel = $rombelId && $user->guru_id && \App\Models\RombonganBelajar::where('rombongan_belajar_id', $rombelId)
                    ->where('sekolah_id', $user->sekolah_id)
                    ->where('guru_id', $user->guru_id)
                    ->exists();
                if (!$ownsRombel) {
                    return response()->json([
                        'message' => 'Akses ditolak. Anda bukan wali kelas rombel tersebut.',
                    ], 403);
                }
            }

            if (str_starts_with($routeName, 'template-') && !empty($params['pembelajaran_id'])) {
                $ownsPb = $user->guru_id && \App\Models\Pembelajaran::where('pembelajaran_id', $params['pembelajaran_id'])
                    ->where('sekolah_id', $user->sekolah_id)
                    ->where(function ($q) use ($user) {
                        $q->where('guru_id', $user->guru_id)
                            ->orWhere('guru_pengajar_id', $user->guru_id);
                    })
                    ->exists();
                if (!$ownsPb) {
                    return response()->json([
                        'message' => 'Akses ditolak. Anda tidak mengampu pembelajaran tersebut.',
                    ], 403);
                }
            }

            if (in_array($routeName, ['rapor-cover', 'rapor-cover-new', 'rapor-semester', 'rapor-nilai-akhir', 'rapor-p5', 'rapor-akademik', 'rapor-pelengkap'], true)) {
                $ownsTarget = false;
                if ($user->guru_id && !empty($params['anggota_rombel_id'])) {
                    $ownsTarget = \App\Models\AnggotaRombel::where('anggota_rombel_id', $params['anggota_rombel_id'])
                        ->where('sekolah_id', $user->sekolah_id)
                        ->whereHas('rombongan_belajar', function ($q) use ($user) {
                            $q->where('sekolah_id', $user->sekolah_id)
                                ->where('guru_id', $user->guru_id);
                        })
                        ->exists();
                } elseif ($user->guru_id && !empty($params['peserta_didik_id'])) {
                    $ownsTarget = \App\Models\AnggotaRombel::where('peserta_didik_id', $params['peserta_didik_id'])
                        ->where('sekolah_id', $user->sekolah_id)
                        ->when($semesterId, fn ($q) => $q->where('semester_id', $semesterId))
                        ->whereHas('rombongan_belajar', function ($q) use ($user) {
                            $q->where('sekolah_id', $user->sekolah_id)
                                ->where('guru_id', $user->guru_id);
                        })
                        ->exists();
                }
                if (!$ownsTarget) {
                    return response()->json([
                        'message' => 'Akses ditolak. Anda bukan wali kelas peserta didik tersebut.',
                    ], 403);
                }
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
            ], 422);
        }

        return response()->json([
            'url' => $url,
            'expires_in' => self::TTL_MINUTES * 60,
        ]);
    }

    private function userOwnsTargetRecords($user, string $routeName, array $params): bool
    {
        $sekolahId = (string) $user->sekolah_id;

        if (!empty($params['anggota_rombel_id'])) {
            $ok = \App\Models\AnggotaRombel::where('anggota_rombel_id', $params['anggota_rombel_id'])
                ->where('sekolah_id', $sekolahId)
                ->exists();
            if (!$ok) {
                return false;
            }
        }

        if (!empty($params['peserta_didik_id'])) {
            $ok = \App\Models\PesertaDidik::where('peserta_didik_id', $params['peserta_didik_id'])
                ->where('sekolah_id', $sekolahId)
                ->exists();
            if (!$ok) {
                return false;
            }
        }

        if (!empty($params['rombongan_belajar_id'])) {
            $ok = \App\Models\RombonganBelajar::where('rombongan_belajar_id', $params['rombongan_belajar_id'])
                ->where('sekolah_id', $sekolahId)
                ->exists();
            if (!$ok) {
                return false;
            }
        }

        if (!empty($params['pembelajaran_id'])) {
            $ok = \App\Models\Pembelajaran::where('pembelajaran_id', $params['pembelajaran_id'])
                ->where('sekolah_id', $sekolahId)
                ->exists();
            if (!$ok) {
                return false;
            }
        }

        if ($routeName === 'sertifikat') {
            if (empty($params['rencana_ukk_id'])) {
                return false;
            }
            $ok = \App\Models\RencanaUkk::where('rencana_ukk_id', $params['rencana_ukk_id'])
                ->where('sekolah_id', $sekolahId)
                ->exists();
            if (!$ok) {
                return false;
            }
        }

        return true;
    }

    private function userHasAllowedRole($user, array $allowedRoles, ?string $semesterId = null): bool
    {
        if (!$user) {
            return false;
        }

        $activeSemester = Semester::where('periode_aktif', 1)->first();
        if ($activeSemester && $user->hasRole($allowedRoles, $activeSemester->nama)) {
            return true;
        }

        // Only allow non-privileged roles on an explicitly requested historical semester
        // (e.g., Wali Kelas printing past-semester rapor). Never honor historical admin/waka.
        $nonPrivileged = array_values(array_diff($allowedRoles, ['admin', 'waka']));
        if ($semesterId && !empty($nonPrivileged)) {
            $requestedSemester = Semester::find($semesterId);
            if ($requestedSemester && $user->hasRole($nonPrivileged, $requestedSemester->nama)) {
                return true;
            }
        }

        return false;
    }
}
