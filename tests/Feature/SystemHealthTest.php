<?php

namespace Tests\Feature;

use App\Services\SystemHealthService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/system-health')->assertStatus(401);
        $this->getJson('/api/system-health/logs')->assertStatus(401);
    }

    public function test_diagnostics_returns_expected_sections_and_checks_dapodik_webservice(): void
    {
        $origConnection = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        try {
            Schema::create('sekolah', function (Blueprint $table) {
                $table->string('sekolah_id')->primary();
                $table->string('npsn')->nullable();
                $table->string('nama')->nullable();
            });
            Schema::create('semester', function (Blueprint $table) {
                $table->string('semester_id')->primary();
                $table->string('nama')->nullable();
                $table->integer('periode_aktif')->default(0);
            });
            Schema::create('settings', function (Blueprint $table) {
                $table->increments('id');
                $table->string('key');
                $table->text('value')->nullable();
                $table->string('sekolah_id')->nullable();
                $table->string('semester_id')->nullable();
            });

            DB::table('sekolah')->insert(['sekolah_id' => 'sek-1', 'npsn' => '20300101', 'nama' => 'SMK Uji']);
            DB::table('semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil', 'periode_aktif' => 1]);
            DB::table('settings')->insert([
                ['key' => 'url_dapodik', 'value' => 'localhost:5774', 'sekolah_id' => 'sek-1', 'semester_id' => null],
                ['key' => 'token_dapodik', 'value' => 'token-rahasia', 'sekolah_id' => 'sek-1', 'semester_id' => null],
            ]);

            Http::fake([
                'http://localhost:5774/WebService/getSekolah*' => Http::response(['rows' => [['nama' => 'SMK Uji']]], 200),
            ]);

            $service = new SystemHealthService();
            $diag = $service->diagnostics('sek-1', '20261');

            $this->assertArrayHasKey('runtime', $diag);
            $this->assertArrayHasKey('extensions', $diag);
            $this->assertArrayHasKey('database', $diag);
            $this->assertArrayHasKey('dapodik', $diag);
            $this->assertArrayHasKey('disk', $diag);
            $this->assertArrayHasKey('backup', $diag);
            $this->assertArrayHasKey('log', $diag);
            $this->assertSame(PHP_VERSION, $diag['runtime']['php_version']);

            $this->assertTrue($diag['dapodik']['configured']);
            $this->assertTrue($diag['dapodik']['ok']);
            $this->assertStringContainsString('localhost:5774', $diag['dapodik']['message']);
        } finally {
            config(['database.default' => $origConnection]);
        }
    }

    public function test_tail_logs_parses_env_and_filters_by_level_env_and_query(): void
    {
        $tmpLog = tempnam(sys_get_temp_dir(), 'laravel_log_');
        $content = implode("\n", [
            '[2026-12-22 10:00:00] local.INFO: User login sukses',
            '[2026-12-22 10:01:00] testing.WARNING: Warning dari PHPUnit',
            '[2026-12-22 10:02:00] local.ERROR: Gagal kirim nilai ke Dapodik',
            'Stack trace baris tambahan',
            '',
        ]);
        file_put_contents($tmpLog, $content);

        try {
            $service = new SystemHealthService();

            $all = $service->tailLogs(100, 'ALL', null, $tmpLog, 'all');
            $this->assertTrue($all['exists']);
            $this->assertSame(3, $all['total_returned']);
            $this->assertSame('local', $all['entries'][0]['env']);
            $this->assertSame('ERROR', $all['entries'][0]['level']);
            $this->assertStringContainsString('Stack trace baris tambahan', $all['entries'][0]['message']);

            $noTesting = $service->tailLogs(100, 'ALL', null, $tmpLog, 'no_testing');
            $this->assertSame(2, $noTesting['total_returned']);

            $onlyErr = $service->tailLogs(100, 'ERROR', null, $tmpLog, 'all');
            $this->assertSame(1, $onlyErr['total_returned']);

            $search = $service->tailLogs(100, 'ALL', 'dapodik', $tmpLog, 'all');
            $this->assertSame(1, $search['total_returned']);
            $this->assertStringContainsString('Dapodik', $search['entries'][0]['message']);
        } finally {
            @unlink($tmpLog);
        }
    }
}
