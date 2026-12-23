<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalisisKetuntasanTest extends TestCase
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
        DB::statement('CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key TEXT, value TEXT, sekolah_id TEXT)');
        DB::statement('CREATE TABLE guru (guru_id TEXT PRIMARY KEY, nama TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE rombongan_belajar (rombongan_belajar_id TEXT PRIMARY KEY, sekolah_id TEXT, semester_id TEXT, tingkat INTEGER, jenis_rombel INTEGER, nama TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE pembelajaran (pembelajaran_id TEXT PRIMARY KEY, rombongan_belajar_id TEXT, guru_id TEXT, guru_pengajar_id TEXT, nama_mata_pelajaran TEXT, kelompok_id TEXT, no_urut INTEGER, induk_pembelajaran_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE nilai_akhir (nilai_akhir_id TEXT PRIMARY KEY, pembelajaran_id TEXT, anggota_rombel_id TEXT, kompetensi_id INTEGER, nilai REAL, deleted_at TEXT)');

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'waka', 'display_name' => 'Waka'],
            ['id' => 2, 'name' => 'guru', 'display_name' => 'Guru'],
        ]);

        DB::table('users')->insert([
            ['user_id' => 'wak-1', 'name' => 'Waka', 'email' => 'waka@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
            ['user_id' => 'gru-1', 'name' => 'Guru', 'email' => 'guru@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
        ]);

        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'wak-1', 'user_type' => User::class, 'team_id' => null],
            ['role_id' => 2, 'user_id' => 'gru-1', 'user_type' => User::class, 'team_id' => null],
        ]);

        DB::table('settings')->insert(['key' => 'semester_id', 'value' => '20261', 'sekolah_id' => 'sek-1']);
        DB::table('guru')->insert(['guru_id' => 'g-1', 'nama' => 'Bu Sari']);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'tingkat' => 11,
            'jenis_rombel' => 1,
            'nama' => '11 AK',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'p-1',
            'rombongan_belajar_id' => 'r-1',
            'guru_id' => 'g-1',
            'guru_pengajar_id' => null,
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => 'A',
            'no_urut' => 1,
            'induk_pembelajaran_id' => null,
        ]);
        DB::table('nilai_akhir')->insert([
            ['nilai_akhir_id' => 'n-1', 'pembelajaran_id' => 'p-1', 'anggota_rombel_id' => 'a-1', 'kompetensi_id' => 4, 'nilai' => 60],
            ['nilai_akhir_id' => 'n-2', 'pembelajaran_id' => 'p-1', 'anggota_rombel_id' => 'a-2', 'kompetensi_id' => 4, 'nilai' => 75],
            ['nilai_akhir_id' => 'n-3', 'pembelajaran_id' => 'p-1', 'anggota_rombel_id' => 'a-3', 'kompetensi_id' => 4, 'nilai' => 85],
            ['nilai_akhir_id' => 'n-4', 'pembelajaran_id' => 'p-1', 'anggota_rombel_id' => 'a-4', 'kompetensi_id' => 4, 'nilai' => 95],
        ]);

        return [
            'waka' => User::findOrFail('wak-1'),
            'guru' => User::findOrFail('gru-1'),
        ];
    }

    public function test_guru_cannot_access_analisis_ketuntasan(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['guru'], 'sanctum');

        $this->getJson('/api/analisis-ketuntasan')->assertStatus(403);
    }

    public function test_calculates_stats_buckets_and_respects_dynamic_threshold(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['waka'], 'sanctum');

        $res75 = $this->getJson('/api/analisis-ketuntasan?semester_id=20261&batas=75');
        $res75->assertStatus(200);
        $res75->assertJsonPath('summary.total_pembelajaran', 1);
        $res75->assertJsonPath('summary.rata_rata_sekolah', 78.75);
        $res75->assertJsonPath('data.0.tuntas', 3);
        $res75->assertJsonPath('data.0.belum_tuntas', 1);
        $res75->assertJsonPath('data.0.persen_tuntas', 75);
        $res75->assertJsonPath('data.0.bucket_lt_70', 1);
        $res75->assertJsonPath('data.0.bucket_70_79', 1);
        $res75->assertJsonPath('data.0.bucket_80_89', 1);
        $res75->assertJsonPath('data.0.bucket_90_100', 1);

        $res85 = $this->getJson('/api/analisis-ketuntasan?semester_id=20261&batas=85');
        $res85->assertStatus(200);
        $res85->assertJsonPath('data.0.tuntas', 2);
        $res85->assertJsonPath('data.0.belum_tuntas', 2);
        $res85->assertJsonPath('data.0.persen_tuntas', 50);
    }
}
