<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Throwable;

class SystemHealthService
{
    public function diagnostics(): array
    {
        return [
            'checked_at' => now()->toDateTimeString(),
            'runtime' => [
                'php_version' => PHP_VERSION,
                'laravel_version' => app()->version(),
                'app_env' => config('app.env'),
                'app_debug' => (bool) config('app.debug'),
                'memory_limit' => (string) ini_get('memory_limit'),
                'max_execution_time' => (int) ini_get('max_execution_time'),
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'timezone' => (string) config('app.timezone'),
            ],
            'extensions' => $this->checkExtensions([
                'pdo_pgsql',
                'mbstring',
                'gd',
                'zip',
                'intl',
                'openssl',
                'curl',
                'fileinfo',
            ]),
            'database' => $this->checkDatabase(),
            'dapodik' => $this->checkDapodik(),
            'disk' => $this->checkDisk(),
            'backup' => $this->checkBackup(),
            'log' => $this->checkLogFile(),
        ];
    }

    public function tailLogs(int $lines = 300, ?string $level = null, ?string $q = null, ?string $logPath = null): array
    {
        $path = $logPath ?: storage_path('logs/laravel.log');
        $lines = max(50, min(2000, $lines));
        $levelFilter = $level ? strtoupper(trim($level)) : null;
        $needle = $q ? mb_strtolower(trim($q)) : null;

        if (! is_file($path) || ! is_readable($path)) {
            return [
                'exists' => false,
                'path' => basename($path),
                'size_bytes' => 0,
                'entries' => [],
                'total_returned' => 0,
            ];
        }

        $rawLines = $this->readLastLines($path, $lines);
        $entries = $this->parseLogLines($rawLines);

        $filtered = array_values(array_filter($entries, function (array $entry) use ($levelFilter, $needle) {
            if ($levelFilter && $levelFilter !== 'ALL' && $entry['level'] !== $levelFilter) {
                return false;
            }
            if ($needle !== null && $needle !== '') {
                $haystack = mb_strtolower($entry['timestamp'].' '.$entry['level'].' '.$entry['message']);
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        }));

        return [
            'exists' => true,
            'path' => basename($path),
            'size_bytes' => (int) filesize($path),
            'entries' => $filtered,
            'total_returned' => count($filtered),
        ];
    }

    private function checkExtensions(array $names): array
    {
        return array_map(fn (string $ext) => [
            'name' => $ext,
            'loaded' => extension_loaded($ext),
        ], $names);
    }

    private function checkDatabase(): array
    {
        $driver = (string) config('database.default');
        try {
            $start = microtime(true);
            $version = $driver === 'pgsql'
                ? (string) (DB::selectOne('SELECT version() AS v')->v ?? 'Unknown')
                : (string) (DB::selectOne('SELECT sqlite_version() AS v')->v ?? $driver);
            $latencyMs = round((microtime(true) - $start) * 1000, 1);

            return [
                'ok' => true,
                'driver' => $driver,
                'version' => $version,
                'latency_ms' => $latencyMs,
                'error' => null,
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'driver' => $driver,
                'version' => '-',
                'latency_ms' => null,
                'error' => $e->getMessage(),
            ];
        }
    }

    private function checkDapodik(): array
    {
        if (! config('database.connections.dapodik')) {
            return [
                'ok' => false,
                'configured' => false,
                'latency_ms' => null,
                'message' => 'Koneksi dapodik belum dikonfigurasi.',
            ];
        }

        try {
            $start = microtime(true);
            DB::connection('dapodik')->select('SELECT 1');
            $latencyMs = round((microtime(true) - $start) * 1000, 1);

            return [
                'ok' => true,
                'configured' => true,
                'latency_ms' => $latencyMs,
                'message' => 'Terhubung (read-only check OK).',
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'configured' => true,
                'latency_ms' => null,
                'message' => 'Tidak terhubung: '.$e->getMessage(),
            ];
        }
    }

    private function checkDisk(): array
    {
        $target = storage_path();
        $total = @disk_total_space($target);
        $free = @disk_free_space($target);
        if ($total === false || $free === false || $total <= 0) {
            return [
                'ok' => false,
                'path' => $target,
                'total_bytes' => 0,
                'free_bytes' => 0,
                'used_bytes' => 0,
                'used_percent' => 0,
            ];
        }
        $used = max(0, $total - $free);

        return [
            'ok' => true,
            'path' => $target,
            'total_bytes' => (int) $total,
            'free_bytes' => (int) $free,
            'used_bytes' => (int) $used,
            'used_percent' => round(($used / $total) * 100, 1),
        ];
    }

    private function checkBackup(): array
    {
        $folder = strtolower(str_replace(' ', '-', (string) config('app.name')));
        $dir = storage_path('app/private/'.$folder);
        $files = [];
        if (is_dir($dir)) {
            foreach (glob($dir.'/*.zip') ?: [] as $path) {
                $files[] = [
                    'name' => basename($path),
                    'size_bytes' => (int) filesize($path),
                    'modified_at' => date('Y-m-d H:i:s', (int) filemtime($path)),
                    'timestamp' => (int) filemtime($path),
                ];
            }
            usort($files, fn ($a, $b) => $b['timestamp'] <=> $a['timestamp']);
        }

        $schedule = null;
        if (class_exists(BackupScheduleService::class)) {
            try {
                $schedule = app(BackupScheduleService::class)->getStatus();
            } catch (Throwable) {
                $schedule = null;
            }
        }

        return [
            'directory' => $folder,
            'total_files' => count($files),
            'latest' => $files[0] ?? null,
            'schedule' => $schedule,
        ];
    }

    private function checkLogFile(): array
    {
        $path = storage_path('logs/laravel.log');
        if (! is_file($path)) {
            return ['exists' => false, 'size_bytes' => 0, 'modified_at' => null];
        }

        return [
            'exists' => true,
            'size_bytes' => (int) filesize($path),
            'modified_at' => date('Y-m-d H:i:s', (int) filemtime($path)),
        ];
    }

    /**
     * Read last N lines efficiently from the end of a potentially large file.
     */
    private function readLastLines(string $path, int $maxLines): array
    {
        $fp = @fopen($path, 'rb');
        if (! $fp) {
            return [];
        }

        $buffer = '';
        $chunkSize = 4096;
        fseek($fp, 0, SEEK_END);
        $pos = ftell($fp);
        $lineCount = 0;

        while ($pos > 0 && $lineCount <= $maxLines) {
            $readSize = min($chunkSize, $pos);
            $pos -= $readSize;
            fseek($fp, $pos, SEEK_SET);
            $chunk = fread($fp, $readSize);
            if ($chunk === false) {
                break;
            }
            $buffer = $chunk.$buffer;
            $lineCount = substr_count($buffer, "\n");
        }
        fclose($fp);

        $lines = preg_split("/\r\n|\n|\r/", trim($buffer)) ?: [];

        return array_slice($lines, -$maxLines);
    }

    private function parseLogLines(array $lines): array
    {
        $entries = [];
        $current = null;
        $pattern = '/^\[(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\]\s+[^.]+\.([A-Z]+):\s*(.*)$/';

        foreach ($lines as $line) {
            if (preg_match($pattern, $line, $m)) {
                if ($current !== null) {
                    $entries[] = $current;
                }
                $current = [
                    'timestamp' => $m[1],
                    'level' => $m[2],
                    'message' => $m[3],
                ];
            } elseif ($current !== null) {
                $current['message'] .= "\n".$line;
            } else {
                $current = [
                    'timestamp' => '-',
                    'level' => 'INFO',
                    'message' => $line,
                ];
            }
        }
        if ($current !== null) {
            $entries[] = $current;
        }

        return array_reverse($entries);
    }
}
