<?php

namespace Tests\Unit;

use App\Services\DapodikReadOnlyDiagnosticService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DapodikReadOnlyDiagnosticServiceTest extends TestCase
{
    public function test_database_config_defines_optional_dapodik_ro_connection_without_hardcoded_secret(): void
    {
        $config = require config_path('database.php');

        $this->assertArrayHasKey('dapodik_ro', $config['connections']);
        $ro = $config['connections']['dapodik_ro'];
        $this->assertSame('public, ref, nilai', $ro['search_path']);
        $this->assertSame('dapodik_user', $ro['username']);
        $this->assertSame('', $ro['password']);

        $raw = file_get_contents(config_path('database.php'));
        $this->assertStringContainsString("env('DB_DAPODIK_RO_PASSWORD'", $raw);
    }

    public function test_returns_not_configured_when_dapodik_ro_disabled_or_missing_password(): void
    {
        Config::set('database.connections.dapodik_ro.password', '');
        Config::set('database.connections.dapodik_ro.username', 'dapodik_user');

        $service = new DapodikReadOnlyDiagnosticService();
        $this->assertFalse($service->isConfigured());

        $rombel = $service->checkRombelExists('rb-1', '20252');
        $this->assertFalse($rombel['checked']);
        $this->assertNull($rombel['exists']);
        $this->assertSame('not_configured', $rombel['reason']);

        $verify = $service->verifyPostSendNilai('rb-1', ['ev-1']);
        $this->assertFalse($verify['checked']);
        $this->assertSame('not_configured', $verify['reason']);
    }

    public function test_checks_rombel_and_verifies_post_send_nilai_against_soft_delete_schema(): void
    {
        Config::set('database.connections.dapodik_ro', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'username' => 'dapodik_user',
            'password' => 'ro-test-only',
            'search_path' => 'public, ref, nilai',
        ]);
        DB::purge('dapodik_ro');

        $schema = Schema::connection('dapodik_ro');
        $schema->create('rombongan_belajar', function ($table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('semester_id');
            $table->integer('soft_delete')->default(0);
        });
        $schema->create('matev_rapor', function ($table) {
            $table->string('id_evaluasi')->primary();
            $table->string('rombongan_belajar_id');
            $table->integer('soft_delete')->default(0);
        });
        $schema->create('nilai_rapor', function ($table) {
            $table->string('nilai_id')->primary();
            $table->string('id_evaluasi');
            $table->string('anggota_rombel_id');
            $table->float('nilai_kognitif_angka')->nullable();
            $table->integer('soft_delete')->default(0);
        });

        $conn = DB::connection('dapodik_ro');
        $conn->table('rombongan_belajar')->insert([
            ['rombongan_belajar_id' => 'rb-active', 'semester_id' => '20252', 'soft_delete' => 0],
            ['rombongan_belajar_id' => 'rb-deleted', 'semester_id' => '20252', 'soft_delete' => 1],
        ]);
        $conn->table('matev_rapor')->insert([
            ['id_evaluasi' => 'ev-1', 'rombongan_belajar_id' => 'rb-active', 'soft_delete' => 0],
            ['id_evaluasi' => 'ev-2', 'rombongan_belajar_id' => 'rb-active', 'soft_delete' => 0],
            ['id_evaluasi' => 'ev-del', 'rombongan_belajar_id' => 'rb-active', 'soft_delete' => 1],
        ]);
        $conn->table('nilai_rapor')->insert([
            ['nilai_id' => 'n-1', 'id_evaluasi' => 'ev-1', 'anggota_rombel_id' => 'ar-1', 'nilai_kognitif_angka' => 88, 'soft_delete' => 0],
            ['nilai_id' => 'n-2', 'id_evaluasi' => 'ev-1', 'anggota_rombel_id' => 'ar-2', 'nilai_kognitif_angka' => 91, 'soft_delete' => 0],
            ['nilai_id' => 'n-del', 'id_evaluasi' => 'ev-2', 'anggota_rombel_id' => 'ar-1', 'nilai_kognitif_angka' => 75, 'soft_delete' => 1],
        ]);

        $service = new DapodikReadOnlyDiagnosticService(useQualifiedSchemas: false);
        $this->assertTrue($service->isConfigured());

        $active = $service->checkRombelExists('rb-active', '20252');
        $this->assertTrue($active['checked']);
        $this->assertTrue($active['exists']);

        $deleted = $service->checkRombelExists('rb-deleted', '20252');
        $this->assertTrue($deleted['checked']);
        $this->assertFalse($deleted['exists']);

        $verify = $service->verifyPostSendNilai('rb-active', ['ev-1', 'ev-2']);
        $this->assertTrue($verify['checked']);
        $this->assertSame(2, $verify['matev_count']);
        $this->assertSame(2, $verify['nilai_count']);
        $this->assertSame(['ev-2'], $verify['missing_evaluasi']);
    }

    public function test_handles_unreachable_dapodik_ro_gracefully(): void
    {
        Config::set('database.connections.dapodik_ro', [
            'driver' => 'pgsql',
            'host' => '127.0.0.1',
            'port' => '1',
            'database' => 'pendataan',
            'username' => 'dapodik_user',
            'password' => 'ro-test-only',
            'search_path' => 'public, ref, nilai',
            'options' => [\PDO::ATTR_TIMEOUT => 1],
        ]);
        DB::purge('dapodik_ro');

        $service = new DapodikReadOnlyDiagnosticService();
        $this->assertTrue($service->isConfigured());

        $rombel = $service->checkRombelExists('rb-1', '20252');
        $this->assertFalse($rombel['checked']);
        $this->assertSame('unreachable', $rombel['reason']);

        $verify = $service->verifyPostSendNilai('rb-1', ['ev-1']);
        $this->assertFalse($verify['checked']);
        $this->assertSame('unreachable', $verify['reason']);
    }
}
