<?php

namespace Tests\Feature;

use App\Console\Commands\Update;
use Tests\TestCase;

class UpdateCommandSafeguardTest extends TestCase
{
    public function test_update_command_defines_skip_backup_option(): void
    {
        $command = new Update();
        $definition = $command->getDefinition();

        $this->assertTrue(
            $definition->hasOption('skip-backup'),
            'Command app:update harus memiliki opsi --skip-backup.'
        );
    }

    public function test_update_command_runs_pre_update_backup_before_migrate_and_seeders(): void
    {
        $contents = file_get_contents(app_path('Console/Commands/Update.php'));
        $this->assertNotFalse($contents);

        $backupPos = strpos($contents, "option('skip-backup')");
        $migratePos = strpos($contents, "'migrate'");
        $seedPos = strpos($contents, "'db:seed'");

        $this->assertNotFalse($backupPos, 'Update.php harus mengecek opsi --skip-backup untuk backup pra-update.');
        $this->assertNotFalse($migratePos);
        $this->assertNotFalse($seedPos);
        $this->assertLessThan($migratePos, $backupPos, 'Backup pra-update harus dijalankan sebelum migrate.');
        $this->assertLessThan($seedPos, $backupPos, 'Backup pra-update harus dijalankan sebelum db:seed.');
    }

    public function test_all_seeders_called_by_update_command_never_use_truncate(): void
    {
        $updateSource = file_get_contents(app_path('Console/Commands/Update.php'));
        $this->assertNotFalse($updateSource);

        preg_match_all("/'--class'\s*=>\s*'([^']+)'/", $updateSource, $matches);
        $seeders = array_unique($matches[1] ?? []);
        $this->assertNotEmpty($seeders, 'Update.php harus memanggil minimal satu seeder.');

        foreach ($seeders as $seederClass) {
            $seederPath = database_path('seeders/' . str_replace('\\', '/', $seederClass) . '.php');
            $this->assertFileExists($seederPath, "Seeder {$seederClass} tidak ditemukan di {$seederPath}");

            $source = file_get_contents($seederPath);
            $this->assertNotFalse($source);
            $uncommented = preg_replace('/\/\*[\s\S]*?\*\//', '', $source);
            $uncommented = preg_replace('/\/\/.*$/m', '', $uncommented);

            $this->assertDoesNotMatchRegularExpression(
                '/->\s*truncate\s*\(|\bTRUNCATE\b/i',
                $uncommented,
                "Seeder {$seederClass} tidak boleh memakai truncate() karena PostgreSQL mengkompilasinya menjadi TRUNCATE ... CASCADE."
            );
        }
    }

    public function test_no_seeder_in_database_uses_truncate(): void
    {
        $files = glob(database_path('seeders/*.php')) ?: [];
        $this->assertNotEmpty($files);

        $offenders = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertNotFalse($source);
            $uncommented = preg_replace('/\/\*[\s\S]*?\*\//', '', $source);
            $uncommented = preg_replace('/\/\/.*$/m', '', $uncommented);

            if (preg_match('/->\s*truncate\s*\(|\bTRUNCATE\b/i', $uncommented)) {
                $offenders[] = basename($file);
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'Seeder berikut masih memakai truncate() (berbahaya di PostgreSQL karena TRUNCATE ... CASCADE): ' . implode(', ', $offenders)
        );
    }

    public function test_no_artisan_command_calls_destructive_database_commands(): void
    {
        $files = glob(app_path('Console/Commands/*.php')) ?: [];
        $this->assertNotEmpty($files);

        $offenders = [];
        foreach ($files as $file) {
            $source = file_get_contents($file);
            $this->assertNotFalse($source);
            $uncommented = preg_replace('/\/\*[\s\S]*?\*\//', '', $source);
            $uncommented = preg_replace('/\/\/.*$/m', '', $uncommented);

            if (preg_match('/\b(migrate:fresh|migrate:refresh|migrate:reset|db:wipe)\b/i', $uncommented)) {
                $offenders[] = basename($file);
            }
        }

        $this->assertSame([], $offenders, 'Command berikut memanggil perintah DB destruktif.');
    }

    public function test_app_service_provider_prohibits_destructive_commands_in_production(): void
    {
        $source = file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertNotFalse($source);

        $this->assertMatchesRegularExpression(
            '/DB::prohibitDestructiveCommands\s*\(\s*\$this->app->isProduction\(\)\s*\)/',
            $source,
            'AppServiceProvider::boot() harus memanggil DB::prohibitDestructiveCommands($this->app->isProduction()).'
        );
    }
}
