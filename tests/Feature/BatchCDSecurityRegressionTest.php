<?php

namespace Tests\Feature;

use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\PdController;
use App\Http\Controllers\PenilaianController;
use App\Http\Controllers\UkkController;
use App\Http\Controllers\WalasController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class BatchCDSecurityRegressionTest extends TestCase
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
            $table->string('peserta_didik_id')->nullable();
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

        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('sekolah_id');
            $table->string('nama');
            $table->string('email')->nullable();
            $table->string('status')->nullable();
            $table->integer('anak_ke')->nullable();
            $table->string('diterima_kelas')->nullable();
            $table->string('nama_wali')->nullable();
            $table->string('alamat_wali')->nullable();
            $table->string('telp_wali')->nullable();
            $table->string('kerja_wali')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.pekerjaan', function (Blueprint $table) {
            $table->integer('pekerjaan_id')->primary();
            $table->string('nama');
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
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nilai_budaya_kerja', function (Blueprint $table) {
            $table->string('nilai_budaya_kerja_id')->primary();
            $table->string('sekolah_id');
            $table->string('anggota_rombel_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rencana_ukk', function (Blueprint $table) {
            $table->string('rencana_ukk_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->timestamps();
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
            ['id' => 3, 'name' => 'waka', 'display_name' => 'Waka'],
            ['id' => 4, 'name' => 'wali', 'display_name' => 'Wali Kelas'],
            ['id' => 5, 'name' => 'siswa', 'display_name' => 'Siswa'],
            ['id' => 6, 'name' => 'tu', 'display_name' => 'TU'],
        ]);

        DB::table('users')->insert([
            [
                'user_id' => 'u-admin-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'peserta_didik_id' => null,
                'name' => 'Admin 1',
                'email' => 'admin1@test.local',
                'password' => bcrypt('secret'),
            ],
            [
                'user_id' => 'u-guru-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => 'g-1',
                'peserta_didik_id' => null,
                'name' => 'Guru 1',
                'email' => 'guru1@test.local',
                'password' => bcrypt('secret'),
            ],
            [
                'user_id' => 'u-siswa-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => null,
                'peserta_didik_id' => 'pd-1',
                'name' => 'Siswa 1',
                'email' => 'siswa1@test.local',
                'password' => bcrypt('secret'),
            ],
            [
                'user_id' => 'u-siswa-2',
                'sekolah_id' => 'sek-2',
                'guru_id' => null,
                'peserta_didik_id' => 'pd-2',
                'name' => 'Siswa 2',
                'email' => 'siswa2@test.local',
                'password' => bcrypt('secret'),
            ],
        ]);

        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'u-admin-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 2, 'user_id' => 'u-guru-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 5, 'user_id' => 'u-siswa-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 5, 'user_id' => 'u-siswa-2', 'user_type' => User::class, 'team_id' => 1],
        ]);

        DB::table('peserta_didik')->insert([
            ['peserta_didik_id' => 'pd-1', 'sekolah_id' => 'sek-1', 'nama' => 'Siswa 1', 'email' => 'siswa1@test.local'],
            ['peserta_didik_id' => 'pd-2', 'sekolah_id' => 'sek-2', 'nama' => 'Siswa 2', 'email' => 'siswa2@test.local'],
        ]);

        DB::table('nilai_budaya_kerja')->insert([
            ['nilai_budaya_kerja_id' => 'nbk-2', 'sekolah_id' => 'sek-2', 'guru_id' => 'g-2'],
        ]);

        DB::table('rencana_ukk')->insert([
            ['rencana_ukk_id' => 'ukk-2', 'sekolah_id' => 'sek-2', 'semester_id' => '20251'],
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

    public function test_pd_show_and_update_reject_unauthorized_and_cross_school(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new PdController();

        $this->bindRequest('GET', '/api/referensi/pd/detil/pd-2', [], $siswa);
        $this->assertSame(403, $controller->show('pd-2')->getStatusCode());

        $this->bindRequest('POST', '/api/referensi/pd/update', [
            'peserta_didik_id' => 'pd-2',
            'email' => 'hacked@test.local',
        ], $siswa);
        $this->assertSame(403, $controller->update()->getStatusCode());

        $this->bindRequest('POST', '/api/referensi/pd/update', [
            'peserta_didik_id' => 'pd-2',
            'email' => 'hacked@test.local',
        ], $admin);
        $this->assertSame(404, $controller->update()->getStatusCode());
        $this->assertSame('siswa2@test.local', DB::table('users')->where('user_id', 'u-siswa-2')->value('email'));
    }

    public function test_walas_dispatch_rejects_non_allowlisted_action_and_unauthorized_role(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new WalasController();

        $this->bindRequest('GET', '/api/walas', ['aksi' => 'save'], $siswa);
        $this->assertSame(403, $controller->index()->getStatusCode());

        $this->bindRequest('GET', '/api/walas', ['aksi' => 'save'], $admin);
        $this->assertSame(422, $controller->index()->getStatusCode());

        $this->bindRequest('POST', '/api/walas/save', ['aksi' => 'hapus'], $admin);
        $this->assertSame(422, $controller->save()->getStatusCode());

        $this->bindRequest('POST', '/api/walas/get-data', ['data' => 'getRombel'], $admin);
        $this->assertSame(422, $controller->get_data()->getStatusCode());
    }

    public function test_penilaian_simpan_and_destroy_reject_siswa_and_cross_school(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new PenilaianController();

        $this->bindRequest('POST', '/api/penilaian/simpan', [
            'opsi' => 'sumatif-lingkup-materi',
            'sekolah_id' => 'sek-2',
            'pembelajaran_id' => 'pb-2',
            'tp' => [],
        ], $siswa);
        $this->assertSame(403, $controller->simpan()->getStatusCode());

        $this->bindRequest('POST', '/api/penilaian/destroy', [
            'data' => 'nilai-sikap',
            'id' => 'nbk-2',
        ], $siswa);
        $this->assertSame(403, $controller->destroy()->getStatusCode());

        $this->bindRequest('POST', '/api/penilaian/destroy', [
            'data' => 'nilai-sikap',
            'id' => 'nbk-2',
        ], $admin);
        $this->assertSame(404, $controller->destroy()->getStatusCode());
        $this->assertSame(1, DB::table('nilai_budaya_kerja')->where('nilai_budaya_kerja_id', 'nbk-2')->count());
    }

    public function test_ukk_rejects_siswa_and_cross_school_hapus(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new UkkController();

        $this->bindRequest('POST', '/api/ukk/hapus', [
            'data' => 'rencana',
            'rencana_ukk_id' => 'ukk-2',
        ], $siswa);
        $this->assertSame(403, $controller->hapus()->getStatusCode());

        $this->bindRequest('POST', '/api/ukk/hapus', [
            'data' => 'rencana',
            'rencana_ukk_id' => 'ukk-2',
        ], $admin);
        $this->assertSame(404, $controller->hapus()->getStatusCode());
        $this->assertSame(1, DB::table('rencana_ukk')->where('rencana_ukk_id', 'ukk-2')->count());
    }

    public function test_monitoring_rejects_siswa_and_non_allowlisted_dispatch(): void
    {
        $siswa = User::find('u-siswa-1');
        $admin = User::find('u-admin-1');
        $controller = new MonitoringController();

        $this->bindRequest('GET', '/api/monitoring', ['data' => 'nilai-akademik'], $siswa);
        $this->assertSame(403, $controller->index()->getStatusCode());

        $this->bindRequest('GET', '/api/monitoring', ['data' => 'get_data'], $admin);
        $this->assertSame(422, $controller->index()->getStatusCode());

        $this->bindRequest('POST', '/api/monitoring/get-data', ['data' => 'invalid_action'], $admin);
        $this->assertSame(422, $controller->get_data()->getStatusCode());
    }
}
