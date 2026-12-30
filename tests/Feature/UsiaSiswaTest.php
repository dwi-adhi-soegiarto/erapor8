<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UsiaSiswaTest extends TestCase
{
    private function setupSchema(): array
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::statement('CREATE TABLE users (user_id TEXT PRIMARY KEY, name TEXT, email TEXT, sekolah_id TEXT, password TEXT)');
        DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, display_name TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE role_user (role_id INTEGER, user_id TEXT, user_type TEXT, team_id TEXT)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, display_name TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key TEXT, value TEXT, sekolah_id TEXT)');
        DB::statement("ATTACH DATABASE ':memory:' AS ref");
        DB::statement('CREATE TABLE ref.semester (semester_id TEXT PRIMARY KEY, nama TEXT, periode_aktif INTEGER)');
        DB::statement('CREATE TABLE semester (semester_id TEXT PRIMARY KEY, nama TEXT, periode_aktif INTEGER)');
        DB::statement('CREATE TABLE rombongan_belajar (rombongan_belajar_id TEXT PRIMARY KEY, sekolah_id TEXT, semester_id TEXT, tingkat INTEGER, jenis_rombel INTEGER, nama TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE peserta_didik (peserta_didik_id TEXT PRIMARY KEY, nama TEXT, nisn TEXT, no_induk TEXT, jenis_kelamin TEXT, tempat_lahir TEXT, tanggal_lahir TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE anggota_rombel (anggota_rombel_id TEXT PRIMARY KEY, rombongan_belajar_id TEXT, peserta_didik_id TEXT, semester_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE pd_keluar (pd_keluar_id TEXT PRIMARY KEY, peserta_didik_id TEXT, semester_id TEXT)');

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'display_name' => 'Administrator'],
            ['id' => 2, 'name' => 'waka', 'display_name' => 'Waka'],
            ['id' => 3, 'name' => 'guru', 'display_name' => 'Guru'],
        ]);

        DB::table('users')->insert([
            ['user_id' => 'adm-1', 'name' => 'Admin', 'email' => 'admin@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
            ['user_id' => 'wak-1', 'name' => 'Waka', 'email' => 'waka@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
            ['user_id' => 'gru-1', 'name' => 'Guru', 'email' => 'guru@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
        ]);

        DB::table('teams')->insert(['id' => 1, 'name' => '2026/2027 Ganjil', 'display_name' => '2026/2027 Ganjil']);
        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'adm-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 2, 'user_id' => 'wak-1', 'user_type' => User::class, 'team_id' => 1],
            ['role_id' => 3, 'user_id' => 'gru-1', 'user_type' => User::class, 'team_id' => 1],
        ]);

        DB::table('settings')->insert(['key' => 'semester_id', 'value' => '20261', 'sekolah_id' => 'sek-1']);
        DB::table('ref.semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil', 'periode_aktif' => 1]);
        DB::table('semester')->insert(['semester_id' => '20261', 'nama' => '2026/2027 Ganjil', 'periode_aktif' => 1]);

        DB::table('rombongan_belajar')->insert([
            ['rombongan_belajar_id' => 'r-12', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'tingkat' => 12, 'jenis_rombel' => 1, 'nama' => 'XII RPL 1', 'deleted_at' => null],
            ['rombongan_belajar_id' => 'r-10', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'tingkat' => 10, 'jenis_rombel' => 1, 'nama' => 'X TKJ 1', 'deleted_at' => null],
            ['rombongan_belajar_id' => 'r-other', 'sekolah_id' => 'sek-2', 'semester_id' => '20261', 'tingkat' => 12, 'jenis_rombel' => 1, 'nama' => 'XII Sekolah Lain', 'deleted_at' => null],
            ['rombongan_belajar_id' => 'r-ekskul', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'tingkat' => 12, 'jenis_rombel' => 51, 'nama' => 'Pramuka', 'deleted_at' => null],
        ]);

        DB::table('peserta_didik')->insert([
            ['peserta_didik_id' => 'pd-over', 'nama' => 'Andi Lebih', 'nisn' => '001', 'no_induk' => '101', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Bandung', 'tanggal_lahir' => '2006-12-29', 'deleted_at' => null],
            ['peserta_didik_id' => 'pd-exact', 'nama' => 'Budi Tepat', 'nisn' => '002', 'no_induk' => '102', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Garut', 'tanggal_lahir' => '2006-12-30', 'deleted_at' => null],
            ['peserta_didik_id' => 'pd-young', 'nama' => 'Citra Muda', 'nisn' => '003', 'no_induk' => '103', 'jenis_kelamin' => 'P', 'tempat_lahir' => 'Tasik', 'tanggal_lahir' => '2010-05-01', 'deleted_at' => null],
            ['peserta_didik_id' => 'pd-null', 'nama' => 'Dina Kosong', 'nisn' => '004', 'no_induk' => '104', 'jenis_kelamin' => 'P', 'tempat_lahir' => 'Ciamis', 'tanggal_lahir' => null, 'deleted_at' => null],
            ['peserta_didik_id' => 'pd-out', 'nama' => 'Eko Keluar', 'nisn' => '005', 'no_induk' => '105', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Bogor', 'tanggal_lahir' => '2004-01-01', 'deleted_at' => null],
            ['peserta_didik_id' => 'pd-other', 'nama' => 'Fajar Lain', 'nisn' => '006', 'no_induk' => '106', 'jenis_kelamin' => 'L', 'tempat_lahir' => 'Depok', 'tanggal_lahir' => '2003-01-01', 'deleted_at' => null],
        ]);

        DB::table('anggota_rombel')->insert([
            ['anggota_rombel_id' => 'ar-1', 'rombongan_belajar_id' => 'r-12', 'peserta_didik_id' => 'pd-over', 'semester_id' => '20261', 'deleted_at' => null],
            ['anggota_rombel_id' => 'ar-2', 'rombongan_belajar_id' => 'r-12', 'peserta_didik_id' => 'pd-exact', 'semester_id' => '20261', 'deleted_at' => null],
            ['anggota_rombel_id' => 'ar-3', 'rombongan_belajar_id' => 'r-10', 'peserta_didik_id' => 'pd-young', 'semester_id' => '20261', 'deleted_at' => null],
            ['anggota_rombel_id' => 'ar-4', 'rombongan_belajar_id' => 'r-10', 'peserta_didik_id' => 'pd-null', 'semester_id' => '20261', 'deleted_at' => null],
            ['anggota_rombel_id' => 'ar-5', 'rombongan_belajar_id' => 'r-12', 'peserta_didik_id' => 'pd-out', 'semester_id' => '20261', 'deleted_at' => null],
            ['anggota_rombel_id' => 'ar-6', 'rombongan_belajar_id' => 'r-other', 'peserta_didik_id' => 'pd-other', 'semester_id' => '20261', 'deleted_at' => null],
        ]);

        DB::table('pd_keluar')->insert([
            ['pd_keluar_id' => 'pk-1', 'peserta_didik_id' => 'pd-out', 'semester_id' => '20261'],
        ]);

        return [
            'admin' => User::findOrFail('adm-1'),
            'waka' => User::findOrFail('wak-1'),
            'guru' => User::findOrFail('gru-1'),
        ];
    }

    public function test_non_admin_cannot_access_usia_siswa_endpoints(): void
    {
        $users = $this->setupSchema();

        foreach (['waka', 'guru'] as $role) {
            $this->actingAs($users[$role], 'sanctum');
            $this->getJson('/api/monitoring/usia-siswa')->assertStatus(403);
            $this->getJson('/api/monitoring/usia-siswa/count')->assertStatus(403);
        }
    }

    public function test_admin_gets_exact_age_boundary_summary_and_school_isolation(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['admin'], 'sanctum');

        $res = $this->getJson('/api/monitoring/usia-siswa?ref_date=2026-12-30');
        $res->assertStatus(200);
        $res->assertJsonPath('summary.total_siswa', 4);
        $res->assertJsonPath('summary.total_over_20', 1);
        $res->assertJsonPath('summary.total_missing_dob', 1);
        $res->assertJsonPath('summary.total_normal', 2);

        $res->assertJsonPath('data.0.peserta_didik_id', 'pd-over');
        $res->assertJsonPath('data.0.is_over_20', true);
        $res->assertJsonPath('data.0.status', 'over20');
        $res->assertJsonPath('data.0.kelas', 'XII RPL 1');
        $res->assertJsonPath('data.0.usia_label', '20 thn 0 bln 1 hr');

        $res->assertJsonPath('data.1.peserta_didik_id', 'pd-exact');
        $res->assertJsonPath('data.1.is_over_20', false);
        $res->assertJsonPath('data.1.status', 'normal');

        $countRes = $this->getJson('/api/monitoring/usia-siswa/count?ref_date=2026-12-30');
        $countRes->assertStatus(200)->assertJsonPath('count', 1);
    }

    public function test_filter_over20_and_search_and_tingkat(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['admin'], 'sanctum');

        $this->getJson('/api/monitoring/usia-siswa?ref_date=2026-12-30&status=over20')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.peserta_didik_id', 'pd-over');

        $this->getJson('/api/monitoring/usia-siswa?ref_date=2026-12-30&tingkat=10&q=citra')
            ->assertStatus(200)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.peserta_didik_id', 'pd-young');
    }
}
