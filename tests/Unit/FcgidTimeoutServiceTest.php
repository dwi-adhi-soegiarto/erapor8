<?php

namespace Tests\Unit;

use App\Services\FcgidTimeoutService;
use PHPUnit\Framework\TestCase;

class FcgidTimeoutServiceTest extends TestCase
{
    private string $tempDir;
    private string $tempConfig;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fcgid_test_' . uniqid();
        mkdir($this->tempDir, 0777, true);
        $this->tempConfig = $this->tempDir . DIRECTORY_SEPARATOR . 'httpd-fcgid.conf';

        file_put_contents($this->tempConfig, <<<'CONF'
<IfModule fcgid_module>
	FcgidIOTimeout 40
	FcgidConnectTimeout 10
	FcgidMaxProcesses 8
</IfModule>
CONF
        );
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_detects_default_non_optimal_status(): void
    {
        $service = new FcgidTimeoutService($this->tempConfig);
        $status = $service->getStatus();

        $this->assertTrue($status['config_exists']);
        $this->assertSame(40, $status['io_timeout']);
        $this->assertSame(10, $status['connect_timeout']);
        $this->assertFalse($status['is_optimal']);
    }

    public function test_apply_optimizes_timeouts_and_preserves_max_processes(): void
    {
        $service = new FcgidTimeoutService($this->tempConfig);
        $result = $service->apply(false);

        $this->assertTrue($result['ok']);
        $this->assertTrue($result['restart_required']);
        $this->assertNotNull($result['backup_path']);
        $this->assertFileExists($result['backup_path']);

        $content = file_get_contents($this->tempConfig);
        $this->assertStringContainsString('FcgidIOTimeout 300', $content);
        $this->assertStringContainsString('FcgidConnectTimeout 30', $content);
        $this->assertStringContainsString('FcgidMaxProcesses 8', $content);
        $this->assertTrue($service->getStatus()['is_optimal']);
    }

    public function test_apply_is_idempotent_when_already_optimal(): void
    {
        $service = new FcgidTimeoutService($this->tempConfig);
        $service->apply(false);
        $second = $service->apply(false);

        $this->assertTrue($second['ok']);
        $this->assertFalse($second['restart_required']);
        $this->assertNull($second['backup_path']);
    }

    public function test_restore_reverts_to_default_values(): void
    {
        $service = new FcgidTimeoutService($this->tempConfig);
        $service->apply(false);
        $restored = $service->apply(true);

        $this->assertTrue($restored['ok']);
        $status = $service->getStatus();
        $this->assertSame(40, $status['io_timeout']);
        $this->assertSame(10, $status['connect_timeout']);
        $this->assertFalse($status['is_optimal']);
    }
}
