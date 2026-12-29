<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BatchJSecurityRegressionTest extends TestCase
{
    private string $sekolahA;
    private string $sekolahB;
    private string $semesterId = '20241';
    private string $semesterNama = '2024/2025 Ganjil';
    private string $guruA;
    private string $guruB;
    private int $roleAdminId = 1;
    private int $roleGuruId = 2;
    private int $roleWaliId = 3;
    private int $roleKaprogId = 4;
    private int $roleInternalId = 5;
    private int $roleGuruP5Id = 6;
    private int $teamId = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('database.default', 'sqlite');
        Config::set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        DB::statement("ATTACH DATABASE ':memory:' AS ref");

        $this->sekolahA = (string) Str::uuid();
        $this->sekolahB = (string) Str::uuid();
        $this->guruA = (string) Str::uuid();
        $this->guruB = (string) Str::uuid();

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('email_belajar')->nullable();
            $table->string('google_id')->nullable();
            $table->string('password');
            $table->integer('active')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.semester', function (Blueprint $table) {
            $table->string('semester_id')->primary();
            $table->string('nama');
            $table->string('tahun_ajaran_id')->default('2024');
            $table->integer('periode_aktif')->default(0);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('display_name')->nullable();
            $table->timestamps();
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name')->unique();
            $table->string('display_name')->nullable();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->unsignedInteger('role_id');
            $table->string('user_id');
            $table->string('user_type');
            $table->unsignedInteger('team_id')->nullable();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('permission_user', function (Blueprint $table) {
            $table->uuid('permission_id');
            $table->uuid('user_id');
            $table->string('user_type');
            $table->uuid('team_id')->nullable();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->uuid('permission_id');
            $table->uuid('role_id');
        });

        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->uuid('peserta_didik_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('nama');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->uuid('rombongan_belajar_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->uuid('guru_id')->nullable();
            $table->string('nama');
            $table->integer('jenis_rombel')->default(1);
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

        Schema::create('guru', function (Blueprint $table) {
            $table->uuid('guru_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('nama');
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->string('photo')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.paket_ukk', function (Blueprint $table) {
            $table->uuid('paket_ukk_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->string('nama_paket_id')->nullable();
            $table->string('nama_paket_en')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rencana_ukk', function (Blueprint $table) {
            $table->uuid('rencana_ukk_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->uuid('paket_ukk_id');
            $table->uuid('internal');
            $table->uuid('eksternal');
            $table->date('tanggal_sertifikat')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('nilai_ukk', function (Blueprint $table) {
            $table->uuid('nilai_ukk_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rencana_ukk_id');
            $table->uuid('anggota_rombel_id');
            $table->uuid('peserta_didik_id');
            $table->integer('nilai')->default(0);
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->uuid('pembelajaran_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id');
            $table->uuid('rombongan_belajar_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->uuid('guru_pengajar_id')->nullable();
            $table->uuid('induk_pembelajaran_id')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rencana_budaya_kerja', function (Blueprint $table) {
            $table->uuid('rencana_budaya_kerja_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rombongan_belajar_id');
            $table->uuid('pembelajaran_id');
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->integer('no_urut')->default(1);
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('aspek_budaya_kerja', function (Blueprint $table) {
            $table->uuid('aspek_budaya_kerja_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rencana_budaya_kerja_id');
            $table->string('budaya_kerja_id')->nullable();
            $table->string('elemen_id')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('catatan_budaya_kerja', function (Blueprint $table) {
            $table->uuid('catatan_budaya_kerja_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rencana_budaya_kerja_id');
            $table->uuid('anggota_rombel_id');
            $table->text('catatan')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        Schema::create('nilai_budaya_kerja', function (Blueprint $table) {
            $table->uuid('nilai_budaya_kerja_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('anggota_rombel_id');
            $table->uuid('aspek_budaya_kerja_id');
            $table->string('elemen_id')->nullable();
            $table->string('opsi_id')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => $this->semesterId,
            'nama' => $this->semesterNama,
            'tahun_ajaran_id' => '2024',
            'periode_aktif' => 1,
        ]);

        DB::table('roles')->insert([
            ['id' => $this->roleAdminId, 'name' => 'admin', 'display_name' => 'Admin'],
            ['id' => $this->roleGuruId, 'name' => 'guru', 'display_name' => 'Guru'],
            ['id' => $this->roleWaliId, 'name' => 'wali', 'display_name' => 'Wali Kelas'],
            ['id' => $this->roleKaprogId, 'name' => 'kaprog', 'display_name' => 'Kaprog'],
            ['id' => $this->roleInternalId, 'name' => 'internal', 'display_name' => 'Penguji Internal'],
            ['id' => $this->roleGuruP5Id, 'name' => 'guru-p5', 'display_name' => 'Guru P5'],
        ]);

        DB::table('teams')->insert([
            'id' => $this->teamId,
            'name' => $this->semesterNama,
            'display_name' => $this->semesterNama,
        ]);
    }

    private function makeUser(string $sekolahId, array $roleIds, ?string $guruId = null): User
    {
        $user = User::create([
            'user_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruId,
            'name' => 'Test User',
            'email' => Str::random(8) . '@example.test',
            'password' => Hash::make('secret123'),
            'active' => 1,
        ]);

        foreach ($roleIds as $roleId) {
            DB::table('role_user')->insert([
                'role_id' => $roleId,
                'user_id' => $user->user_id,
                'user_type' => User::class,
                'team_id' => $this->teamId,
            ]);
        }

        return $user;
    }

    public function test_ukk_blocks_cross_school_read_and_unauthorized_write(): void
    {
        $guruA = $this->makeUser($this->sekolahA, [$this->roleGuruId], $this->guruA);
        $internalA = $this->makeUser($this->sekolahA, [$this->roleInternalId], $this->guruA);
        $kaprogA = $this->makeUser($this->sekolahA, [$this->roleKaprogId], $this->guruA);

        $paketB = (string) Str::uuid();
        $rencanaB = (string) Str::uuid();
        $pdB = (string) Str::uuid();
        $arB = (string) Str::uuid();
        $rombelB = (string) Str::uuid();

        DB::table('guru')->insert([
            'guru_id' => $this->guruB,
            'sekolah_id' => $this->sekolahB,
            'nama' => 'Guru B',
        ]);
        DB::table('ref.paket_ukk')->insert([
            'paket_ukk_id' => $paketB,
            'sekolah_id' => $this->sekolahB,
            'nama_paket_id' => 'Paket Rahasia B',
            'status' => 1,
        ]);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $rombelB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'nama' => 'XII-B',
        ]);
        DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdB,
            'sekolah_id' => $this->sekolahB,
            'nama' => 'Siswa Rahasia B',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $arB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'rombongan_belajar_id' => $rombelB,
            'peserta_didik_id' => $pdB,
        ]);
        DB::table('rencana_ukk')->insert([
            'rencana_ukk_id' => $rencanaB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'paket_ukk_id' => $paketB,
            'internal' => $this->guruB,
            'eksternal' => $this->guruB,
        ]);
        DB::table('nilai_ukk')->insert([
            'nilai_ukk_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'rencana_ukk_id' => $rencanaB,
            'anggota_rombel_id' => $arB,
            'peserta_didik_id' => $pdB,
            'nilai' => 88,
        ]);

        Sanctum::actingAs($internalA);
        $this->postJson('/api/ukk/show', ['rencana_ukk_id' => $rencanaB])->assertStatus(404);
        $this->postJson('/api/ukk', [
            'data' => 'siswa',
            'semester_id' => $this->semesterId,
            'rencana_ukk_id' => $rencanaB,
        ])->assertStatus(404);

        $this->postJson('/api/ukk/save', [
            'data' => 'nilai',
            'semester_id' => $this->semesterId,
            'rencana_ukk_id' => $rencanaB,
            'nilai' => ["{$pdB}#{$arB}" => 10],
        ])->assertStatus(404);
        $this->assertSame(88, DB::table('nilai_ukk')->where('rencana_ukk_id', $rencanaB)->value('nilai'));

        // Plain guru cannot create or delete UKK plans
        Sanctum::actingAs($guruA);
        $this->postJson('/api/ukk/save', [
            'data' => 'rencana',
            'semester_id' => $this->semesterId,
            'tingkat' => 12,
            'rombongan_belajar_id' => $rombelB,
            'penguji_internal' => $this->guruA,
            'penguji_eksternal' => $this->guruA,
            'paket_ukk_id' => $paketB,
            'tanggal' => '2025-05-01',
            'selected' => ["{$pdB}#{$arB}"],
        ])->assertStatus(403);

        // Kaprog CAN access UKK GET search on SQLite (no ILIKE crash)
        Sanctum::actingAs($kaprogA);
        $this->getJson('/api/ukk?semester_id=' . $this->semesterId . '&q=paket&per_page=10')->assertOk();
    }

    public function test_projek_blocks_cross_school_update_and_delete(): void
    {
        $guruP5A = $this->makeUser($this->sekolahA, [$this->roleGuruP5Id], $this->guruA);

        $rombelB = (string) Str::uuid();
        $pbB = (string) Str::uuid();
        $rencanaB = (string) Str::uuid();
        $arB = (string) Str::uuid();
        $pdB = (string) Str::uuid();
        $aspekB = (string) Str::uuid();
        $catatanB = (string) Str::uuid();

        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $rombelB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'nama' => 'X-B',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'rombongan_belajar_id' => $rombelB,
            'guru_id' => $this->guruB,
            'nama_mata_pelajaran' => 'P5 Rahasia',
        ]);
        DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdB,
            'sekolah_id' => $this->sekolahB,
            'nama' => 'Siswa B',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $arB,
            'sekolah_id' => $this->sekolahB,
            'semester_id' => $this->semesterId,
            'rombongan_belajar_id' => $rombelB,
            'peserta_didik_id' => $pdB,
        ]);
        DB::table('rencana_budaya_kerja')->insert([
            'rencana_budaya_kerja_id' => $rencanaB,
            'sekolah_id' => $this->sekolahB,
            'rombongan_belajar_id' => $rombelB,
            'pembelajaran_id' => $pbB,
            'nama' => 'Projek Asli B',
            'deskripsi' => 'Asli',
            'no_urut' => 1,
        ]);
        DB::table('aspek_budaya_kerja')->insert([
            'aspek_budaya_kerja_id' => $aspekB,
            'sekolah_id' => $this->sekolahB,
            'rencana_budaya_kerja_id' => $rencanaB,
        ]);
        DB::table('catatan_budaya_kerja')->insert([
            'catatan_budaya_kerja_id' => $catatanB,
            'sekolah_id' => $this->sekolahB,
            'rencana_budaya_kerja_id' => $rencanaB,
            'anggota_rombel_id' => $arB,
            'catatan' => 'Catatan Asli B',
        ]);

        Sanctum::actingAs($guruP5A);
        $this->postJson('/api/projek/save', [
            'data' => 'update-rencana',
            'semester_id' => $this->semesterId,
            'rencana_budaya_kerja_id' => $rencanaB,
            'nama_projek' => 'Hacked',
            'deskripsi' => 'Hacked',
            'no_urut' => 9,
        ])->assertStatus(404);
        $this->assertSame('Projek Asli B', DB::table('rencana_budaya_kerja')->where('rencana_budaya_kerja_id', $rencanaB)->value('nama'));

        $this->postJson('/api/projek/save', [
            'data' => 'nilai',
            'semester_id' => $this->semesterId,
            'deskripsi' => ["{$rencanaB}#{$arB}" => ''],
            'nilai' => ["{$arB}#{$aspekB}" => '1#el1'],
        ])->assertStatus(404);
        $this->assertNotNull(DB::table('catatan_budaya_kerja')->where('catatan_budaya_kerja_id', $catatanB)->first());
    }

    public function test_signed_url_enforces_intra_school_and_sertifikat_ownership(): void
    {
        $guruA = $this->makeUser($this->sekolahA, [$this->roleGuruId], $this->guruA);
        $waliA = $this->makeUser($this->sekolahA, [$this->roleWaliId], $this->guruA);
        $kaprogA = $this->makeUser($this->sekolahA, [$this->roleKaprogId], $this->guruA);

        $pbOtherGuru = (string) Str::uuid();
        $rombelOtherWali = (string) Str::uuid();
        $rencanaUkkA = (string) Str::uuid();
        $rencanaUkkB = (string) Str::uuid();
        $arA = (string) Str::uuid();
        $pdA = (string) Str::uuid();

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbOtherGuru,
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->semesterId,
            'guru_id' => $this->guruB,
        ]);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $rombelOtherWali,
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->semesterId,
            'guru_id' => $this->guruB,
            'nama' => 'XI-Lain',
        ]);
        DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdA,
            'sekolah_id' => $this->sekolahA,
            'nama' => 'Siswa A',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $arA,
            'sekolah_id' => $this->sekolahA,
            'semester_id' => $this->semesterId,
            'rombongan_belajar_id' => $rombelOtherWali,
            'peserta_didik_id' => $pdA,
        ]);
        DB::table('rencana_ukk')->insert([
            [
                'rencana_ukk_id' => $rencanaUkkA,
                'sekolah_id' => $this->sekolahA,
                'semester_id' => $this->semesterId,
                'paket_ukk_id' => (string) Str::uuid(),
                'internal' => $this->guruA,
                'eksternal' => $this->guruA,
            ],
            [
                'rencana_ukk_id' => $rencanaUkkB,
                'sekolah_id' => $this->sekolahB,
                'semester_id' => $this->semesterId,
                'paket_ukk_id' => (string) Str::uuid(),
                'internal' => $this->guruB,
                'eksternal' => $this->guruB,
            ],
        ]);

        // Guru cannot request template URL for another teacher's pembelajaran
        Sanctum::actingAs($guruA);
        $this->postJson('/api/signed-url', [
            'name' => 'template-nilai-akhir',
            'params' => ['pembelajaran_id' => $pbOtherGuru],
        ])->assertStatus(403);

        // Wali cannot request leger URL for another teacher's rombel
        Sanctum::actingAs($waliA);
        $this->postJson('/api/signed-url', [
            'name' => 'unduh-leger-nilai-kurmer',
            'params' => [
                'rombongan_belajar_id' => $rombelOtherWali,
                'sekolah_id' => $this->sekolahA,
                'semester_id' => $this->semesterId,
            ],
        ])->assertStatus(403);

        // Kaprog can request sertifikat for own school, blocked for other school
        Sanctum::actingAs($kaprogA);
        $this->postJson('/api/signed-url', [
            'name' => 'sertifikat',
            'params' => [
                'anggota_rombel_id' => $arA,
                'rencana_ukk_id' => $rencanaUkkB,
            ],
        ])->assertStatus(403);

        $this->postJson('/api/signed-url', [
            'name' => 'sertifikat',
            'params' => [
                'anggota_rombel_id' => $arA,
                'rencana_ukk_id' => $rencanaUkkA,
            ],
        ])->assertOk()->assertJsonStructure(['url', 'expires_in']);
    }

    public function test_auth_and_social_auth_hardening_invariants(): void
    {
        $authSrc = file_get_contents(app_path('Http/Controllers/AuthController.php'));
        $this->assertStringNotContainsString("hasRole('guru-p5', \$semester->nama && \$semester->tahun_ajaran_id < '2025')", $authSrc);
        $this->assertStringContainsString("hasRole('guru-p5', \$semester->nama) && \$semester->tahun_ajaran_id < '2025'", $authSrc);

        $servicesCfg = require config_path('services.php');
        $this->assertArrayHasKey('enabled', $servicesCfg['google']);

        $socialSrc = file_get_contents(app_path('Http/Controllers/SocialAuthController.php'));
        $this->assertStringNotContainsString("env('GOOGLE_OAUTH_ENABLED'", $socialSrc);
        $this->assertStringContainsString("config('services.google.enabled'", $socialSrc);
        $this->assertStringContainsString("config('erapor.verify_ssl'", $socialSrc);
        $this->assertStringContainsString("email_verified", $socialSrc);
    }
}
