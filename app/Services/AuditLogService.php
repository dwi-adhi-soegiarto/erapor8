<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AuditLogService
{
    public const CATEGORIES = [
        'kirim_nilai',
        'pengaturan',
        'pengguna',
        'pkl',
        'anomali',
        'restore',
    ];

    /**
     * Catat aktivitas kritikal secara fail-safe (tidak pernah membatalkan aksi utama).
     */
    public static function record(
        string $category,
        string $action,
        string $description,
        array $context = [],
        ?string $sekolahId = null,
        $user = null,
    ): void {
        try {
            if (!Schema::hasTable('audit_logs')) {
                return;
            }

            $actor = $user ?? auth()->user();
            $resolvedSekolahId = $sekolahId ?? ($actor->sekolah_id ?? null);
            $ipAddress = null;
            if (app()->bound('request') && request()) {
                $ipAddress = request()->ip();
            }

            DB::table('audit_logs')->insert([
                'sekolah_id' => $resolvedSekolahId,
                'user_id' => $actor->user_id ?? ($actor->id ?? null),
                'user_email' => $actor->email ?? null,
                'category' => substr(trim($category), 0, 40),
                'action' => substr(trim($action), 0, 80),
                'description' => substr(trim($description), 0, 500),
                'context_json' => empty($context) ? null : json_encode($context, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'ip_address' => $ipAddress ? substr((string) $ipAddress, 0, 64) : null,
                'created_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('AuditLogService::record gagal', [
                'category' => $category,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Ambil daftar log aktivitas kritikal dengan filter & pagination (SQLite & PG 9.2 compatible).
     */
    public function list(
        ?string $sekolahId,
        ?string $category = null,
        ?string $search = null,
        int $perPage = 25,
        int $page = 1,
    ): array {
        if (!Schema::hasTable('audit_logs')) {
            return [
                'data' => [],
                'total' => 0,
                'per_page' => $perPage,
                'current_page' => 1,
                'last_page' => 1,
                'table_ready' => false,
            ];
        }

        $perPage = max(10, min(100, $perPage));
        $page = max(1, $page);

        $query = DB::table('audit_logs');
        if ($sekolahId) {
            $query->where(function ($q) use ($sekolahId) {
                $q->where('sekolah_id', $sekolahId)->orWhereNull('sekolah_id');
            });
        }
        if ($category && $category !== 'semua') {
            $query->where('category', $category);
        }
        if ($search !== null && trim($search) !== '') {
            $needle = '%'.mb_strtolower(trim($search)).'%';
            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(description) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(action) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(user_email, \'\')) LIKE ?', [$needle]);
            });
        }

        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min($page, $lastPage);

        $rows = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get()
            ->map(function ($row) {
                return [
                    'id' => $row->id,
                    'category' => $row->category,
                    'action' => $row->action,
                    'description' => $row->description,
                    'user_email' => $row->user_email,
                    'ip_address' => $row->ip_address,
                    'context' => $row->context_json ? json_decode($row->context_json, true) : null,
                    'created_at' => $row->created_at ? (string) $row->created_at : null,
                ];
            })
            ->values()
            ->all();

        return [
            'data' => $rows,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => $lastPage,
            'table_ready' => true,
        ];
    }
}
