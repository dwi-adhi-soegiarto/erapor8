<?php

namespace Tests\Feature;

use App\Models\Pembelajaran;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultiPengajarPklTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('mata_pelajaran_id');
            $table->string('guru_id');
            $table->string('guru_pengajar_id')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_pengajar_pkl_table_exists_via_migration(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('pengajar_pkl'));
        $this->assertTrue(Schema::hasColumns('pengajar_pkl', ['pembelajaran_id', 'guru_id']));
    }

    public function test_scope_pkl_untuk_guru_includes_dapodik_pengajar_and_pengajar_tambahan(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::table('guru')->insert([
            ['guru_id' => 'g-dapodik', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Dapodik'],
            ['guru_id' => 'g-pengajar', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Pengajar'],
            ['guru_id' => 'g-extra', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Tambahan'],
            ['guru_id' => 'g-other', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Lain'],
        ]);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-12',
            'mata_pelajaran_id' => '800001000',
            'guru_id' => 'g-dapodik',
            'guru_pengajar_id' => 'g-pengajar',
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);

        DB::table('pengajar_pkl')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'guru_id' => 'g-extra',
        ]);

        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-dapodik', 'sek-1', '20261')->count());
        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-pengajar', 'sek-1', '20261')->count());
        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-extra', 'sek-1', '20261')->count());
        $this->assertSame(0, Pembelajaran::pklUntukGuru('g-other', 'sek-1', '20261')->count());
    }

    public function test_pkl_controller_helpers_include_pengajar_tambahan(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::table('guru')->insert([
            ['guru_id' => 'g-dapodik', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Dapodik'],
            ['guru_id' => 'g-extra', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Tambahan'],
        ]);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-12',
            'mata_pelajaran_id' => '800001000',
            'guru_id' => 'g-dapodik',
            'guru_pengajar_id' => null,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);

        DB::table('pengajar_pkl')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'guru_id' => 'g-extra',
        ]);

        $controller = app(\App\Http\Controllers\PklController::class);

        $resolveIds = new \ReflectionMethod($controller, 'resolvePklGuruIds');
        $resolveIds->setAccessible(true);
        $ids = $resolveIds->invoke($controller, 'g-extra', '20261', 'r-12');
        $this->assertContains('g-dapodik', $ids);
        $this->assertContains('g-extra', $ids);

        $resolveEff = new \ReflectionMethod($controller, 'resolveEffectivePklGuruId');
        $resolveEff->setAccessible(true);
        $this->assertSame('g-dapodik', $resolveEff->invoke($controller, 'g-extra', '20261', 'r-12', 'sek-1'));

        $resolveScope = new \ReflectionMethod($controller, 'resolveEffectivePklScope');
        $resolveScope->setAccessible(true);
        $scope = $resolveScope->invoke($controller, 'g-extra', '20261', 'r-12');
        $this->assertTrue($scope['has_pembelajaran']);
        $this->assertNotEmpty($scope['groups']);
        $this->assertSame('g-dapodik', $scope['groups'][0]['guru_id']);
    }

    public function test_rombel_simpan_and_hapus_pembelajaran_require_authorized_role(): void
    {
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('nama');
            $table->integer('jenis_rombel')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::connection()->statement("ATTACH DATABASE ':memory:' AS ref");
        DB::connection()->statement('CREATE TABLE ref.semester (
            semester_id TEXT PRIMARY KEY,
            nama TEXT
        )');
        DB::table('ref.semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil']);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'nama' => 'X TKJ 1',
            'jenis_rombel' => 1,
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '400001000',
            'guru_id' => 'g-1',
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);

        DB::table('guru')->insert([
            'guru_id' => '00000000-0000-4000-8000-000000000001',
            'sekolah_id' => 'sek-1',
            'nama' => 'Guru Matematika',
        ]);

        $user = new class extends \App\Models\User {
            public $sekolah_id = 'sek-1';
            public function hasRole(\BackedEnum|array|string $name, mixed $team = null, bool $requireAll = false): bool
            {
                return false;
            }
        };

        $req = \Illuminate\Http\Request::create('/api/referensi/rombongan-belajar/hapus-pembelajaran', 'POST', [
            'pembelajaran_id' => 'pb-1',
            'semester_id' => '20261',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        $controller = app(\App\Http\Controllers\RombelController::class);
        $resp = $controller->hapus_pembelajaran();
        $this->assertNotNull($resp);
        $this->assertSame(403, $resp->getStatusCode());
    }

    public function test_list_matev_pending_does_not_flag_kelas_10_p5_theme_as_pkl(): void
    {
        DB::connection()->statement("ATTACH DATABASE ':memory:' AS dapodik");
        DB::connection()->statement("ATTACH DATABASE ':memory:' AS ref");

        Schema::create('sekolah', function (Blueprint $table) {
            $table->string('sekolah_id')->primary();
            $table->string('npsn')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('nama');
            $table->integer('tingkat');
            $table->integer('jenis_rombel')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });
        DB::connection()->statement('CREATE TABLE dapodik.matev_rapor (
            id_evaluasi TEXT PRIMARY KEY,
            rombongan_belajar_id TEXT,
            status INTEGER DEFAULT 0,
            soft_delete INTEGER DEFAULT 0
        )');
        DB::connection()->statement('CREATE TABLE ref.mata_pelajaran (
            mata_pelajaran_id TEXT PRIMARY KEY,
            nama TEXT
        )');
        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key');
            $table->string('sekolah_id')->nullable();
            $table->text('value')->nullable();
            $table->timestamps();
        });
        Schema::table('pembelajaran', function (Blueprint $table) {
            $table->string('induk_pembelajaran_id')->nullable();
        });

        DB::table('sekolah')->insert(['sekolah_id' => 'sek-1', 'npsn' => '12345678', 'nama' => 'SMK Test']);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-10',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20241',
            'nama' => 'X AKL 1',
            'tingkat' => 10,
            'jenis_rombel' => 1,
        ]);
        DB::table('pembelajaran')->insert([
            [
                'pembelajaran_id' => 'pb-p5-parent',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20241',
                'rombongan_belajar_id' => 'r-10',
                'mata_pelajaran_id' => '999999',
                'guru_id' => 'g-1',
                'nama_mata_pelajaran' => 'Projek Penguatan Profil Pelajar Pancasila',
                'kelompok_id' => 1,
                'no_urut' => 1,
                'induk_pembelajaran_id' => null,
            ],
            [
                'pembelajaran_id' => 'pb-p5-child',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20241',
                'rombongan_belajar_id' => 'r-10',
                'mata_pelajaran_id' => '999998',
                'guru_id' => 'g-1',
                'nama_mata_pelajaran' => 'Gaya Hidup Berkelanjutan',
                'kelompok_id' => 1,
                'no_urut' => 2,
                'induk_pembelajaran_id' => 'pb-p5-parent',
            ],
        ]);

        $req = \Illuminate\Http\Request::create('/api/sinkronisasi/synchronizer', 'POST', []);
        $req->headers->set('X-Api-Key', 'sek-1');
        $this->app->instance('request', $req);

        $controller = app(\App\Http\Controllers\SinkronisasiController::class);
        $method = new \ReflectionMethod($controller, 'listMatevPendingFromSynchronizer');
        $method->setAccessible(true);

        $payload = (object) ['sekolah_id' => 'sek-1', 'npsn' => '12345678', 'semester_id' => '20241'];
        $resp = $method->invoke($controller, [$payload]);
        $json = $resp->getData(true);

        $this->assertTrue($json['success']);
        $this->assertCount(1, $json['rombels']);
        $this->assertFalse($json['rombels'][0]['is_pkl_rombel']);
        $this->assertNull($json['rombels'][0]['pkl_skip_reason']);
    }

    public function test_rombel_hapus_pembelajaran_authorizes_via_row_semester_when_request_omits_semester_id(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::connection()->statement("ATTACH DATABASE ':memory:' AS ref");
        DB::connection()->statement('CREATE TABLE ref.semester (semester_id TEXT PRIMARY KEY, nama TEXT)');
        DB::table('ref.semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil']);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '400001000',
            'guru_id' => 'g-1',
            'guru_pengajar_id' => 'g-2',
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);

        // Mimics Laratrust teams.strict_check = true: returns true ONLY when team === '2026/2027 Ganjil'.
        DB::table('guru')->insert([
            'guru_id' => '00000000-0000-4000-8000-000000000001',
            'sekolah_id' => 'sek-1',
            'nama' => 'Guru Matematika',
        ]);

        $user = new class extends \App\Models\User {
            public $sekolah_id = 'sek-1';
            public function hasRole(\BackedEnum|array|string $name, mixed $team = null, bool $requireAll = false): bool
            {
                return $team === '2026/2027 Ganjil';
            }
        };

        $req = \Illuminate\Http\Request::create('/api/referensi/rombongan-belajar/hapus-pembelajaran', 'POST', [
            'pembelajaran_id' => 'pb-1',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $controller = app(\App\Http\Controllers\RombelController::class);
        $resp = $controller->hapus_pembelajaran();
        $this->assertNull($resp);
        $this->assertNull(DB::table('pembelajaran')->where('pembelajaran_id', 'pb-1')->value('guru_pengajar_id'));
    }

    public function test_rombel_simpan_pembelajaran_authorizes_via_row_semester_and_preserves_omitted_fields(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::connection()->statement("ATTACH DATABASE ':memory:' AS ref");
        DB::connection()->statement('CREATE TABLE ref.semester (semester_id TEXT PRIMARY KEY, nama TEXT)');
        DB::table('ref.semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil']);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '400001000',
            'guru_id' => 'g-1',
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => 7,
            'no_urut' => 3,
        ]);

        DB::table('guru')->insert([
            'guru_id' => '00000000-0000-4000-8000-000000000001',
            'sekolah_id' => 'sek-1',
            'nama' => 'Guru Matematika',
        ]);

        $user = new class extends \App\Models\User {
            public $sekolah_id = 'sek-1';
            public function hasRole(\BackedEnum|array|string $name, mixed $team = null, bool $requireAll = false): bool
            {
                return $team === '2026/2027 Ganjil';
            }
        };

        $req = \Illuminate\Http\Request::create('/api/referensi/rombongan-belajar/simpan-pembelajaran', 'POST', [
            'pembelajaran_id' => ['pb-1' => 'pb-1'],
            'nama' => ['pb-1' => 'Matematika Wajib'],
            'guru_pengajar_id' => ['pb-1' => '00000000-0000-4000-8000-000000000001'],
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $controller = app(\App\Http\Controllers\RombelController::class);
        $resp = $controller->simpan_pembelajaran();
        $this->assertSame(200, $resp->getStatusCode());

        $row = DB::table('pembelajaran')->where('pembelajaran_id', 'pb-1')->first();
        $this->assertSame('Matematika Wajib', $row->nama_mata_pelajaran);
        $this->assertSame(7, (int) $row->kelompok_id);
        $this->assertSame(3, (int) $row->no_urut);
    }

    public function test_dashboard_should_filter_pkl_by_judul_includes_pengajar_tambahan(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::table('guru')->insert([
            ['guru_id' => 'g-dapodik-1', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Dapodik 1'],
            ['guru_id' => 'g-dapodik-2', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Dapodik 2'],
            ['guru_id' => 'g-extra', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Tambahan'],
        ]);

        DB::table('pembelajaran')->insert([
            [
                'pembelajaran_id' => 'pb-pkl-a',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20261',
                'rombongan_belajar_id' => 'r-12',
                'mata_pelajaran_id' => '800001000',
                'guru_id' => 'g-dapodik-1',
                'guru_pengajar_id' => null,
                'nama_mata_pelajaran' => 'PKL Gelombang 1',
                'kelompok_id' => 1,
                'no_urut' => 1,
            ],
            [
                'pembelajaran_id' => 'pb-pkl-b',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20261',
                'rombongan_belajar_id' => 'r-12',
                'mata_pelajaran_id' => '800001000',
                'guru_id' => 'g-dapodik-2',
                'guru_pengajar_id' => null,
                'nama_mata_pelajaran' => 'PKL Gelombang 2',
                'kelompok_id' => 1,
                'no_urut' => 2,
            ],
        ]);

        DB::table('pengajar_pkl')->insert([
            ['pembelajaran_id' => 'pb-pkl-a', 'guru_id' => 'g-extra'],
            ['pembelajaran_id' => 'pb-pkl-b', 'guru_id' => 'g-extra'],
        ]);

        $pbA = Pembelajaran::findOrFail('pb-pkl-a');
        $controller = app(\App\Http\Controllers\DashboardController::class);
        $method = new \ReflectionMethod($controller, 'shouldFilterPklByAktPdJudul');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($controller, $pbA));
    }
}
