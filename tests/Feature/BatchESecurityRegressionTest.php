<?php

namespace Tests\Feature;

use App\Http\Controllers\FcgidTimeoutController;
use App\Http\Controllers\ProjekController;
use App\Http\Controllers\PtkController;
use App\Http\Controllers\ReferensiController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BatchESecurityRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        DB::statement("ATTACH DATABASE ':memory:' AS ref");

        Schema::create('ref.semester', function (Blueprint $table) {
            $table->string('semester_id')->primary();
            $table->string('nama');
            $table->integer('tahun_ajaran_id')->nullable();
            $table->integer('semester')->nullable();
            $table->integer('periode_aktif')->default(1);
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('display_name')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('display_name')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->string('user_id');
            $table->string('user_type');
            $table->unsignedInteger('team_id')->nullable();
        });

        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('sekolah_id');
            $table->string('nama');
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rencana_budaya_kerja', function (Blueprint $table) {
            $table->string('rencana_budaya_kerja_id')->primary();
            $table->string('sekolah_id');
            $table->string('nama_penilaian')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => '20251',
            'nama' => '2025/2026 Ganjil',
            'tahun_ajaran_id' => 2025,
            'semester' => 1,
            'periode_aktif' => 1,
        ]);

        DB::table('teams')->insert([
            'id' => 1,
            'name' => '2025/2026 Ganjil',
            'display_name' => '2025/2026 Ganjil',
        ]);

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'display_name' => 'Administrator'],
            ['id' => 2, 'name' => 'guru', 'display_name' => 'Guru'],
            ['id' => 5, 'name' => 'siswa', 'display_name' => 'Siswa'],
        ]);

        DB::table('users')->insert([
            [
                'user_id' => 'u-admin-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'name' => 'Admin 1',
                'email' => 'admin1@test.local',
                'password' => bcrypt('secret'),
            ],
            [
                'user_id' => 'u-guru-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => 'g-1',
                'name' => 'Guru 1',
                'email' => 'guru1@test.local',
                'password' => bcrypt('secret'),
            ],
            [
                'user_id' => 'u-siswa-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'name' => 'Siswa 1',
                'email' => 'siswa1@test.local',
                'password' => bcrypt('secret'),
            ],
        ]);

        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'u-admin-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 2, 'user_id' => 'u-guru-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 5, 'user_id' => 'u-siswa-1', 'user_type' => User::class, 'team_id' => 1],
        ]);

        DB::table('guru')->insert([
            ['guru_id' => 'g-2', 'sekolah_id' => 'sek-2', 'nama' => 'Guru Sek 2'],
        ]);

        DB::table('rencana_budaya_kerja')->insert([
            ['rencana_budaya_kerja_id' => 'rbk-2', 'sekolah_id' => 'sek-2', 'nama_penilaian' => 'P5 Lain'],
        ]);
    }

    private function bindRequest(string $method, string $uri, array $data, ?User $user): Request
    {
        $request = Request::create($uri, $method, $data);
        $request->setUserResolver(fn () => $user);
        $this->app->instance('request', $request);
        if ($user) {
            $this->actingAs($user);
        }

        return $request;
    }

    public function test_fcgid_timeout_rejects_non_admin(): void
    {
        $guru = User::find('u-guru-1');
        $controller = new FcgidTimeoutController();

        $this->bindRequest('GET', '/api/sinkronisasi/fcgid-timeout', [], $guru);
        $this->assertSame(403, $controller->status()->getStatusCode());

        $req = $this->bindRequest('POST', '/api/sinkronisasi/fcgid-timeout', ['restore' => false], $guru);
        $this->assertSame(403, $controller->update($req)->getStatusCode());
    }

    public function test_ptk_rejects_unauthorized_and_cross_school_hapus(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new PtkController();

        $this->bindRequest('POST', '/api/referensi/ptk/hapus', ['guru_id' => 'g-2', 'data' => 'PTK'], $siswa);
        $this->assertSame(403, $controller->hapus()->getStatusCode());

        $this->bindRequest('POST', '/api/referensi/ptk/hapus', ['guru_id' => 'g-2', 'data' => 'PTK'], $admin);
        $this->assertSame(404, $controller->hapus()->getStatusCode());
        $this->assertNull(DB::table('guru')->where('guru_id', 'g-2')->value('deleted_at'));
    }

    public function test_projek_rejects_siswa_and_cross_school_hapus(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new ProjekController();

        $this->bindRequest('POST', '/api/projek/hapus', [
            'data' => 'rencana',
            'rencana_budaya_kerja_id' => 'rbk-2',
        ], $siswa);
        $this->assertSame(403, $controller->hapus()->getStatusCode());

        $this->bindRequest('POST', '/api/projek/hapus', [
            'data' => 'rencana',
            'rencana_budaya_kerja_id' => 'rbk-2',
        ], $admin);
        $this->assertSame(404, $controller->hapus()->getStatusCode());
        $this->assertNull(DB::table('rencana_budaya_kerja')->where('rencana_budaya_kerja_id', 'rbk-2')->value('deleted_at'));
    }

    public function test_referensi_writes_reject_siswa(): void
    {
        $siswa = User::find('u-siswa-1');
        $controller = new ReferensiController();

        $this->bindRequest('POST', '/api/referensi/tujuan-pembelajaran/delete', ['tp_id' => 'tp-1'], $siswa);
        $this->assertSame(403, $controller->hapus_tp()->getStatusCode());

        $this->bindRequest('POST', '/api/referensi/capaian-pembelajaran/save', [], $siswa);
        $this->assertSame(403, $controller->save_cp()->getStatusCode());

        $this->bindRequest('POST', '/api/referensi/ukk/save', [], $siswa);
        $this->assertSame(403, $controller->save_ukk()->getStatusCode());
    }
}
