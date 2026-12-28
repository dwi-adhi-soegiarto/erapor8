<?php

namespace Tests\Feature;

use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\PklController;
use App\Http\Controllers\SettingController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinalSecurityHardeningTest extends TestCase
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

        Schema::create('settings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key');
            $table->text('value')->nullable();
            $table->string('sekolah_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->timestamps();
        });

        Schema::create('nilai_budaya_kerja', function (Blueprint $table) {
            $table->string('nilai_budaya_kerja_id')->primary();
            $table->string('sekolah_id');
            $table->string('anggota_rombel_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->text('deskripsi')->nullable();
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

        DB::table('settings')->insert([
            ['key' => 'token_dapodik', 'value' => 'SECRET_TOKEN_SEK2', 'sekolah_id' => 'sek-2'],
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

    public function test_setting_index_rejects_non_admin_for_dapodik_token(): void
    {
        $guru = User::find('u-guru-1');
        $this->bindRequest('GET', '/api/setting', [
            'sekolah_id' => 'sek-2',
            'semester_id' => '20251',
        ], $guru);

        $res = (new SettingController())->index();
        $this->assertSame(403, $res->getStatusCode());
    }

    public function test_setting_foto_cover_forces_authenticated_school(): void
    {
        $admin = User::find('u-admin-1');
        $req = $this->bindRequest('POST', '/api/setting/foto-cover', [
            'semester_id' => '20251',
            'sekolah_id' => 'sek-2',
            'foto_rapor' => true,
        ], $admin);

        $res = (new SettingController())->foto_cover($req);
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame(0, DB::table('settings')->where('key', 'foto_rapor')->where('sekolah_id', 'sek-2')->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'foto_rapor')->where('sekolah_id', 'sek-1')->count());
    }

    public function test_pkl_get_data_rejects_non_allowlisted_action(): void
    {
        $guru = User::find('u-guru-1');
        $this->bindRequest('POST', '/api/praktik-kerja-lapangan/get-data', [
            'data' => 'invalid_method_name',
        ], $guru);

        $res = (new PklController())->get_data();
        $this->assertSame(422, $res->getStatusCode());
    }

    public function test_penilaian_nilai_sikap_rejects_siswa(): void
    {
        $siswa = User::find('u-siswa-1');
        $this->bindRequest('GET', '/api/penilaian/nilai-sikap', [
            'sekolah_id' => 'sek-2',
            'semester_id' => '20251',
        ], $siswa);

        $res = (new PenilaianController())->nilai_sikap();
        $this->assertSame(403, $res->getStatusCode());
    }
}
