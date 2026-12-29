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

class BatchISecurityRegressionTest extends TestCase
{
    private string $sekolahA;
    private string $sekolahB;
    private string $semesterId = '20261';
    private string $semesterNama = '2026/2027 Ganjil';
    private string $guruA;
    private string $guruB;
    private int $roleAdminId = 1;
    private int $roleGuruId = 2;
    private int $roleWaliId = 3;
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
            $table->string('password');
            $table->integer('active')->default(1);
            $table->timestamps();
            $table->softDeletes();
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

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->uuid('pembelajaran_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('guru_id')->nullable();
            $table->uuid('guru_pengajar_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->integer('bobot_sumatif_materi')->default(50);
            $table->integer('bobot_sumatif_akhir')->default(50);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tujuan_pembelajaran', function (Blueprint $table) {
            $table->uuid('tp_id')->primary();
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });

        Schema::create('tp_mapel', function (Blueprint $table) {
            $table->uuid('tp_mapel_id')->primary();
            $table->uuid('tp_id');
            $table->uuid('pembelajaran_id');
            $table->timestamps();
        });

        Schema::create('ref.paket_ukk', function (Blueprint $table) {
            $table->uuid('paket_ukk_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->string('nomor_paket')->nullable();
            $table->string('nama_paket_id')->nullable();
            $table->string('nama_paket_en')->nullable();
            $table->integer('status')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.unit_ukk', function (Blueprint $table) {
            $table->uuid('unit_ukk_id')->primary();
            $table->uuid('sekolah_id')->nullable();
            $table->uuid('paket_ukk_id')->nullable();
            $table->string('kode_unit')->nullable();
            $table->string('nama_unit_id')->nullable();
            $table->string('nama_unit_en')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dudi', function (Blueprint $table) {
            $table->uuid('dudi_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('nama');
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => $this->semesterId,
            'nama' => $this->semesterNama,
            'periode_aktif' => 1,
        ]);

        DB::table('roles')->insert([
            ['id' => $this->roleAdminId, 'name' => 'admin', 'display_name' => 'Admin'],
            ['id' => $this->roleGuruId, 'name' => 'guru', 'display_name' => 'Guru'],
            ['id' => $this->roleWaliId, 'name' => 'wali', 'display_name' => 'Wali Kelas'],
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

    public function test_bobot_penilaian_blocks_cross_school_and_other_guru_updates(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        $pbOtherGuru = (string) Str::uuid();
        $pbOtherSchool = (string) Str::uuid();

        DB::table('pembelajaran')->insert([
            [
                'pembelajaran_id' => $pbOtherGuru,
                'sekolah_id' => $this->sekolahA,
                'guru_id' => $this->guruB,
                'semester_id' => $this->semesterId,
                'bobot_sumatif_materi' => 50,
                'bobot_sumatif_akhir' => 50,
            ],
            [
                'pembelajaran_id' => $pbOtherSchool,
                'sekolah_id' => $this->sekolahB,
                'guru_id' => $this->guruB,
                'semester_id' => $this->semesterId,
                'bobot_sumatif_materi' => 50,
                'bobot_sumatif_akhir' => 50,
            ],
        ]);

        Sanctum::actingAs($guruA);
        $this->postJson('/api/referensi/bobot-penilaian', [
            [
                'pembelajaran_id' => $pbOtherGuru,
                'bobot_sumatif_materi' => 0,
                'bobot_sumatif_akhir' => 100,
            ],
        ])->assertStatus(403);

        $this->postJson('/api/referensi/bobot-penilaian', [
            [
                'pembelajaran_id' => $pbOtherSchool,
                'bobot_sumatif_materi' => 0,
                'bobot_sumatif_akhir' => 100,
            ],
        ])->assertStatus(403);

        $this->assertSame(50, DB::table('pembelajaran')->where('pembelajaran_id', $pbOtherGuru)->value('bobot_sumatif_materi'));
        $this->assertSame(50, DB::table('pembelajaran')->where('pembelajaran_id', $pbOtherSchool)->value('bobot_sumatif_materi'));
    }

    public function test_save_tp_update_blocks_other_guru_and_other_school(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        $pbB = (string) Str::uuid();
        $tpId = (string) Str::uuid();

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbB,
            'sekolah_id' => $this->sekolahB,
            'guru_id' => $this->guruB,
            'semester_id' => $this->semesterId,
        ]);
        DB::table('tujuan_pembelajaran')->insert([
            'tp_id' => $tpId,
            'deskripsi' => 'Asli',
        ]);
        DB::table('tp_mapel')->insert([
            'tp_mapel_id' => (string) Str::uuid(),
            'tp_id' => $tpId,
            'pembelajaran_id' => $pbB,
        ]);

        Sanctum::actingAs($guruA);
        $this->postJson('/api/referensi/tujuan-pembelajaran/save', [
            'tp_id' => $tpId,
            'deskripsi' => 'Diubah ilegal',
        ])->assertStatus(403);

        $this->assertSame('Asli', DB::table('tujuan_pembelajaran')->where('tp_id', $tpId)->value('deskripsi'));
    }

    public function test_save_ukk_enforces_role_and_school_scoping(): void
    {
        $guruA = $this->makeUser($this->sekolahA, $this->roleGuruId, $this->guruA);
        $adminA = $this->makeUser($this->sekolahA, $this->roleAdminId);
        $paketA = (string) Str::uuid();
        $paketB = (string) Str::uuid();
        $unitB = (string) Str::uuid();

        DB::table('ref.paket_ukk')->insert([
            ['paket_ukk_id' => $paketA, 'sekolah_id' => $this->sekolahA, 'nama_paket_id' => 'Paket A', 'status' => 1],
            ['paket_ukk_id' => $paketB, 'sekolah_id' => $this->sekolahB, 'nama_paket_id' => 'Paket B', 'status' => 1],
        ]);
        DB::table('ref.unit_ukk')->insert([
            'unit_ukk_id' => $unitB,
            'sekolah_id' => $this->sekolahB,
            'paket_ukk_id' => $paketB,
            'kode_unit' => 'U1',
            'nama_unit_id' => 'Unit Asli B',
        ]);

        Sanctum::actingAs($guruA);
        $this->postJson('/api/referensi/ukk/save', [
            'data' => 'add_unit',
            'paket_ukk_id' => $paketA,
            'kode_unit' => ['U2'],
            'nama_unit_id' => ['Unit Baru'],
            'nama_unit_en' => ['New Unit'],
        ])->assertStatus(403);

        Sanctum::actingAs($adminA);
        $this->postJson('/api/referensi/ukk/save', [
            'data' => 'add_unit',
            'paket_ukk_id' => $paketB,
            'kode_unit' => ['U2'],
            'nama_unit_id' => ['Unit Ilegal'],
            'nama_unit_en' => ['Illegal Unit'],
        ])->assertStatus(404);

        $this->postJson('/api/referensi/ukk/save', [
            'data' => 'edit',
            'paket_ukk_id' => $paketB,
            'nomor_paket' => '99',
            'nama_paket_id' => 'Hacked B',
            'nama_paket_en' => 'Hacked B',
            'status' => 0,
            'unit_ukk' => [
                ['unit_ukk_id' => $unitB, 'kode_unit' => 'XX', 'nama_unit_id' => 'Hacked', 'nama_unit_en' => 'Hacked'],
            ],
        ])->assertStatus(404);

        $this->postJson('/api/referensi/ukk/save', [
            'data' => 'add_unit',
            'paket_ukk_id' => $paketA,
            'kode_unit' => ['U-A1'],
            'nama_unit_id' => ['Unit Sah A'],
            'nama_unit_en' => ['Valid Unit A'],
        ])->assertOk();

        $this->assertSame($this->sekolahA, DB::table('ref.unit_ukk')->where('kode_unit', 'U-A1')->value('sekolah_id'));
        $this->assertSame('Paket B', DB::table('ref.paket_ukk')->where('paket_ukk_id', $paketB)->value('nama_paket_id'));
        $this->assertSame('Unit Asli B', DB::table('ref.unit_ukk')->where('unit_ukk_id', $unitB)->value('nama_unit_id'));
    }

    public function test_walas_simpan_pkl_rejects_cross_school_dudi(): void
    {
        $waliA = $this->makeUser($this->sekolahA, $this->roleWaliId, $this->guruA);
        $dudiB = (string) Str::uuid();
        DB::table('dudi')->insert([
            'dudi_id' => $dudiB,
            'sekolah_id' => $this->sekolahB,
            'nama' => 'PT Rahasia B',
        ]);

        Sanctum::actingAs($waliA);
        $this->postJson('/api/walas/save', [
            'aksi' => 'praktik-kerja-lapangan',
            'dudi_id' => $dudiB,
            'lokasi_prakerin' => ['ar-1' => 'Jl. X'],
            'lama_prakerin' => ['ar-1' => '3'],
            'skala' => ['ar-1' => 'Nasional'],
            'keterangan_prakerin' => ['ar-1' => 'Baik'],
        ])->assertStatus(404);
    }

    public function test_medium_and_low_hardening_invariants(): void
    {
        $eraporCfg = require config_path('erapor.php');
        $this->assertStringStartsWith('https://', $eraporCfg['api_url']);
        $this->assertStringStartsWith('https://', $eraporCfg['dashboard_url']);
        $this->assertTrue($eraporCfg['verify_ssl']);

        $mailCfg = require config_path('mail.php');
        $this->assertTrue($mailCfg['mailers']['smtp']['stream']['ssl']['verify_peer']);
        $this->assertTrue($mailCfg['mailers']['smtp']['stream']['ssl']['verify_peer_name']);

        foreach ([
            'app/Helpers/functions.php',
            'app/Http/Controllers/SettingController.php',
            'app/Console/Commands/Register.php',
        ] as $rel) {
            $src = file_get_contents(base_path($rel));
            $this->assertStringNotContainsString("'verify' => false", $src, "Hardcoded verify => false in {$rel}");
        }

        $regSrc = file_get_contents(app_path('Console/Commands/Register.php'));
        $this->assertStringNotContainsString('http://sync.erapor-smk.net', $regSrc);
        $this->assertStringContainsString('https://sync.erapor-smk.net', $regSrc);

        $dapoSrc = file_get_contents(app_path('Console/Commands/Dapodik.php'));
        $this->assertStringNotContainsString('http://api.erapor-smk.net', $dapoSrc);
        $this->assertStringNotContainsString('withBasicAuth(', $dapoSrc);

        $settingSrc = file_get_contents(app_path('Http/Controllers/SettingController.php'));
        $this->assertStringNotContainsString('md5($new_password)', $settingSrc);
    }
}
