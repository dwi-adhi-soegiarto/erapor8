<?php

namespace Tests\Feature;

use App\Http\Controllers\SocialAuthController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GoogleOAuthFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
            ],
        ]);
        DB::purge('sqlite');

        Schema::connection('sqlite')->create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->index();
            $table->text('value')->nullable();
            $table->string('sekolah_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->timestamps();
        });
    }

    public function test_social_auth_controller_falls_back_to_config_when_settings_table_is_empty(): void
    {
        config([
            'services.google.client_id' => '123456-test.apps.googleusercontent.com',
            'services.google.client_secret' => 'GOCSPX-test-secret',
        ]);

        $this->assertSame('123456-test.apps.googleusercontent.com', SocialAuthController::getClientId());
        $this->assertSame('GOCSPX-test-secret', SocialAuthController::getClientSecret());
    }

    public function test_social_auth_controller_prefers_database_setting_over_config_fallback(): void
    {
        config([
            'services.google.client_id' => 'fallback-id.apps.googleusercontent.com',
            'services.google.client_secret' => 'fallback-secret',
        ]);

        DB::table('settings')->insert([
            ['key' => 'google_client_id', 'value' => 'db-id.apps.googleusercontent.com'],
            ['key' => 'google_oauth_enabled', 'value' => '1'],
        ]);

        $this->assertSame('db-id.apps.googleusercontent.com', SocialAuthController::getClientId());
        $this->assertTrue(SocialAuthController::isEnabled());
    }
}
