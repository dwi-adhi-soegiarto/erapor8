<?php

namespace Tests\Feature;

use App\Http\Controllers\CetakController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\SystemHealthController;
use App\Models\User;
use App\Services\SystemHealthService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class BatchABSecurityRegressionTest extends TestCase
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

        Schema::create('sekolah', function (Blueprint $table) {
            $table->string('sekolah_id')->primary();
            $table->string('nama');
            $table->string('npsn')->nullable();
            $table->string('logo_sekolah')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->string('user_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->string('peserta_didik_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('email_belajar')->nullable();
            $table->string('google_id')->nullable();
            $table->string('nuptk')->nullable();
            $table->string('nisn')->nullable();
            $table->string('password');
            $table->string('default_password')->nullable();
            $table->boolean('is_default_password')->default(false);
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

        Schema::create('status_penilaian', function (Blueprint $table) {
            $table->string('status_penilaian_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->integer('status')->default(1);
            $table->timestamps();
        });

        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->integer('jenis_rombel')->default(1);
            $table->integer('tingkat')->default(12);
            $table->string('nama');
            $table->string('guru_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->string('anggota_rombel_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('peserta_didik_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('mata_pelajaran_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->string('guru_pengajar_id')->nullable();
            $table->string('induk_pembelajaran_id')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->integer('kkm')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama');
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->boolean('is_dapodik')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ptk_keluar', function (Blueprint $table) {
            $table->string('ptk_keluar_id')->primary();
            $table->string('guru_id');
            $table->string('semester_id');
            $table->timestamps();
        });

        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('sekolah_id');
            $table->string('nama');
            $table->string('nisn')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nilai_akhir', function (Blueprint $table) {
            $table->string('nilai_akhir_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('pembelajaran_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.capaian_pembelajaran', function (Blueprint $table) {
            $table->string('cp_id')->primary();
            $table->string('mata_pelajaran_id')->nullable();
            $table->timestamps();
        });

        Schema::create('catatan_budaya_kerja', function (Blueprint $table) {
            $table->string('catatan_budaya_kerja_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('anggota_rombel_id')->nullable();
            $table->string('rencana_budaya_kerja_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tujuan_pembelajaran', function (Blueprint $table) {
            $table->string('tp_id')->primary();
            $table->string('cp_id')->nullable();
            $table->string('kd_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('kompetensi_dasar', function (Blueprint $table) {
            $table->string('kompetensi_dasar_id')->primary();
            $table->string('mata_pelajaran_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.kompetensi_dasar', function (Blueprint $table) {
            $table->string('kompetensi_dasar_id')->primary();
            $table->string('mata_pelajaran_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('kasek', function (Blueprint $table) {
            $table->string('kasek_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->timestamps();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => '20251',
            'nama' => '2025/2026 Ganjil',
            'tahun_ajaran_id' => 2025,
            'semester' => 1,
            'periode_aktif' => 1,
        ]);

        DB::table('sekolah')->insert([
            ['sekolah_id' => 'sek-1', 'nama' => 'SMK Negeri 1', 'npsn' => '11111111'],
            ['sekolah_id' => 'sek-2', 'nama' => 'SMK Negeri 2', 'npsn' => '22222222'],
        ]);

        DB::table('teams')->insert([
            'id' => 1,
            'name' => '2025/2026 Ganjil',
            'display_name' => '2025/2026 Ganjil',
        ]);

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'display_name' => 'Administrator'],
            ['id' => 2, 'name' => 'guru', 'display_name' => 'Guru'],
            ['id' => 3, 'name' => 'waka', 'display_name' => 'Waka'],
            ['id' => 4, 'name' => 'wali', 'display_name' => 'Wali Kelas'],
            ['id' => 5, 'name' => 'siswa', 'display_name' => 'Siswa'],
            ['id' => 6, 'name' => 'tu', 'display_name' => 'TU'],
            ['id' => 7, 'name' => 'pembimbing', 'display_name' => 'Pembimbing'],
        ]);

        DB::table('users')->insert([
            [
                'user_id' => 'u-admin-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'name' => 'Admin 1',
                'email' => 'admin1@test.local',
                'password' => bcrypt('secret'),
                'default_password' => 'secret',
            ],
            [
                'user_id' => 'u-guru-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => 'g-1',
                'name' => 'Guru 1',
                'email' => 'guru1@test.local',
                'password' => bcrypt('secret'),
                'default_password' => 'initpass1',
            ],
            [
                'user_id' => 'u-guru-2',
                'sekolah_id' => 'sek-2',
                'guru_id' => 'g-2',
                'name' => 'Guru 2',
                'email' => 'guru2@test.local',
                'password' => bcrypt('secret'),
                'default_password' => 'initpass2',
            ],
            [
                'user_id' => 'u-siswa-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'name' => 'Siswa 1',
                'email' => 'siswa1@test.local',
                'password' => bcrypt('secret'),
                'default_password' => 'initpass3',
            ],
        ]);

        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'u-admin-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 2, 'user_id' => 'u-guru-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 2, 'user_id' => 'u-guru-2', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 5, 'user_id' => 'u-siswa-1', 'user_type' => User::class, 'team_id' => 1],
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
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

    public function test_setting_update_akses_rejects_non_admin_and_disallowed_role(): void
    {
        $guru = User::find('u-guru-1');
        $this->bindRequest('POST', '/api/setting/update-akses', [
            'user_id' => 'u-guru-1',
            'akses' => ['admin'],
            'periode_aktif' => '2025/2026 Ganjil',
        ], $guru);

        $res = (new SettingController())->update_akses();
        $this->assertSame(403, $res->getStatusCode());
        $this->assertFalse($guru->fresh()->hasRole('admin', '2025/2026 Ganjil'));

        $admin = User::find('u-admin-1');
        $this->bindRequest('POST', '/api/setting/update-akses', [
            'user_id' => 'u-guru-1',
            'akses' => ['admin'],
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $resAdmin = (new SettingController())->update_akses();
        $this->assertSame(422, $resAdmin->getStatusCode());
        $this->assertFalse($guru->fresh()->hasRole('admin', '2025/2026 Ganjil'));

        $this->bindRequest('POST', '/api/setting/update-akses', [
            'user_id' => 'u-guru-2',
            'akses' => ['pembimbing'],
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $resCrossSchool = (new SettingController())->update_akses();
        $this->assertSame(404, $resCrossSchool->getStatusCode());
    }

    public function test_setting_update_user_rejects_non_admin_and_cross_school_target(): void
    {
        $siswa = User::find('u-siswa-1');
        $this->bindRequest('POST', '/api/setting/update-user', [
            'user_id' => 'u-admin-1',
            'aksi' => 'reset-password',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $siswa);

        $res = (new SettingController())->update_user();
        $this->assertSame(403, $res->getStatusCode());

        $admin = User::find('u-admin-1');
        $this->bindRequest('POST', '/api/setting/update-user', [
            'user_id' => 'u-guru-2',
            'aksi' => 'update-email-belajar',
            'email_belajar' => 'evil@belajar.id',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $resCross = (new SettingController())->update_user();
        $this->assertSame(404, $resCross->getStatusCode());
        $this->assertNull(User::find('u-guru-2')->email_belajar);
    }

    public function test_setting_detil_user_rejects_non_admin_and_cross_school_target(): void
    {
        $guru = User::find('u-guru-1');
        $this->bindRequest('POST', '/api/setting/detil-user', [
            'user_id' => 'u-guru-2',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $guru);

        $res = (new SettingController())->detil_user();
        $this->assertSame(403, $res->getStatusCode());

        $admin = User::find('u-admin-1');
        $this->bindRequest('POST', '/api/setting/detil-user', [
            'user_id' => 'u-guru-2',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $resCross = (new SettingController())->detil_user();
        $this->assertSame(404, $resCross->getStatusCode());
    }

    public function test_setting_generate_pengguna_rejects_non_admin_and_disallowed_aksi(): void
    {
        $guru = User::find('u-guru-1');
        $this->bindRequest('POST', '/api/setting/generate-pengguna', [
            'aksi' => 'ptk',
            'semester_id' => '20251',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $guru);

        $res = (new SettingController())->generate_pengguna();
        $this->assertSame(403, $res->getStatusCode());

        $admin = User::find('u-admin-1');
        $this->bindRequest('POST', '/api/setting/generate-pengguna', [
            'aksi' => 'sync_token',
            'semester_id' => '20251',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $resDisallowed = (new SettingController())->generate_pengguna();
        $this->assertSame(422, $resDisallowed->getStatusCode());
        $this->assertSame(0, DB::table('settings')->where('key', 'synchronizer_api_token_hash')->count());
    }

    public function test_setting_update_and_reset_setting_and_users_reject_non_admin(): void
    {
        $guru = User::find('u-guru-1');
        $controller = new SettingController();

        $reqUpdate = $this->bindRequest('POST', '/api/setting/update', [
            'jabatan' => 'Plt. Kepala Sekolah',
            'semester_id' => '20251',
            'zona' => 'Asia/Jakarta',
            'sekolah_id' => 'sek-2',
        ], $guru);
        $this->assertSame(403, $controller->update($reqUpdate)->getStatusCode());

        $this->bindRequest('POST', '/api/setting/reset-setting', [
            'data' => 'logo_dinas',
        ], $guru);
        $this->assertSame(403, $controller->reset_setting()->getStatusCode());

        $this->bindRequest('GET', '/api/setting/users', [
            'sekolah_id' => 'sek-2',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $guru);
        $this->assertSame(403, $controller->users()->getStatusCode());
    }

    public function test_setting_reset_setting_scopes_to_admin_school_only(): void
    {
        DB::table('settings')->insert([
            ['key' => 'logo_dinas', 'value' => '/a.png', 'sekolah_id' => 'sek-1'],
            ['key' => 'logo_dinas', 'value' => '/b.png', 'sekolah_id' => 'sek-2'],
        ]);

        $admin = User::find('u-admin-1');
        $this->bindRequest('POST', '/api/setting/reset-setting', [
            'data' => 'logo_dinas',
        ], $admin);

        (new SettingController())->reset_setting();

        $this->assertSame(0, DB::table('settings')->where('key', 'logo_dinas')->where('sekolah_id', 'sek-1')->count());
        $this->assertSame(1, DB::table('settings')->where('key', 'logo_dinas')->where('sekolah_id', 'sek-2')->count());
    }

    public function test_dashboard_wali_and_wali_matpil_block_spoofed_guru_and_school(): void
    {
        DB::table('rombongan_belajar')->insert([
            [
                'rombongan_belajar_id' => 'rb-1',
                'sekolah_id' => 'sek-2',
                'semester_id' => '20251',
                'jenis_rombel' => 1,
                'tingkat' => 12,
                'nama' => 'XII Lain',
                'guru_id' => 'g-2',
            ],
            [
                'rombongan_belajar_id' => 'rb-matpil-2',
                'sekolah_id' => 'sek-2',
                'semester_id' => '20251',
                'jenis_rombel' => 16,
                'tingkat' => 12,
                'nama' => 'Matpil Lain',
                'guru_id' => 'g-2',
            ],
        ]);

        $guru1 = User::find('u-guru-1');
        $controller = new DashboardController();

        $this->bindRequest('POST', '/api/dashboard/wali', [
            'guru_id' => 'g-2',
            'semester_id' => '20251',
            'sekolah_id' => 'sek-2',
        ], $guru1);
        $this->assertSame(403, $controller->wali()->getStatusCode());

        $this->bindRequest('POST', '/api/dashboard/wali-matpil', [
            'guru_id' => 'g-2',
            'semester_id' => '20251',
            'sekolah_id' => 'sek-2',
        ], $guru1);
        $this->assertSame(403, $controller->wali_matpil()->getStatusCode());
    }

    public function test_dashboard_admin_uses_authenticated_school_not_request_school(): void
    {
        $admin = User::find('u-admin-1');
        $this->bindRequest('GET', '/api/dashboard', [
            'sekolah_id' => 'sek-2',
            'semester_id' => '20251',
            'periode_aktif' => '2025/2026 Ganjil',
        ], $admin);

        $res = (new DashboardController())->index();
        $this->assertSame(200, $res->getStatusCode());
        $data = $res->getData(true);
        $this->assertSame('sek-1', $data['sekolah']['sekolah_id']);
        $this->assertSame(0, DB::table('status_penilaian')->where('sekolah_id', 'sek-2')->count());
    }

    public function test_cetak_bulk_rapor_rejects_unauthorized_user(): void
    {
        $siswa = User::find('u-siswa-1');
        $req = $this->bindRequest('POST', '/api/cetak/bulk-rapor', [
            'sekolah_id' => 'sek-2',
            'semester_id' => '20251',
            'rombongan_belajar_ids' => ['rb-2'],
        ], $siswa);

        $res = (new CetakController())->bulk_rapor($req);
        $this->assertSame(403, $res->getStatusCode());

        $reqQueue = $this->bindRequest('POST', '/api/cetak/bulk-rapor/queue', [
            'sekolah_id' => 'sek-2',
            'semester_id' => '20251',
            'rombongan_belajar_ids' => ['rb-2'],
        ], $siswa);

        $resQueue = (new CetakController())->bulk_rapor_queue($reqQueue);
        $this->assertSame(403, $resQueue->getStatusCode());
    }

    public function test_system_health_ignores_cross_school_query_param(): void
    {
        $admin = User::find('u-admin-1');
        $service = Mockery::mock(SystemHealthService::class);
        $service->shouldReceive('diagnostics')
            ->once()
            ->with('sek-1', '20251')
            ->andReturn(['sekolah_id' => 'sek-1']);

        $req = $this->bindRequest('GET', '/api/system-health?sekolah_id=sek-2&semester_id=20251', [], $admin);
        $res = (new SystemHealthController($service))->index($req);

        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('sek-1', $res->getData(true)['sekolah_id']);
    }
}
