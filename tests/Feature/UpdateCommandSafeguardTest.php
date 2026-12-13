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
}
