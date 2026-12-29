<?php

namespace App\Services;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;

/**
 * Optional read-only diagnostics against a co-located Dapodik PostgreSQL 9.2+
 * database using the least-privilege `dapodik_user` role (SELECT only on
 * `public`, `ref`, `nilai`). Safe no-op when unconfigured or unreachable.
 */
class DapodikReadOnlyDiagnosticService
{
    private const CONNECTION = 'dapodik_ro';

    public function __construct(
        private bool $useQualifiedSchemas = true,
    ) {}

    public function isConfigured(): bool
    {
        $database = trim((string) Config::get('database.connections.' . self::CONNECTION . '.database', ''));
        $username = trim((string) Config::get('database.connections.' . self::CONNECTION . '.username', ''));
        $password = (string) Config::get('database.connections.' . self::CONNECTION . '.password', '');

        return $database !== '' && $username !== '' && $password !== '';
    }

    /**
     * Preflight read-only check whether a rombongan_belajar is active in Dapodik.
     *
     * @return array{checked: bool, exists: bool|null, reason: string|null}
     */
    public function checkRombelExists(string $rombonganBelajarId, string $semesterId): array
    {
        if (!$this->isConfigured()) {
            return ['checked' => false, 'exists' => null, 'reason' => 'not_configured'];
        }

        try {
            $exists = DB::connection(self::CONNECTION)
                ->table($this->table('public', 'rombongan_belajar'))
                ->where('rombongan_belajar_id', $rombonganBelajarId)
                ->where('semester_id', $semesterId)
                ->where('soft_delete', 0)
                ->exists();

            return ['checked' => true, 'exists' => $exists, 'reason' => null];
        } catch (\Throwable $e) {
            return ['checked' => false, 'exists' => null, 'reason' => 'unreachable'];
        }
    }

    /**
     * Read-only verification against `nilai.matev_rapor` and `nilai.nilai_rapor`
     * after sending grades through Dapodik Web Service.
     *
     * @param  array<int, string>  $expectedIdEvaluasi
     * @return array{checked: bool, matev_count: int|null, nilai_count: int|null, missing_evaluasi: array<int, string>, reason: string|null}
     */
    public function verifyPostSendNilai(string $rombonganBelajarId, array $expectedIdEvaluasi = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'checked' => false,
                'matev_count' => null,
                'nilai_count' => null,
                'missing_evaluasi' => [],
                'reason' => 'not_configured',
            ];
        }

        try {
            $conn = DB::connection(self::CONNECTION);

            $matevIds = $conn->table($this->table('nilai', 'matev_rapor'))
                ->where('rombongan_belajar_id', $rombonganBelajarId)
                ->where('soft_delete', 0)
                ->pluck('id_evaluasi')
                ->map(fn ($id) => (string) $id)
                ->values()
                ->all();

            $targetEvalIds = !empty($expectedIdEvaluasi)
                ? array_values(array_unique(array_filter(array_map('strval', $expectedIdEvaluasi))))
                : $matevIds;

            $nilaiCount = 0;
            $presentEvalIds = [];

            if (!empty($targetEvalIds)) {
                $nilaiQuery = $conn->table($this->table('nilai', 'nilai_rapor'))
                    ->whereIn('id_evaluasi', $targetEvalIds)
                    ->where('soft_delete', 0);

                $nilaiCount = (int) (clone $nilaiQuery)->count();
                $presentEvalIds = (clone $nilaiQuery)
                    ->distinct()
                    ->pluck('id_evaluasi')
                    ->map(fn ($id) => (string) $id)
                    ->all();
            }

            $missingEvaluasi = array_values(array_diff($targetEvalIds, $presentEvalIds));

            return [
                'checked' => true,
                'matev_count' => count($matevIds),
                'nilai_count' => $nilaiCount,
                'missing_evaluasi' => $missingEvaluasi,
                'reason' => null,
            ];
        } catch (\Throwable $e) {
            return [
                'checked' => false,
                'matev_count' => null,
                'nilai_count' => null,
                'missing_evaluasi' => [],
                'reason' => 'unreachable',
            ];
        }
    }

    private function table(string $schema, string $name): string
    {
        return $this->useQualifiedSchemas ? "{$schema}.{$name}" : $name;
    }
}
