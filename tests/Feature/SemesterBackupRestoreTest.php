<?php

namespace Tests\Feature;

use App\Services\BackupArchiveService;
use App\Services\SemesterBackupService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SemesterBackupRestoreTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);
        config(['database.connections.sqlite.foreign_key_constraints' => true]);
        DB::purge('sqlite');

        $this->tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'erapor_sem_backup_' . uniqid();
        mkdir($this->tempDir, 0777, true);

        $this->createMinimalSchema();
        $this->seedTwoSemesters();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->tempDir . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->tempDir);
        parent::tearDown();
    }

    public function test_exports_selected_semester_into_valid_semester_bundle_zip(): void
    {
        $service = app(SemesterBackupService::class);
        $result = $service->exportSemestersToZip(['20252'], $this->tempDir);

        $this->assertFileExists($result['zip']);
        $this->assertSame(['20252'], $result['semesters']);
        $this->assertGreaterThan(0, $result['rows']);

        $archiveInfo = app(BackupArchiveService::class)->inspectZip($result['zip']);
        $this->assertTrue($archiveInfo['valid']);
        $this->assertSame('semester_bundle', $archiveInfo['type']);
        $this->assertSame(['20252'], $archiveInfo['manifest']['semesters']);
        $this->assertSame(1, $archiveInfo['manifest']['summary'][0]['rombel_count']);
        $this->assertSame(1, $archiveInfo['manifest']['summary'][0]['nilai_count']);
    }

    private function createMinimalSchema(): void
    {
        Schema::create('sekolah', function (Blueprint $t) {
            $t->string('sekolah_id')->primary();
            $t->string('nama');
        });
        Schema::create('guru', function (Blueprint $t) {
            $t->string('guru_id')->primary();
            $t->string('sekolah_id');
            $t->string('nama');
        });
        Schema::create('peserta_didik', function (Blueprint $t) {
            $t->string('peserta_didik_id')->primary();
            $t->string('sekolah_id');
            $t->string('nama');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->string('user_id')->primary();
            $t->string('email')->unique();
            $t->string('password');
        });
        Schema::create('rombongan_belajar', function (Blueprint $t) {
            $t->string('rombongan_belajar_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('guru_id')->nullable();
            $t->string('nama');
        });
        Schema::create('pembelajaran', function (Blueprint $t) {
            $t->string('pembelajaran_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('rombongan_belajar_id');
            $t->string('guru_id')->nullable();
            $t->string('nama_mata_pelajaran');
        });
        Schema::create('anggota_rombel', function (Blueprint $t) {
            $t->string('anggota_rombel_id')->primary();
            $t->string('sekolah_id');
            $t->string('semester_id');
            $t->string('rombongan_belajar_id');
            $t->string('peserta_didik_id');
        });
        Schema::create('nilai_akhir', function (Blueprint $t) {
            $t->string('nilai_akhir_id')->primary();
            $t->string('sekolah_id');
            $t->string('anggota_rombel_id');
            $t->string('pembelajaran_id');
            $t->integer('nilai');
        });
        Schema::create('kasek', function (Blueprint $t) {
            $t->string('kasek_id')->primary();
            $t->string('sekolah_id');
            $t->string('guru_id');
            $t->string('semester_id');
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->increments('id');
            $t->string('key');
            $t->text('value')->nullable();
            $t->string('sekolah_id')->nullable();
            $t->string('semester_id')->nullable();
        });
    }

    private function seedTwoSemesters(): void
    {
        DB::table('sekolah')->insert(['sekolah_id' => 'sch-1', 'nama' => 'SMK Negeri 1']);
        DB::table('guru')->insert(['guru_id' => 'g-1', 'sekolah_id' => 'sch-1', 'nama' => 'Guru Satu']);
        DB::table('peserta_didik')->insert([
            ['peserta_didik_id' => 'pd-20252', 'sekolah_id' => 'sch-1', 'nama' => 'Siswa 20252'],
            ['peserta_didik_id' => 'pd-20261', 'sekolah_id' => 'sch-1', 'nama' => 'Siswa 20261'],
        ]);
        DB::table('users')->insert([
            'user_id' => 'u-1',
            'email' => 'admin@smk.sch.id',
            'password' => 'active-hash',
        ]);

        foreach (['20252' => ['pd-20252', 87], '20261' => ['pd-20261', 93]] as $sem => [$pdId, $nilai]) {
            DB::table('rombongan_belajar')->insert([
                'rombongan_belajar_id' => 'rb-' . $sem,
                'sekolah_id' => 'sch-1',
                'semester_id' => $sem,
                'guru_id' => 'g-1',
                'nama' => 'Rombel ' . $sem,
            ]);
            DB::table('pembelajaran')->insert([
                'pembelajaran_id' => 'pb-' . $sem,
                'sekolah_id' => 'sch-1',
                'semester_id' => $sem,
                'rombongan_belajar_id' => 'rb-' . $sem,
                'guru_id' => 'g-1',
                'nama_mata_pelajaran' => 'Mapel ' . $sem,
            ]);
            DB::table('anggota_rombel')->insert([
                'anggota_rombel_id' => 'ar-' . $sem,
                'sekolah_id' => 'sch-1',
                'semester_id' => $sem,
                'rombongan_belajar_id' => 'rb-' . $sem,
                'peserta_didik_id' => $pdId,
            ]);
            DB::table('nilai_akhir')->insert([
                'nilai_akhir_id' => 'na-' . $sem,
                'sekolah_id' => 'sch-1',
                'anggota_rombel_id' => 'ar-' . $sem,
                'pembelajaran_id' => 'pb-' . $sem,
                'nilai' => $nilai,
            ]);
        }

        DB::table('kasek')->insert([
            'kasek_id' => 'ks-20252',
            'sekolah_id' => 'sch-1',
            'guru_id' => 'g-1',
            'semester_id' => '20252',
        ]);
        DB::table('settings')->insert([
            ['key' => 'google_client_id', 'value' => 'live-client-id', 'sekolah_id' => null, 'semester_id' => null],
            ['key' => 'tanggal_rapor', 'value' => '2026-06-20', 'sekolah_id' => 'sch-1', 'semester_id' => '20252'],
        ]);
    }
}
