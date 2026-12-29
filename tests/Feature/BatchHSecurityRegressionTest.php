<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BatchHSecurityRegressionTest extends TestCase
{
    private string $sekolahA;
    private string $sekolahB;
    private string $semesterId = '20261';
    private string $semesterNama = '2026/2027 Ganjil';
    private string $guruA;
    private int $roleGuruId = 2;
    private int $roleAdminId = 1;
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

        Schema::create('users', function (Blueprint $table) {
            $table->uuid('user_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_default_password')->default(false);
            $table->integer('active')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->string('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('password_resets', function (Blueprint $table) {
            $table->string('email')->index();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('ref.semester', function (Blueprint $table) {
            $table->string('semester_id')->primary();
            $table->string('nama');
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

        Schema::create('nilai_tp', function (Blueprint $table) {
            $table->uuid('nilai_tp_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('anggota_rombel_id');
            $table->uuid('pembelajaran_id');
            $table->uuid('tp_id');
            $table->integer('nilai')->default(0);
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nilai_sumatif', function (Blueprint $table) {
            $table->uuid('nilai_sumatif_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('anggota_rombel_id');
            $table->uuid('pembelajaran_id');
            $table->string('jenis')->nullable();
            $table->integer('nilai')->default(0);
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('deskripsi_mata_pelajaran', function (Blueprint $table) {
            $table->uuid('deskripsi_mata_pelajaran_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('anggota_rombel_id');
            $table->uuid('pembelajaran_id');
            $table->text('deskripsi_pengetahuan')->nullable();
            $table->text('deskripsi_keterampilan')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nilai_budaya_kerja', function (Blueprint $table) {
            $table->uuid('nilai_budaya_kerja_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('guru_id')->nullable();
            $table->uuid('anggota_rombel_id')->nullable();
            $table->string('tanggal')->nullable();
            $table->integer('budaya_kerja_id')->nullable();
            $table->integer('elemen_id')->nullable();
            $table->integer('opsi_id')->nullable();
            $table->text('deskripsi')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nilai_ekstrakurikuler', function (Blueprint $table) {
            $table->uuid('nilai_ekstrakurikuler_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('ekstrakurikuler_id');
            $table->uuid('anggota_rombel_id');
            $table->integer('nilai')->nullable();
            $table->text('deskripsi_ekskul')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.paket_ukk', function (Blueprint $table) {
            $table->uuid('paket_ukk_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.unit_ukk', function (Blueprint $table) {
            $table->uuid('unit_ukk_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->uuid('paket_ukk_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->uuid('pembelajaran_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rombongan_belajar_id')->nullable();
            $table->string('mata_pelajaran_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->uuid('guru_pengajar_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tujuan_pembelajaran', function (Blueprint $table) {
            $table->uuid('tp_id')->primary();
            $table->unsignedBigInteger('cp_id')->nullable();
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });

        Schema::create('tp_mapel', function (Blueprint $table) {
            $table->uuid('tp_mapel_id')->primary();
            $table->uuid('tp_id');
            $table->uuid('pembelajaran_id');
            $table->timestamps();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => $this->semesterId,
            'nama' => $this->semesterNama,
            'periode_aktif' => 1,
        ]);

        DB::table('roles')->insert([
            ['id' => $this->roleGuruId, 'name' => 'guru', 'display_name' => 'Guru'],
            ['id' => $this->roleAdminId, 'name' => 'admin', 'display_name' => 'Admin'],
        ]);

        DB::table('teams')->insert([
            'id' => $this->teamId,
            'name' => $this->semesterNama,
            'display_name' => $this->semesterNama,
        ]);
    }

    private function makeUser(string $sekolahId, int $roleId, ?string $guruId = null): User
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

        DB::table('role_user')->insert([
            'role_id' => $roleId,
            'user_id' => $user->user_id,
            'user_type' => User::class,
            'team_id' => $this->teamId,
        ]);

        return $user;
    }

    public function test_reset_password_does_not_leak_token_hashes_token_and_prevents_enumeration(): void
    {
        Mail::fake();
        $user = $this->makeUser($this->sekolahA, $this->roleAdminId);

        $existing = $this->postJson('/api/auth/reset-password', ['email' => $user->email]);
        $missing = $this->postJson('/api/auth/reset-password', ['email' => 'nobody@example.test']);

        $existing->assertOk();
        $missing->assertOk();
        $this->assertArrayNotHasKey('token', $existing->json());
        $this->assertArrayNotHasKey('mail', $existing->json());
        $this->assertSame($existing->json('text'), $missing->json('text'));

        $row = DB::table('password_resets')->where('email', $user->email)->first();
        $this->assertNotNull($row);
        $this->assertSame(64, strlen($row->token)); // SHA-256 hex digest
    }

    public function test_reset_password_checks_expiry_and_revokes_existing_tokens(): void
    {
        $user = $this->makeUser($this->sekolahA, $this->roleAdminId);
        $user->createToken('old-device');
        $this->assertSame(1, DB::table('personal_access_tokens')->where('tokenable_id', $user->user_id)->count());

        $expiredRaw = Str::random(64);
        DB::table('password_resets')->insert([
            'email' => $user->email,
            'token' => hash('sha256', $expiredRaw),
            'created_at' => Carbon::now()->subMinutes(61),
        ]);

        $this->postJson('/api/auth/get-email', ['token' => $expiredRaw])
            ->assertOk();
        $this->assertSame('{}', trim($this->postJson('/api/auth/get-email', ['token' => $expiredRaw])->getContent()));

        $expiredConfirm = $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $expiredRaw,
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ]);
        $expiredConfirm->assertOk();
        $this->assertTrue($expiredConfirm->json('error'));

        $validRaw = Str::random(64);
        DB::table('password_resets')->insert([
            'email' => $user->email,
            'token' => hash('sha256', $validRaw),
            'created_at' => Carbon::now(),
        ]);

        $lookup = $this->postJson('/api/auth/get-email', ['token' => $validRaw]);
        $lookup->assertOk();
        $this->assertSame($user->email, $lookup->json('email'));
        $this->assertSame($validRaw, $lookup->json('token'));

        $ok = $this->postJson('/api/auth/reset-password', [
            'email' => $user->email,
            'token' => $validRaw,
            'password' => 'newpass123',
            'password_confirmation' => 'newpass123',
        ]);
        $ok->assertOk();
        $this->assertFalse($ok->json('error'));
        $this->assertTrue(Hash::check('newpass123', $user->fresh()->password));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $user->user_id)->count());
    }

    public function test_penilaian_simpan_cannot_delete_or_modify_other_school_records(): void
    {
        $userA = $this->makeUser($this->sekolahA, $this->roleAdminId, $this->guruA);
        Sanctum::actingAs($userA);

        $arB = (string) Str::uuid();
        $pbB = (string) Str::uuid();
        $tpB = (string) Str::uuid();
        $nbkB = (string) Str::uuid();
        $eksB = (string) Str::uuid();

        DB::table('nilai_tp')->insert([
            'nilai_tp_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'anggota_rombel_id' => $arB,
            'pembelajaran_id' => $pbB,
            'tp_id' => $tpB,
            'nilai' => 88,
        ]);
        DB::table('nilai_sumatif')->insert([
            'nilai_sumatif_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'anggota_rombel_id' => $arB,
            'pembelajaran_id' => $pbB,
            'jenis' => 'tes',
            'nilai' => 90,
        ]);
        DB::table('deskripsi_mata_pelajaran')->insert([
            'deskripsi_mata_pelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'anggota_rombel_id' => $arB,
            'pembelajaran_id' => $pbB,
            'deskripsi_pengetahuan' => 'Keep me',
        ]);
        DB::table('nilai_budaya_kerja')->insert([
            'nilai_budaya_kerja_id' => $nbkB,
            'sekolah_id' => $this->sekolahB,
            'deskripsi' => 'Original B',
        ]);
        DB::table('nilai_ekstrakurikuler')->insert([
            'nilai_ekstrakurikuler_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahB,
            'ekstrakurikuler_id' => $eksB,
            'anggota_rombel_id' => $arB,
            'nilai' => 95,
        ]);

        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'sumatif-lingkup-materi',
            'pembelajaran_id' => $pbB,
            'tp' => ["{$arB}#{$tpB}" => -1],
        ]);
        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'sumatif-akhir-semester',
            'pembelajaran_id' => $pbB,
            'sumatif' => ["{$arB}#tes" => -1],
        ]);
        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'reset-kompetensi',
            'pembelajaran_id' => $pbB,
        ]);
        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'nilai-sikap',
            'nilai_budaya_kerja_id' => $nbkB,
            'tanggal' => '2026-12-01',
            'budaya_kerja_id' => 1,
            'elemen_id' => 1,
            'opsi_sikap' => 1,
            'uraian_sikap' => 'Hacked',
        ])->assertStatus(404);
        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'nilai-ekskul',
            'ekstrakurikuler_id' => $eksB,
            'nilai_ekskul' => [$arB => 0],
        ]);

        $this->assertSame(1, DB::table('nilai_tp')->where('sekolah_id', $this->sekolahB)->count());
        $this->assertSame(1, DB::table('nilai_sumatif')->where('sekolah_id', $this->sekolahB)->count());
        $this->assertSame(1, DB::table('deskripsi_mata_pelajaran')->where('sekolah_id', $this->sekolahB)->count());
        $this->assertSame('Original B', DB::table('nilai_budaya_kerja')->where('nilai_budaya_kerja_id', $nbkB)->value('deskripsi'));
        $this->assertSame(1, DB::table('nilai_ekstrakurikuler')->where('sekolah_id', $this->sekolahB)->count());
    }

    public function test_referensi_update_ukk_cannot_delete_or_toggle_other_school_records(): void
    {
        $userA = $this->makeUser($this->sekolahA, $this->roleAdminId);
        Sanctum::actingAs($userA);

        $paketB = (string) Str::uuid();
        $unitB = (string) Str::uuid();
        DB::table('ref.paket_ukk')->insert([
            'paket_ukk_id' => $paketB,
            'sekolah_id' => $this->sekolahB,
            'status' => 1,
        ]);
        DB::table('ref.unit_ukk')->insert([
            'unit_ukk_id' => $unitB,
            'sekolah_id' => $this->sekolahB,
            'paket_ukk_id' => $paketB,
        ]);

        $this->postJson('/api/referensi/ukk/update', [
            'data' => 'status',
            'paket_ukk_id' => $paketB,
            'status' => 1,
        ])->assertStatus(404);

        $this->postJson('/api/referensi/ukk/update', [
            'data' => 'hapus',
            'paket_ukk_id' => $paketB,
        ])->assertStatus(404);

        $this->postJson('/api/referensi/ukk/update', [
            'data' => 'hapus',
            'unit_ukk_id' => $unitB,
        ])->assertStatus(404);

        $this->assertSame(1, DB::table('ref.paket_ukk')->where('paket_ukk_id', $paketB)->whereNull('deleted_at')->value('status'));
        $this->assertSame(1, DB::table('ref.unit_ukk')->where('unit_ukk_id', $unitB)->whereNull('deleted_at')->count());
    }

    public function test_changelog_vue_does_not_render_commit_message_via_v_html(): void
    {
        $vue = file_get_contents(base_path('resources/js/pages/changelog.vue'));
        $this->assertStringNotContainsString('v-html="formattedText(', $vue);
        $this->assertStringContainsString('white-space: pre-line', $vue);
    }

    public function test_non_admin_guru_cannot_modify_other_guru_pembelajaran_in_same_school(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        $guruBId = (string) Str::uuid();
        $pbB = (string) Str::uuid();
        $arId = (string) Str::uuid();
        $tpId = (string) Str::uuid();

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbB,
            'sekolah_id' => $this->sekolahA,
            'mata_pelajaran_id' => '100001000',
            'guru_id' => $guruBId,
            'semester_id' => $this->semesterId,
        ]);
        DB::table('nilai_tp')->insert([
            'nilai_tp_id' => (string) Str::uuid(),
            'sekolah_id' => $this->sekolahA,
            'anggota_rombel_id' => $arId,
            'pembelajaran_id' => $pbB,
            'tp_id' => $tpId,
            'nilai' => 80,
        ]);

        Sanctum::actingAs($guruA);
        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'sumatif-lingkup-materi',
            'pembelajaran_id' => $pbB,
            'tp' => ["{$arId}#{$tpId}" => -1],
        ])->assertStatus(403);

        $this->postJson('/api/penilaian/simpan', [
            'opsi' => 'reset-kompetensi',
            'pembelajaran_id' => $pbB,
        ])->assertStatus(403);

        $this->assertSame(1, DB::table('nilai_tp')->where('pembelajaran_id', $pbB)->whereNull('deleted_at')->count());
    }

    public function test_non_admin_guru_blocked_from_global_kd_cp_and_ukk_updates(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        Sanctum::actingAs($guruA);

        $this->postJson('/api/referensi/kompetensi-dasar/update', [
            'kompetensi_dasar_id' => (string) Str::uuid(),
            'aktif' => 1,
        ])->assertStatus(403);

        $this->postJson('/api/referensi/capaian-pembelajaran/update', [
            'cp_id' => 1,
            'aktif' => 1,
        ])->assertStatus(403);

        $this->postJson('/api/referensi/ukk/update', [
            'data' => 'hapus',
            'paket_ukk_id' => (string) Str::uuid(),
        ])->assertStatus(403);
    }

    public function test_non_admin_guru_cannot_delete_tp_mapped_to_other_guru_or_school(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        $guruBId = (string) Str::uuid();
        $pbB = (string) Str::uuid();
        $tpId = (string) Str::uuid();

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbB,
            'sekolah_id' => $this->sekolahA,
            'guru_id' => $guruBId,
            'semester_id' => $this->semesterId,
        ]);
        DB::table('tujuan_pembelajaran')->insert([
            'tp_id' => $tpId,
            'deskripsi' => 'TP Guru B',
        ]);
        DB::table('tp_mapel')->insert([
            'tp_mapel_id' => (string) Str::uuid(),
            'tp_id' => $tpId,
            'pembelajaran_id' => $pbB,
        ]);

        Sanctum::actingAs($guruA);
        $this->postJson('/api/referensi/tujuan-pembelajaran/delete', [
            'tp_id' => $tpId,
        ])->assertStatus(403);

        $this->assertSame(1, DB::table('tujuan_pembelajaran')->where('tp_id', $tpId)->count());
    }
}
