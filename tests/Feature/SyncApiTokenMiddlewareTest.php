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

    public function test_register_route_has_throttle_middleware(): void
    {
        $route = collect(Route::getRoutes()->getRoutes())
            ->first(fn ($r) => $r->uri() === 'api/sinkronisasi/register');

        $this->assertNotNull($route);
        $middlewares = $route->gatherMiddleware();
        $hasThrottle = collect($middlewares)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));

        $this->assertTrue($hasThrottle, 'Route api/sinkronisasi/register must include throttle middleware.');
    }

    public function test_setting_controller_sync_token_admin_locks_to_active_semester_and_audits(): void
    {
        $source = file_get_contents(app_path('Http/Controllers/SettingController.php'));

        $authPos = strpos($source, 'private function authorizeSyncTokenAdmin');
        $this->assertNotFalse($authPos);
        $authSnippet = substr($source, $authPos, 500);
        $this->assertStringNotContainsString("input('semester_id')", $authSnippet);
        $this->assertStringContainsString("where('periode_aktif', 1)", $authSnippet);

        $genPos = strpos($source, 'public function generate_sync_token');
        $this->assertNotFalse($genPos);
        $genSnippet = substr($source, $genPos, 1100);
        $auditPos = strpos($genSnippet, 'AuditLogService::record');
        $this->assertNotFalse($auditPos);
        $auditSnippet = substr($genSnippet, $auditPos, 280);
        $this->assertStringNotContainsString('$plainToken', $auditSnippet);
        $this->assertStringNotContainsString('$tokenHash', $auditSnippet);

        $clearPos = strpos($source, 'public function clear_sync_token');
        $this->assertNotFalse($clearPos);
        $clearSnippet = substr($source, $clearPos, 900);
        $this->assertStringContainsString('AuditLogService::record', $clearSnippet);
        $this->assertStringContainsString('dinonaktifkan', $clearSnippet);
    }

    public function test_register_rejects_malformed_payload_with_422(): void
    {
        $response = $this->postJson('/api/sinkronisasi/register', []);

        $response->assertStatus(422);
    }

    public function test_register_blocks_unauthenticated_registration_when_school_exists(): void
    {
        $response = $this->postJson('/api/sinkronisasi/register', [
            'sekolah' => [
                'sekolah_id' => 'sek-001',
                'bentuk_pendidikan_id' => 15,
                'pengguna' => [
                    'username' => 'attacker@example.com',
                    'password' => 'Pwned123456!',
                ],
            ],
        ]);

        $response->assertStatus(403);
    }

    public function test_patch_erapor_register_guards_initialized_instance(): void
    {
        $patchPath = 'c:\\synchronizer\\patch_erapor\\SinkronisasiController.php';
        $source = file_get_contents($patchPath);

        $pos = strpos($source, 'private function create_user(');
        $this->assertNotFalse($pos);
        $snippet = substr($source, $pos, 1400);

        $this->assertStringContainsString('Sekolah::count() > 0', $snippet);
        $this->assertStringContainsString('User::count() > 0', $snippet);
        $this->assertStringContainsString('403', $snippet);
        $this->assertStringContainsString('422', $snippet);
    }

    public function test_api_key_middleware_rejects_empty_or_whitespace_header_with_401(): void
    {
        $response = $this->postJson('/api/sinkronisasi/synchronizer', [], [
            'X-Api-Key' => '   ',
        ]);

        $response->assertStatus(401);
    }

    public function test_synchronizer_rejects_disallowed_table_with_422(): void
    {
        $response = $this->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'setting_per_tahun',
            'json' => '',
        ], [
            'X-Api-Key' => 'sek-001',
        ]);

        $response->assertStatus(422);
    }

    public function test_synchronizer_enforces_sync_token_on_regular_tables(): void
    {
        $plain = bin2hex(random_bytes(32));
        Setting::create([
            'key' => 'synchronizer_api_token_hash',
            'sekolah_id' => 'sek-001',
            'value' => hash('sha256', $plain),
        ]);

        // Missing token on regular table -> 403
        $missing = $this->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'ptk',
            'json' => '',
        ], [
            'X-Api-Key' => 'sek-001',
        ]);
        $missing->assertStatus(403);

        // Wrong token on regular table -> 403
        $wrong = $this->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'ptk',
            'json' => '',
        ], [
            'X-Api-Key' => 'sek-001',
            'X-Sync-Token' => 'bad-token',
        ]);
        $wrong->assertStatus(403);

        // Valid token on regular table (empty json) -> 200
        $valid = $this->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'ptk',
            'json' => '',
        ], [
            'X-Api-Key' => 'sek-001',
            'X-Sync-Token' => $plain,
        ]);
        $valid->assertOk()->assertJsonPath('processed', 0);
    }

    public function test_patch_erapor_synchronizer_has_allowlist_and_global_token_check(): void
    {
        $source = file_get_contents('c:\\synchronizer\\patch_erapor\\SinkronisasiController.php');

        $pos = strpos($source, 'private const ALLOWED_SYNC_TABLES');
        $this->assertNotFalse($pos);
        $allowlistSnippet = substr($source, $pos, 450);

        $this->assertStringContainsString('verifySyncTokenForSekolah', $source);
        $this->assertStringNotContainsString("'setting_per_tahun'", $allowlistSnippet);
        $this->assertStringNotContainsString("'anggota_rombel'", $allowlistSnippet);
        $this->assertStringNotContainsString("'pd'", $allowlistSnippet);
    }

    public function test_verify_ownership_trims_api_key_header(): void
    {
        $request = Request::create('/api/sinkronisasi/synchronizer', 'POST');
        $request->headers->set('X-Api-Key', '  sek-001  ');
        $this->app->instance('request', $request);

        $controller = app(SinkronisasiController::class);
        $method = new \ReflectionMethod($controller, 'verifySynchronizerSchoolOwnership');
        $method->setAccessible(true);

        [$payload, $sekolah, $error] = $method->invoke($controller, [['sekolah_id' => 'sek-001', 'npsn' => '12345678']]);

        $this->assertNull($error);
        $this->assertSame('sek-001', $sekolah->sekolah_id);
        $this->assertSame('12345678', $payload->npsn);
    }

    public function test_sinkronisasi_controller_does_not_leak_exception_message_in_admin_endpoints(): void
    {
        foreach ([
            app_path('Http/Controllers/SinkronisasiController.php'),
            'c:\\synchronizer\\patch_erapor\\SinkronisasiController.php',
        ] as $path) {
            $source = file_get_contents($path);

            $cekPos = strpos($source, 'private function cekAdminFromSynchronizer');
            $this->assertNotFalse($cekPos);
            $cekSnippet = substr($source, $cekPos, 1100);
            $this->assertStringNotContainsString("\$e->getMessage(),", $cekSnippet, "cekAdminFromSynchronizer in {$path} leaks exception message.");

            $updPos = strpos($source, 'private function updateAdminFromSynchronizer');
            $this->assertNotFalse($updPos);
            $updSnippet = substr($source, $updPos, 2800);
            $this->assertStringNotContainsString("'message' => 'Terjadi kesalahan internal saat memperbarui akun Administrator e-Rapor: ' . \$e->getMessage()", $updSnippet, "updateAdminFromSynchronizer in {$path} leaks exception message.");
            $this->assertStringNotContainsString("->orWhere('sekolah_id', \$sekolah->sekolah_id)", $updSnippet, "Redundant tautology remains in {$path}.");
        }
    }

    public function test_api_key_middleware_guards_pgsql_uuid_format(): void
    {
        $source = file_get_contents(app_path('Http/Middleware/ApiKeyMiddleware.php'));
        $this->assertStringContainsString('isUuid', $source);
    }

    public function test_prepare_receive_disallows_classes_and_handles_invalid_payloads(): void
    {
        $objPayload = rawurlencode(base64_encode(gzcompress(serialize(new \DateTimeImmutable('2026-01-01')))));
        $receivedObj = prepare_receive($objPayload);
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $receivedObj);

        $this->assertSame('', prepare_receive('not-valid-base64!!!'));
        $this->assertSame('', prepare_receive(rawurlencode(base64_encode('not-zlib-data'))));
        $this->assertSame('', prepare_receive(''));

        $valid = prepare_send(json_encode(['ok' => true]));
        $this->assertSame('{"ok":true}', prepare_receive($valid));

        foreach ([
            app_path('Helpers/functions.php'),
            'c:\\synchronizer\\patch_erapor\\functions.php',
            'c:\\synchronizer\\dataweb\\app\\Helpers\\functions.php',
        ] as $path) {
            $source = file_get_contents($path);
            $pos = strpos($source, 'function prepare_receive');
            $this->assertNotFalse($pos, "Missing prepare_receive in {$path}");
            $snippet = substr($source, $pos, 600);
            $this->assertStringContainsString("'allowed_classes' => false", $snippet, "Missing allowed_classes=>false in {$path}");
            $this->assertStringContainsString('16 * 1024 * 1024', $snippet, "Missing gzuncompress max_length in {$path}");
        }
    }
}
