<?php

namespace Tests\Feature;

use App\Console\Commands\BackupDaily;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BackupScheduleEndpointTest extends TestCase
{
    public function test_backup_schedule_route_is_registered_and_requires_authentication(): void
    {
        $routes = collect(Route::getRoutes())->filter(
            fn ($route) => $route->uri() === 'api/setting/backup-schedule' && in_array('POST', $route->methods(), true)
        );

        $this->assertNotEmpty($routes, 'Route POST api/setting/backup-schedule harus terdaftar.');

        $response = $this->postJson('/api/setting/backup-schedule', [
            'enabled' => true,
            'time' => '22:00',
            'retention' => 7,
        ]);

        $response->assertStatus(401);
    }

    public function test_backup_schedule_rejects_non_admin_user(): void
    {
        $user = new User(['name' => 'Guru Biasa', 'email' => 'guru@example.test']);
        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/setting/backup-schedule', [
            'enabled' => true,
            'time' => '22:00',
            'retention' => 7,
        ]);

        $response->assertStatus(403);
    }

    public function test_backup_daily_command_prunes_old_backups_beyond_retention(): void
    {
        $tempDir = storage_path('app/private/test-backup-prune-'.uniqid());
        File::ensureDirectoryExists($tempDir);

        try {
            $files = ['2026-01-01.zip', '2026-01-02.zip', '2026-01-03.zip', '2026-01-04.zip'];
            foreach ($files as $idx => $name) {
                $path = $tempDir.DIRECTORY_SEPARATOR.$name;
                file_put_contents($path, 'zip-'.$idx);
                touch($path, 1700000000 + ($idx * 100));
            }

            $deleted = BackupDaily::pruneOldBackups($tempDir, 2);

            $this->assertSame(2, $deleted);
            $remaining = array_map('basename', glob($tempDir.DIRECTORY_SEPARATOR.'*.zip'));
            sort($remaining);
            $this->assertSame(['2026-01-03.zip', '2026-01-04.zip'], $remaining);
        } finally {
            File::deleteDirectory($tempDir);
        }
    }
}
