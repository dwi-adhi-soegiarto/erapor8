<?php

namespace App\Services;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

class PostgresRestoreService
{
    public function __construct(
        private readonly BackupArchiveService $backupArchiveService
    ) {
    }

    public function buildDropAndRecreateSchemasSql(): string
    {
        return implode("\n", [
            'DROP SCHEMA IF EXISTS "public" CASCADE;',
            'DROP SCHEMA IF EXISTS "dapodik" CASCADE;',
            'DROP SCHEMA IF EXISTS "ref" CASCADE;',
            'CREATE SCHEMA "public";',
            'CREATE SCHEMA "dapodik";',
            'CREATE SCHEMA "ref";',
        ]);
    }

    /**
     * @param  array{host?: string, port?: string|int, username?: string, database?: string}  $connectionConfig
     * @return list<string>
     */
    public function buildPsqlArguments(array $connectionConfig, string $sqlPath): array
    {
        $args = [
            '-h', (string) ($connectionConfig['host'] ?? '127.0.0.1'),
            '-p', (string) ($connectionConfig['port'] ?? '5432'),
            '-U', (string) ($connectionConfig['username'] ?? 'postgres'),
            '-d', (string) ($connectionConfig['database'] ?? 'postgres'),
            '-v', 'ON_ERROR_STOP=1',
            '-f', $sqlPath,
        ];

        return $args;
    }

    public function findPsqlBinary(): string
    {
        $dumpBinaryPath = config('database.connections.pgsql.dump.dump_binary_path');
        $candidates = [];

        if (is_string($dumpBinaryPath) && trim($dumpBinaryPath) !== '') {
            $base = rtrim(trim($dumpBinaryPath), '/\\');
            $candidates[] = $base . DIRECTORY_SEPARATOR . 'psql.exe';
            $candidates[] = $base . DIRECTORY_SEPARATOR . 'psql';
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates[] = 'C:\\eRaporSMK\\database\\bin\\psql.exe';
            $candidates[] = 'C:\\Program Files\\PostgreSQL\\16\\bin\\psql.exe';
            $candidates[] = 'C:\\Program Files\\PostgreSQL\\15\\bin\\psql.exe';
            $candidates[] = 'C:\\Program Files\\PostgreSQL\\14\\bin\\psql.exe';
        } else {
            $candidates[] = '/usr/bin/psql';
            $candidates[] = '/usr/local/bin/psql';
            $candidates[] = '/usr/pgsql-16/bin/psql';
            $candidates[] = '/usr/pgsql-15/bin/psql';
            $candidates[] = '/usr/pgsql-14/bin/psql';
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return PHP_OS_FAMILY === 'Windows' ? 'psql.exe' : 'psql';
    }

    /**
     * @return array{success: bool, message: string, rolled_back: bool, safety_backup: ?string}
     */
    public function restoreFromZip(string $zipPath, ?callable $log = null, bool $runUpdate = true): array
    {
        $emit = static function (string $msg) use ($log): void {
            if ($log !== null) {
                $log($msg);
            }
        };

        $validation = $this->backupArchiveService->validateZip($zipPath);
        if (!$validation['valid'] || $validation['sql_entry'] === null) {
            return [
                'success' => false,
                'message' => $validation['message'],
                'rolled_back' => false,
                'safety_backup' => null,
            ];
        }

        $folder = strtolower(str_replace(' ', '-', (string) config('app.name', 'e-rapor-smk')));
        $backupDir = storage_path('app/private/' . $folder);

        $emit('Membuat backup darurat sebelum restore...');
        $safetyPath = $this->createSafetyBackup($backupDir);

        $tempDir = storage_path('app/backup-temp/restore-' . Str::random(10));
        $rolledBack = false;

        try {
            $sqlPath = $this->extractSqlEntry($zipPath, $validation['sql_entry'], $tempDir);

            $emit('Membersihkan schema public, dapodik, ref dan mengimpor database (ON_ERROR_STOP=1)...');
            $this->executeSqlImport($sqlPath);

            if ($runUpdate) {
                $emit('Menjalankan sinkronisasi skema & cache (app:update --skip-backup)...');
                $updateExit = Artisan::call('app:update', ['--skip-backup' => true]);
                if ($updateExit !== 0) {
                    throw new RuntimeException('Perintah app:update --skip-backup gagal dengan kode ' . $updateExit . '.');
                }
            }

            if ($safetyPath !== null && is_file($safetyPath)) {
                File::delete($safetyPath);
                $safetyPath = null;
            }

            return [
                'success' => true,
                'message' => 'Database berhasil di-restore dengan aman.',
                'rolled_back' => false,
                'safety_backup' => null,
            ];
        } catch (\Throwable $e) {
            if ($safetyPath !== null && is_file($safetyPath)) {
                $emit('Restore gagal, mencoba auto-rollback ke backup darurat...');
                try {
                    $safetyValidation = $this->backupArchiveService->validateZip($safetyPath);
                    if ($safetyValidation['valid'] && $safetyValidation['sql_entry'] !== null) {
                        $rollbackDir = storage_path('app/backup-temp/rollback-' . Str::random(10));
                        try {
                            $rollbackSql = $this->extractSqlEntry($safetyPath, $safetyValidation['sql_entry'], $rollbackDir);
                            $this->executeSqlImport($rollbackSql);
                            $rolledBack = true;
                        } finally {
                            File::deleteDirectory($rollbackDir);
                        }
                    }
                } catch (\Throwable $rollbackError) {
                    $emit('Auto-rollback gagal: ' . $rollbackError->getMessage());
                }
            }

            $detail = $e->getMessage();
            if ($rolledBack) {
                $detail .= ' Database telah dikembalikan otomatis ke kondisi sebelum restore.';
            } elseif ($safetyPath !== null) {
                $detail .= ' Backup darurat tersimpan di: ' . $safetyPath;
            }

            return [
                'success' => false,
                'message' => $detail,
                'rolled_back' => $rolledBack,
                'safety_backup' => $safetyPath,
            ];
        } finally {
            File::deleteDirectory($tempDir);
        }
    }

    private function createSafetyBackup(string $backupDir): ?string
    {
        if (!is_dir($backupDir)) {
            File::makeDirectory($backupDir, 0775, true);
        }

        $safetyFilename = 'safety-pre-restore-' . date('Y-m-d-H-i-s') . '.zip';
        $safetyPath = $backupDir . DIRECTORY_SEPARATOR . $safetyFilename;

        try {
            $exit = Artisan::call('backup:run', [
                '--only-db' => true,
                '--disable-notifications' => true,
                '--filename' => $safetyFilename,
            ]);
            if ($exit === 0 && is_file($safetyPath)) {
                return $safetyPath;
            }
        } catch (\Throwable $e) {
            // Lanjut ke fallback DumpPostgres di bawah.
        }

        try {
            $hasil = app(DumpPostgres::class)->backupZip($backupDir);
            if (!empty($hasil['zip']) && is_file($hasil['zip'])) {
                File::move($hasil['zip'], $safetyPath);
                return $safetyPath;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    private function extractSqlEntry(string $zipPath, string $sqlEntry, string $tempDir): string
    {
        File::ensureDirectoryExists($tempDir);

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Berkas .zip tidak dapat dibuka saat ekstraksi.');
        }

        $stream = $zip->getStream($sqlEntry);
        if ($stream === false) {
            $zip->close();
            throw new RuntimeException("File SQL {$sqlEntry} gagal dibaca dari arsip backup.");
        }

        $targetSql = $tempDir . DIRECTORY_SEPARATOR . 'restore.sql';
        $out = fopen($targetSql, 'wb');
        if ($out === false) {
            fclose($stream);
            $zip->close();
            throw new RuntimeException('Tidak dapat membuat file sementara untuk ekstraksi SQL.');
        }

        stream_copy_to_stream($stream, $out);
        fclose($out);
        fclose($stream);
        $zip->close();

        return $targetSql;
    }

    private function executeSqlImport(string $sqlPath): void
    {
        $defaultConnection = config('database.default', 'pgsql');
        $connConfig = config("database.connections.{$defaultConnection}", []);

        if (($connConfig['driver'] ?? null) !== 'pgsql') {
            throw new RuntimeException('PostgresRestoreService hanya mendukung driver pgsql.');
        }

        $dbName = (string) ($connConfig['database'] ?? '');
        if ($dbName === '') {
            throw new RuntimeException('Nama database PostgreSQL tidak ditemukan di konfigurasi.');
        }

        // Putus koneksi aktif lain agar DROP SCHEMA ... CASCADE tidak terblokir lock.
        DB::connection($defaultConnection)->statement(
            'SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname = ? AND pid <> pg_backend_pid()',
            [$dbName]
        );
        DB::disconnect($defaultConnection);

        $psql = $this->findPsqlBinary();
        $env = [
            'PGPASSWORD' => (string) ($connConfig['password'] ?? ''),
        ];

        $resetSqlFile = dirname($sqlPath) . DIRECTORY_SEPARATOR . 'reset-schemas.sql';
        File::put($resetSqlFile, $this->buildDropAndRecreateSchemasSql());

        try {
            $this->runPsqlFile($psql, $connConfig, $resetSqlFile, $env, 'Reset schema gagal');
            $this->runPsqlFile($psql, $connConfig, $sqlPath, $env, 'Impor SQL gagal');
        } finally {
            File::delete($resetSqlFile);
        }
    }

    /**
     * @param  array<string, mixed>  $connConfig
     * @param  array<string, string>  $env
     */
    private function runPsqlFile(string $psql, array $connConfig, string $filePath, array $env, string $errorPrefix): void
    {
        $args = array_merge([$psql], $this->buildPsqlArguments($connConfig, $filePath));
        $process = new Process($args, null, $env, null, 0);
        $process->run();

        if (!$process->isSuccessful()) {
            $errorOutput = trim($process->getErrorOutput() ?: $process->getOutput());
            throw new RuntimeException($errorPrefix . ': ' . ($errorOutput !== '' ? $errorOutput : 'exit code ' . $process->getExitCode()));
        }
    }
}
