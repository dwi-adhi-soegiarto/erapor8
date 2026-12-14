<?php

namespace App\Console\Commands;

use App\Services\DumpPostgres;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class BackupDaily extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:backup-daily {--keep=7 : Jumlah berkas backup terbaru yang dipertahankan}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Jalankan backup database harian otomatis dan bersihkan berkas lama sesuai batas retensi.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $folder = strtolower(str_replace(' ', '-', config('app.name')));
        $backupDir = storage_path('app/private/'.$folder);
        File::ensureDirectoryExists($backupDir);
        Storage::deleteDirectory('app/backup-temp');

        $succeeded = false;

        if (function_exists('proc_open')) {
            try {
                $exitCode = $this->call('backup:run', [
                    '--only-db' => true,
                    '--disable-notifications' => true,
                ]);
                if ($exitCode === 0) {
                    $succeeded = true;
                }
            } catch (\Throwable $e) {
                Log::warning('Backup harian via pg_dump gagal, beralih ke DumpPostgres PHP.', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (!$succeeded) {
            try {
                $hasil = app(DumpPostgres::class)->backupZip($backupDir);
                $this->info('Backup PHP selesai: '.basename($hasil['zip']));
                $succeeded = true;
            } catch (\Throwable $e) {
                Log::error('Backup harian (PHP) gagal.', ['error' => $e->getMessage()]);
                $this->error('Backup harian gagal: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        $keep = max(1, (int) $this->option('keep'));
        $deleted = self::pruneOldBackups($backupDir, $keep);
        if ($deleted > 0) {
            $this->info("Retensi backup: {$deleted} berkas lama dihapus (menyimpan {$keep} terbaru).");
        }

        return self::SUCCESS;
    }

    /**
     * Hapus berkas .zip terlama di direktori backup agar tersisa maksimal $keep berkas terbaru.
     */
    public static function pruneOldBackups(string $directory, int $keep): int
    {
        if ($keep < 1 || !is_dir($directory)) {
            return 0;
        }

        $files = glob(rtrim($directory, '\\/').DIRECTORY_SEPARATOR.'*.zip') ?: [];
        if (count($files) <= $keep) {
            return 0;
        }

        usort($files, static function (string $a, string $b): int {
            return (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0);
        });

        $toDelete = array_slice($files, $keep);
        $deleted = 0;

        foreach ($toDelete as $path) {
            if (@unlink($path)) {
                $deleted++;
            }
        }

        return $deleted;
    }
}
