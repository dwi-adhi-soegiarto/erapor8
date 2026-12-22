<?php

namespace Tests\Feature;

use App\Services\SystemHealthService;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/system-health')->assertStatus(401);
        $this->getJson('/api/system-health/logs')->assertStatus(401);
    }

    public function test_diagnostics_returns_expected_sections(): void
    {
        $service = new SystemHealthService();
        $diag = $service->diagnostics();

        $this->assertArrayHasKey('runtime', $diag);
        $this->assertArrayHasKey('extensions', $diag);
        $this->assertArrayHasKey('database', $diag);
        $this->assertArrayHasKey('dapodik', $diag);
        $this->assertArrayHasKey('disk', $diag);
        $this->assertArrayHasKey('backup', $diag);
        $this->assertArrayHasKey('log', $diag);
        $this->assertSame(PHP_VERSION, $diag['runtime']['php_version']);
    }

    public function test_tail_logs_parses_and_filters_by_level_and_query(): void
    {
        $tmpLog = tempnam(sys_get_temp_dir(), 'laravel_log_');
        $content = implode("\n", [
            '[2026-12-22 10:00:00] local.INFO: User login sukses',
            '[2026-12-22 10:01:00] local.WARNING: Disk hampir penuh',
            '[2026-12-22 10:02:00] local.ERROR: Gagal kirim nilai ke Dapodik',
            'Stack trace baris tambahan',
            '',
        ]);
        file_put_contents($tmpLog, $content);

        try {
            $service = new SystemHealthService();

            $all = $service->tailLogs(100, 'ALL', null, $tmpLog);
            $this->assertTrue($all['exists']);
            $this->assertSame(3, $all['total_returned']);
            // Terbaru di urutan pertama
            $this->assertSame('ERROR', $all['entries'][0]['level']);
            $this->assertStringContainsString('Stack trace baris tambahan', $all['entries'][0]['message']);

            $onlyErr = $service->tailLogs(100, 'ERROR', null, $tmpLog);
            $this->assertSame(1, $onlyErr['total_returned']);

            $search = $service->tailLogs(100, 'ALL', 'dapodik', $tmpLog);
            $this->assertSame(1, $search['total_returned']);
            $this->assertStringContainsString('Dapodik', $search['entries'][0]['message']);
        } finally {
            @unlink($tmpLog);
        }
    }
}
