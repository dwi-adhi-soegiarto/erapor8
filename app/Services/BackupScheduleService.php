<?php

namespace App\Services;

use Symfony\Component\Process\Process;

class BackupScheduleService
{
    public const DEFAULT_TIME = '22:00';
    public const DEFAULT_RETENTION = 7;

    /**
     * Ambil status jadwal backup harian dari Windows Task Scheduler.
     */
    public function getStatus(): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [
                'supported' => false,
                'enabled' => false,
                'time' => self::DEFAULT_TIME,
                'retention' => self::DEFAULT_RETENTION,
                'next_run' => null,
                'last_run' => null,
                'error' => 'Penjadwalan otomatis via UI hanya tersedia pada server Windows.',
            ];
        }

        $scriptPath = base_path('scripts/toggle-backup-schedule.ps1');
        if (!is_file($scriptPath)) {
            return [
                'supported' => false,
                'enabled' => false,
                'time' => self::DEFAULT_TIME,
                'retention' => self::DEFAULT_RETENTION,
                'next_run' => null,
                'last_run' => null,
                'error' => 'Skrip penjadwalan backup tidak ditemukan.',
            ];
        }

        $result = $this->runPowerShell($scriptPath, ['-Status', '-Json']);
        if (!$result['ok']) {
            return [
                'supported' => true,
                'enabled' => false,
                'time' => self::DEFAULT_TIME,
                'retention' => self::DEFAULT_RETENTION,
                'next_run' => null,
                'last_run' => null,
                'error' => $result['error'],
            ];
        }

        $decoded = json_decode($result['output'], true);
        if (!is_array($decoded)) {
            return [
                'supported' => true,
                'enabled' => false,
                'time' => self::DEFAULT_TIME,
                'retention' => self::DEFAULT_RETENTION,
                'next_run' => null,
                'last_run' => null,
                'error' => null,
            ];
        }

        return [
            'supported' => true,
            'enabled' => (bool) ($decoded['enabled'] ?? false),
            'time' => (string) ($decoded['time'] ?? self::DEFAULT_TIME),
            'retention' => max(1, (int) ($decoded['keep'] ?? self::DEFAULT_RETENTION)),
            'next_run' => $decoded['nextRunTime'] ?? null,
            'last_run' => $decoded['lastRunTime'] ?? null,
            'error' => null,
        ];
    }

    /**
     * Aktifkan, perbarui, atau nonaktifkan jadwal backup harian Windows Task Scheduler.
     */
    public function updateSchedule(bool $enabled, string $time, int $retention): array
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return [
                'ok' => false,
                'message' => 'Penjadwalan otomatis via UI hanya tersedia pada server Windows.',
                'schedule' => $this->getStatus(),
            ];
        }

        $scriptPath = base_path('scripts/toggle-backup-schedule.ps1');
        if (!is_file($scriptPath)) {
            return [
                'ok' => false,
                'message' => 'Skrip penjadwalan backup tidak ditemukan.',
                'schedule' => $this->getStatus(),
            ];
        }

        $args = $enabled
            ? ['-Enable', '-Time', $time, '-Keep', (string) $retention]
            : ['-Disable'];

        $result = $this->runPowerShell($scriptPath, $args);
        if (!$result['ok']) {
            return [
                'ok' => false,
                'message' => $result['error'] ?: 'Gagal memperbarui jadwal backup harian.',
                'schedule' => $this->getStatus(),
            ];
        }

        return [
            'ok' => true,
            'message' => $enabled
                ? "Backup harian aktif setiap pukul {$time} (menyimpan {$retention} berkas terbaru)."
                : 'Backup harian otomatis dinonaktifkan.',
            'schedule' => $this->getStatus(),
        ];
    }

    /**
     * Jalankan skrip PowerShell dengan parameter aman.
     *
     * @param  array<int, string>  $args
     * @return array{ok: bool, output: string, error: string}
     */
    protected function runPowerShell(string $scriptPath, array $args): array
    {
        $phpExe = PHP_BINARY ?: 'C:\eRaporSMK\php\php.exe';
        $command = array_merge([
            'powershell.exe',
            '-NoProfile',
            '-NonInteractive',
            '-ExecutionPolicy',
            'Bypass',
            '-File',
            $scriptPath,
        ], $args, [
            '-PhpExe',
            $phpExe,
            '-AppDir',
            base_path(),
        ]);

        $process = new Process($command, base_path(), null, null, 20);
        $process->run();

        if (!$process->isSuccessful()) {
            $err = trim($process->getErrorOutput() ?: $process->getOutput());

            return [
                'ok' => false,
                'output' => trim($process->getOutput()),
                'error' => $err ?: 'Perintah PowerShell gagal dijalankan.',
            ];
        }

        return [
            'ok' => true,
            'output' => trim($process->getOutput()),
            'error' => '',
        ];
    }
}
