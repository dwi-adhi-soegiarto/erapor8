<?php

namespace Tests\Feature;

use App\Console\Commands\Restore;
use App\Models\User;
use App\Services\PostgresRestoreService;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\TestCase;

class BackupRestoreEndpointTest extends TestCase
{
    public function test_proses_restore_route_is_registered_and_requires_authentication(): void
    {
        $routes = collect(Route::getRoutes())->filter(
            fn ($route) => $route->uri() === 'api/setting/proses-restore' && in_array('POST', $route->methods(), true)
        );

        $this->assertNotEmpty($routes, 'Route POST api/setting/proses-restore harus terdaftar.');

        $response = $this->postJson('/api/setting/proses-restore', [
            'zip_file' => 'sample.zip',
        ]);

        $response->assertStatus(401);
    }

    public function test_proses_restore_rejects_non_admin_user(): void
    {
        $user = new User(['name' => 'Guru Biasa', 'email' => 'guru@example.test']);
        $this->actingAs($user, 'sanctum');

        $response = $this->postJson('/api/setting/proses-restore', [
            'zip_file' => 'sample.zip',
        ]);

        $response->assertStatus(403);
    }

    public function test_restore_command_uses_postgres_restore_service(): void
    {
        $method = new ReflectionMethod(Restore::class, 'handle');
        $paramTypes = array_map(
            fn ($param) => $param->getType()?->getName(),
            $method->getParameters()
        );

        $this->assertContains(PostgresRestoreService::class, $paramTypes);
    }
}
