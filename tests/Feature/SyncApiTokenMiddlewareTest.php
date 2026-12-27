<?php

namespace Tests\Feature;

use App\Http\Controllers\SinkronisasiController;
use App\Models\Sekolah;
use App\Models\Setting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SyncApiTokenMiddlewareTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::dropIfExists('settings');
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('sekolah_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('sekolah');
        Schema::create('sekolah', function (Blueprint $table) {
            $table->string('sekolah_id')->primary();
            $table->string('npsn')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Sekolah::create([
            'sekolah_id' => 'sek-001',
            'npsn' => '12345678',
            'nama' => 'SMK Negeri 1',
        ]);
    }

    public function test_synchronizer_route_has_throttle_middleware(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'api/sinkronisasi/synchronizer');

        $this->assertNotNull($route);
        $middlewares = $route->gatherMiddleware();
        $hasThrottle = collect($middlewares)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));

        $this->assertTrue($hasThrottle, 'Route api/sinkronisasi/synchronizer must include throttle middleware.');
    }

    public function test_setting_controller_exposes_admin_sync_token_routes(): void
    {
        $routes = collect(Route::getRoutes()->getRoutes())->pluck('uri')->all();

        $this->assertContains('api/setting/sync-token/status', $routes);
        $this->assertContains('api/setting/sync-token/generate', $routes);
        $this->assertContains('api/setting/sync-token/clear', $routes);
    }

    public function test_verify_ownership_allows_legacy_mode_when_no_token_hash_set(): void
    {
        $request = Request::create('/api/sinkronisasi/synchronizer', 'POST');
        $request->headers->set('X-Api-Key', 'sek-001');
        $this->app->instance('request', $request);

        $controller = app(SinkronisasiController::class);
        $method = new \ReflectionMethod($controller, 'verifySynchronizerSchoolOwnership');
        $method->setAccessible(true);

        [$payload, $sekolah, $error] = $method->invoke($controller, [['sekolah_id' => 'sek-001', 'npsn' => '12345678']]);

        $this->assertNull($error);
        $this->assertSame('sek-001', $sekolah->sekolah_id);
        $this->assertSame('12345678', $payload->npsn);
    }

    public function test_verify_ownership_enforces_token_when_hash_is_configured(): void
    {
        $plain = bin2hex(random_bytes(32));
        Setting::create([
            'key' => 'synchronizer_api_token_hash',
            'sekolah_id' => 'sek-001',
            'value' => hash('sha256', $plain),
        ]);

        $controller = app(SinkronisasiController::class);
        $method = new \ReflectionMethod($controller, 'verifySynchronizerSchoolOwnership');
        $method->setAccessible(true);

        // Missing X-Sync-Token -> 403
        $missing = Request::create('/api/sinkronisasi/synchronizer', 'POST');
        $missing->headers->set('X-Api-Key', 'sek-001');
        $this->app->instance('request', $missing);
        [, , $errMissing] = $method->invoke($controller, [['sekolah_id' => 'sek-001', 'npsn' => '12345678']]);
        $this->assertNotNull($errMissing);
        $this->assertSame(403, $errMissing->getStatusCode());

        // Wrong X-Sync-Token -> 403
        $wrong = Request::create('/api/sinkronisasi/synchronizer', 'POST');
        $wrong->headers->set('X-Api-Key', 'sek-001');
        $wrong->headers->set('X-Sync-Token', 'wrong-token');
        $this->app->instance('request', $wrong);
        [, , $errWrong] = $method->invoke($controller, [['sekolah_id' => 'sek-001', 'npsn' => '12345678']]);
        $this->assertNotNull($errWrong);
        $this->assertSame(403, $errWrong->getStatusCode());

        // Whitespace-padded valid X-Sync-Token -> allowed
        $valid = Request::create('/api/sinkronisasi/synchronizer', 'POST');
        $valid->headers->set('X-Api-Key', 'sek-001');
        $valid->headers->set('X-Sync-Token', "  {$plain}  ");
        $this->app->instance('request', $valid);
        [, $sekolah, $errValid] = $method->invoke($controller, [['sekolah_id' => 'sek-001', 'npsn' => '12345678']]);
        $this->assertNull($errValid);
        $this->assertSame('sek-001', $sekolah->sekolah_id);
    }

    public function test_sinkronisasi_controller_verifies_optional_sync_token_hash(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/SinkronisasiController.php'));

        $this->assertStringContainsString('synchronizer_api_token_hash', $source);
        $this->assertStringContainsString('X-Sync-Token', $source);
        $this->assertStringContainsString("hash('sha256'", $source);
        $this->assertStringContainsString('sync_api_token', $source);
    }
}
