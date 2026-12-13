<?php

namespace Tests\Feature;

use App\Services\BackupArchiveService;
use App\Services\PostgresRestoreService;
use Tests\TestCase;

class PostgresRestoreServiceTest extends TestCase
{
    public function test_builds_drop_and_recreate_schemas_sql_for_public_dapodik_and_ref(): void
    {
        $service = new PostgresRestoreService(new BackupArchiveService());

        $sql = $service->buildDropAndRecreateSchemasSql();

        $this->assertStringContainsString('DROP SCHEMA IF EXISTS "public" CASCADE;', $sql);
        $this->assertStringContainsString('DROP SCHEMA IF EXISTS "dapodik" CASCADE;', $sql);
        $this->assertStringContainsString('DROP SCHEMA IF EXISTS "ref" CASCADE;', $sql);
        $this->assertStringContainsString('CREATE SCHEMA "public";', $sql);
        $this->assertStringContainsString('CREATE SCHEMA "dapodik";', $sql);
        $this->assertStringContainsString('CREATE SCHEMA "ref";', $sql);
    }

    public function test_builds_psql_arguments_with_on_error_stop(): void
    {
        $service = new PostgresRestoreService(new BackupArchiveService());

        $args = $service->buildPsqlArguments(
            [
                'host' => '127.0.0.1',
                'port' => '58154',
                'username' => 'postgres',
                'database' => 'erapor_smk',
            ],
            'C:\\temp\\restore.sql'
        );

        $this->assertContains('-v', $args);
        $this->assertContains('ON_ERROR_STOP=1', $args);
        $this->assertContains('-f', $args);
        $this->assertContains('C:\\temp\\restore.sql', $args);
        $this->assertContains('-U', $args);
        $this->assertContains('postgres', $args);
        $this->assertContains('-d', $args);
        $this->assertContains('erapor_smk', $args);
    }

    public function test_restore_from_zip_rejects_invalid_archive_before_touching_database(): void
    {
        $service = new PostgresRestoreService(new BackupArchiveService());

        $result = $service->restoreFromZip('C:\\nonexistent\\invalid-backup.zip', null, false);

        $this->assertFalse($result['success']);
        $this->assertFalse($result['rolled_back']);
        $this->assertStringContainsString('tidak ditemukan', strtolower($result['message']));
    }
}
