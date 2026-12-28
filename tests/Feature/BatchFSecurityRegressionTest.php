<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
use App\Models\PesertaDidik;
use App\Models\Role;
use App\Models\RombonganBelajar;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\StatusPenilaian;
use App\Models\TahunAjaran;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class BatchFSecurityRegressionTest extends TestCase
{
    private string $sekolahA;
    private string $sekolahB;
    private string $activeSemesterId = '20252';
    private string $activeSemesterNama = '2025/2026 Genap';
    private string $oldSemesterId = '20242';
    private string $oldSemesterNama = '2024/2025 Genap';
    private string $rombelA;
    private string $rombelB;
    private string $pdA;
    private string $pdB;
    private string $arA;
    private string $arB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sekolahA = (string) Str::uuid();
        $this->sekolahB = (string) Str::uuid();
        $this->rombelA = (string) Str::uuid();
        $this->rombelB = (string) Str::uuid();
        $this->pdA = (string) Str::uuid();
        $this->pdB = (string) Str::uuid();
        $this->arA = (string) Str::uuid();
        $this->arB = (string) Str::uuid();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        $pdo = DB::connection('sqlite')->getPdo();
        $pdo->exec('ATTACH DATABASE ":memory:" AS ref');

        $this->createSchema();
        $this->seedFixtures();
    }

    private function createSchema(): void
    {
        Schema::create('ref.tahun_ajaran', function (Blueprint $table) {
            $table->integer('tahun_ajaran_id')->primary();
            $table->string('nama');
            $table->integer('periode_aktif')->default(0);
            $table->timestamps();
        });

        Schema::create('ref.semester', function (Blueprint $table) {
            $table->string('semester_id')->primary();
            $table->integer('tahun_ajaran_id')->nullable();
            $table->string('nama');
            $table->integer('semester')->default(2);
            $table->integer('periode_aktif')->default(0);
            $table->date('tanggal_mulai')->nullable();
            $table->date('tanggal_selesai')->nullable();
            $table->date('tanggal_cetak')->nullable();
            $table->timestamps();
        });

        Schema::create('sekolah', function (Blueprint $table) {
            $table->uuid('sekolah_id')->primary();
            $table->string('npsn')->nullable();
            $table->string('nama');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->uuid('peserta_didik_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('default_password')->nullable();
            $table->integer('active')->default(1);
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
            $table->uuid('user_id');
            $table->string('user_type')->default(User::class);
            $table->unsignedInteger('team_id')->nullable();
        });

        Schema::create('permission_user', function (Blueprint $table) {
            $table->unsignedInteger('permission_id');
            $table->uuid('user_id');
            $table->string('user_type')->default(User::class);
            $table->unsignedInteger('team_id')->nullable();
        });

        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->uuid('rombongan_belajar_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->integer('kurikulum_id')->nullable();
            $table->string('nama');
            $table->integer('tingkat')->default(10);
            $table->uuid('guru_id')->nullable();
            $table->integer('jenis_rombel')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->uuid('peserta_didik_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('nama');
            $table->string('nisn')->nullable();
            $table->string('nik')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->uuid('anggota_rombel_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->uuid('rombongan_belajar_id');
            $table->uuid('peserta_didik_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('status_penilaian', function (Blueprint $table) {
            $table->uuid('status_penilaian_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->integer('status')->default(0);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key');
            $table->text('value')->nullable();
            $table->uuid('sekolah_id')->nullable();
            $table->string('semester_id')->nullable();
        });
    }

    private function seedFixtures(): void
    {
        TahunAjaran::create(['tahun_ajaran_id' => 2025, 'nama' => '2025/2026', 'periode_aktif' => 1]);
        Semester::create([
            'semester_id' => $this->activeSemesterId,
            'tahun_ajaran_id' => 2025,
            'nama' => $this->activeSemesterNama,
            'semester' => 2,
            'periode_aktif' => 1,
        ]);
        Semester::create([
            'semester_id' => $this->oldSemesterId,
            'tahun_ajaran_id' => 2024,
            'nama' => $this->oldSemesterNama,
            'semester' => 2,
            'periode_aktif' => 0,
        ]);

        Sekolah::create(['sekolah_id' => $this->sekolahA, 'nama' => 'SMK A', 'npsn' => '11111111']);
        Sekolah::create(['sekolah_id' => $this->sekolahB, 'nama' => 'SMK B', 'npsn' => '22222222']);

        Role::create(['name' => 'admin', 'display_name' => 'Admin']);
        Role::create(['name' => 'waka', 'display_name' => 'Waka']);
        Role::create(['name' => 'guru', 'display_name' => 'Guru']);
        Role::create(['name' => 'wali', 'display_name' => 'Wali']);

        Team::create(['name' => $this->activeSemesterNama, 'display_name' => $this->activeSemesterNama]);
        Team::create(['name' => $this->oldSemesterNama, 'display_name' => $this->oldSemesterNama]);

        RombonganBelajar::create([
            'rombongan_belajar_id' => $this->rombelA,
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->activeSemesterId,
            'nama' => 'X RPL A',
            'tingkat' => 10,
            'jenis_rombel' => 1,
        ]);
        RombonganBelajar::create([
            'rombongan_belajar_id' => $this->rombelB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->activeSemesterId,
            'nama' => 'X RPL B',
            'tingkat' => 10,
            'jenis_rombel' => 1,
        ]);

        PesertaDidik::create(['peserta_didik_id' => $this->pdA, 'sekolah_id' => $this->sekolahA, 'nama' => 'Siswa A']);
        PesertaDidik::create(['peserta_didik_id' => $this->pdB, 'sekolah_id' => $this->sekolahB, 'nama' => 'Siswa B']);

        AnggotaRombel::create([
            'anggota_rombel_id' => $this->arA,
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->activeSemesterId,
            'rombongan_belajar_id' => $this->rombelA,
            'peserta_didik_id' => $this->pdA,
        ]);
        AnggotaRombel::create([
            'anggota_rombel_id' => $this->arB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->activeSemesterId,
            'rombongan_belajar_id' => $this->rombelB,
            'peserta_didik_id' => $this->pdB,
        ]);

        StatusPenilaian::create([
            'status_penilaian_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->activeSemesterId,
            'status' => 0,
        ]);
        StatusPenilaian::create([
            'status_penilaian_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->activeSemesterId,
            'status' => 1,
        ]);
    }

    private function makeUser(?string $sekolahId, ?string $role = null, ?string $team = null, ?string $guruId = null): User
    {
        $user = User::create([
            'user_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruId,
            'name' => 'User ' . Str::random(4),
            'email' => Str::random(8) . '@example.test',
            'password' => bcrypt('secret'),
            'active' => 1,
        ]);

        if ($role) {
            $user->addRole($role, $team ?? $this->activeSemesterNama);
        }

        return $user;
    }

    public function test_unsigned_template_routes_return_403_and_web_bulk_rapor_status_not_exposed(): void
    {
        $dummy = (string) Str::uuid();
        foreach ([
            "/downloads/template-tp/{$dummy}/{$dummy}/{$dummy}",
            "/downloads/template-sumatif-lingkup-materi/{$dummy}",
            "/downloads/template-sumatif-akhir-semester/{$dummy}",
            "/downloads/template-nilai-akhir/{$dummy}",
        ] as $url) {
            $this->get($url)->assertStatus(403, "Expected 403 for unsigned URL: {$url}");
        }

        Cache::put('bulk_rapor_test-job-123', ['status' => 'done', 'progress' => 100], 60);
        $statusResp = $this->get('/cetak/bulk-rapor/status/test-job-123');
        $this->assertStringNotContainsString('"status":"done"', $statusResp->getContent());
    }

    public function test_signed_url_controller_fails_closed_blocks_historical_admin_and_cross_school_ids(): void
    {
        $noSchoolAdmin = $this->makeUser(null, 'admin', $this->activeSemesterNama);
        $this->actingAs($noSchoolAdmin, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'unduh-pengguna',
                'params' => ['data' => 'ptk', 'sekolah_id' => $this->sekolahB, 'semester_id' => $this->activeSemesterId],
            ])
            ->assertStatus(403);

        $oldAdmin = $this->makeUser($this->sekolahA, 'admin', $this->oldSemesterNama);
        $this->actingAs($oldAdmin, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'system-log-download',
                'params' => [],
            ])
            ->assertStatus(403);

        $adminA = $this->makeUser($this->sekolahA, 'admin', $this->activeSemesterNama);
        $this->actingAs($adminA, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'rapor-semester',
                'params' => [
                    'anggota_rombel_id' => $this->arB,
                    'sekolah_id' => $this->sekolahA,
                    'semester_id' => $this->activeSemesterId,
                ],
            ])
            ->assertStatus(403);

        $this->actingAs($adminA, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'rapor-akademik',
                'params' => [
                    'peserta_didik_id' => $this->pdB,
                    'sekolah_id' => $this->sekolahA,
                    'semester_id' => $this->activeSemesterId,
                ],
            ])
            ->assertStatus(403);

        $this->actingAs($adminA, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'unduh-leger-nilai-kurmer',
                'params' => [
                    'rombongan_belajar_id' => $this->rombelB,
                    'sekolah_id' => $this->sekolahA,
                    'semester_id' => $this->activeSemesterId,
                ],
            ])
            ->assertStatus(403);

        $badParams = $this->actingAs($adminA, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'unduh-pengguna',
                'params' => [],
            ]);
        $badParams->assertStatus(422);
        $this->assertArrayNotHasKey('error', $badParams->json());
    }

    public function test_setting_status_penilaian_and_leger_view_enforce_school_and_active_admin(): void
    {
        $noSchoolUser = $this->makeUser(null, 'guru', $this->activeSemesterNama);
        $this->actingAs($noSchoolUser, 'sanctum')
            ->postJson('/api/setting/status-penilaian', [
                'sekolah_id' => $this->sekolahB,
                'semester_id' => $this->activeSemesterId,
            ])
            ->assertStatus(403);

        $guruA = $this->makeUser($this->sekolahA, 'guru', $this->activeSemesterNama);
        $resp = $this->actingAs($guruA, 'sanctum')
            ->postJson('/api/setting/status-penilaian', [
                'sekolah_id' => $this->sekolahB,
                'semester_id' => $this->activeSemesterId,
            ]);
        $resp->assertStatus(200);
        $this->assertSame('false', trim($resp->getContent()));

        $oldAdmin = $this->makeUser($this->sekolahA, 'admin', $this->oldSemesterNama);
        $this->actingAs($oldAdmin, 'sanctum')
            ->postJson('/api/admin/lihat-leger/rombel', [
                'tingkat' => 10,
                'sekolah_id' => $this->sekolahA,
                'semester_id' => $this->activeSemesterId,
            ])
            ->assertStatus(403);

        $adminA = $this->makeUser($this->sekolahA, 'admin', $this->activeSemesterNama);
        $legerResp = $this->actingAs($adminA, 'sanctum')
            ->postJson('/api/admin/lihat-leger/rombel', [
                'tingkat' => 10,
                'sekolah_id' => $this->sekolahB,
                'semester_id' => $this->activeSemesterId,
            ]);
        $legerResp->assertStatus(200);
        $ids = collect($legerResp->json('data'))->pluck('rombongan_belajar_id')->all();
        $this->assertSame([$this->rombelA], $ids);
    }

    public function test_pusat_ekskul_ketidakhadiran_and_audit_log_reject_historical_admin_and_missing_school(): void
    {
        $oldAdmin = $this->makeUser($this->sekolahA, 'admin', $this->oldSemesterNama);

        $this->actingAs($oldAdmin, 'sanctum')
            ->getJson('/api/audit-log/logs')
            ->assertStatus(403);

        $this->actingAs($oldAdmin, 'sanctum')
            ->getJson('/api/pusat-ekskul?semester_id=' . $this->activeSemesterId)
            ->assertStatus(403);

        $this->actingAs($oldAdmin, 'sanctum')
            ->getJson('/api/ketidakhadiran/rombel?semester_id=' . $this->activeSemesterId)
            ->assertStatus(403);

        $noSchoolAdmin = $this->makeUser(null, 'admin', $this->activeSemesterNama);
        $this->actingAs($noSchoolAdmin, 'sanctum')
            ->getJson('/api/ketidakhadiran/rombel?sekolah_id=' . $this->sekolahB . '&semester_id=' . $this->activeSemesterId)
            ->assertStatus(403);

        $this->actingAs($noSchoolAdmin, 'sanctum')
            ->getJson('/api/pusat-ekskul?sekolah_id=' . $this->sekolahB . '&semester_id=' . $this->activeSemesterId)
            ->assertStatus(403);
    }
}
