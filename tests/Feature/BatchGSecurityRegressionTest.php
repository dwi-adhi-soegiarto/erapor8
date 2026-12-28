<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BatchGSecurityRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('nisn')->nullable();
            $table->string('nuptk')->nullable();
            $table->string('password');
            $table->integer('active')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_auth_routes_are_rate_limited_and_register_uses_https(): void
    {
        $routes = collect(Route::getRoutes())->keyBy(fn ($r) => $r->uri());

        foreach (['api/auth/login', 'api/auth/register', 'api/auth/reset-password', 'api/auth/get-email'] as $uri) {
            $this->assertTrue($routes->has($uri), "Missing route: {$uri}");
            $middleware = $routes->get($uri)->gatherMiddleware();
            $hasThrottle = collect($middleware)->contains(fn ($m) => is_string($m) && str_starts_with($m, 'throttle:'));
            $this->assertTrue($hasThrottle, "Route {$uri} must have throttle middleware.");
        }

        $authSrc = file_get_contents(app_path('Http/Controllers/AuthController.php'));
        $this->assertStringNotContainsString('http://sync.erapor-smk.net', $authSrc);
        $this->assertStringContainsString('https://sync.erapor-smk.net', $authSrc);
    }

    public function test_login_prevents_account_enumeration(): void
    {
        User::create([
            'user_id' => (string) Str::uuid(),
            'name' => 'Existing User',
            'email' => 'ada@example.test',
            'password' => Hash::make('correct-password'),
            'active' => 1,
        ]);

        $unknown = $this->postJson('/api/auth/login', [
            'email' => 'tidakada@example.test',
            'password' => 'wrong',
        ]);
        $wrongPw = $this->postJson('/api/auth/login', [
            'email' => 'ada@example.test',
            'password' => 'wrong',
        ]);

        $unknown->assertStatus(422);
        $wrongPw->assertStatus(422);
        $this->assertSame($unknown->json('message'), $wrongPw->json('message'));
    }

    public function test_no_raw_order_by_sortby_or_target_v_html_sinks_remain(): void
    {
        $controllers = glob(app_path('Http/Controllers/*.php'));
        foreach ($controllers as $file) {
            $src = file_get_contents($file);
            $this->assertStringNotContainsString(
                'orderBy(request()->sortby',
                $src,
                "Raw orderBy(request()->sortby) found in {$file}"
            );
        }

        foreach ([
            'resources/js/pages/pkl/perencanaan.vue',
            'resources/js/pages/sinkronisasi/dapodik.vue',
            'resources/js/pages/walas/pkl.vue',
        ] as $rel) {
            $vue = file_get_contents(base_path($rel));
            $this->assertStringNotContainsString('v-html=', $vue, "v-html found in {$rel}");
        }
    }
}
