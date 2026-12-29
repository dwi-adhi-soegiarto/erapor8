<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditLogService;
use App\Services\DapodikSnapshotService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditLogAndSnapshotTest extends TestCase
{
    private function setupSchema(): array
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::statement("ATTACH DATABASE ':memory:' AS ref");
        DB::statement('CREATE TABLE ref.semester (semester_id TEXT PRIMARY KEY, nama TEXT, tahun_ajaran_id INTEGER, semester INTEGER, periode_aktif INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, display_name TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE users (user_id TEXT PRIMARY KEY, name TEXT, email TEXT, sekolah_id TEXT, password TEXT)');
        DB::statement('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, display_name TEXT, description TEXT, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE role_user (role_id INTEGER, user_id TEXT, user_type TEXT, team_id TEXT)');
        DB::statement('CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key TEXT, value TEXT, sekolah_id TEXT)');
        DB::statement('CREATE TABLE rombongan_belajar (rombongan_belajar_id TEXT PRIMARY KEY, sekolah_id TEXT, semester_id TEXT, nama TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE pembelajaran (pembelajaran_id TEXT PRIMARY KEY, rombongan_belajar_id TEXT, nama_mata_pelajaran TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE peserta_didik (peserta_didik_id TEXT PRIMARY KEY, nama TEXT, nisn TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE anggota_rombel (anggota_rombel_id TEXT PRIMARY KEY, rombongan_belajar_id TEXT, peserta_didik_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE nilai_akhir (nilai_akhir_id TEXT PRIMARY KEY, pembelajaran_id TEXT, anggota_rombel_id TEXT, kompetensi_id INTEGER, nilai REAL, deleted_at TEXT)');
        DB::statement('CREATE TABLE dapodik_kirim_snapshot (id INTEGER PRIMARY KEY AUTOINCREMENT, sekolah_id TEXT, semester_id TEXT, rombongan_belajar_id TEXT, pembelajaran_id TEXT, id_evaluasi TEXT, anggota_rombel_id TEXT, nilai_akhir_id TEXT, nilai_terkirim REAL, sent_at TEXT, sent_by TEXT)');
        DB::statement('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, sekolah_id TEXT, user_id TEXT, user_email TEXT, category TEXT, action TEXT, description TEXT, context_json TEXT, ip_address TEXT, created_at TEXT)');

        DB::table('ref.semester')->insert([
            'semester_id' => '20261',
            'nama' => '2026/2027 Ganjil',
            'tahun_ajaran_id' => 2026,
            'semester' => 1,
            'periode_aktif' => 1,
        ]);

        DB::table('teams')->insert([
            'id' => 1,
            'name' => '2026/2027 Ganjil',
            'display_name' => '2026/2027 Ganjil',
        ]);

        DB::table('roles')->insert([
            ['id' => 1, 'name' => 'admin', 'display_name' => 'Admin'],
            ['id' => 2, 'name' => 'guru', 'display_name' => 'Guru'],
        ]);

        DB::table('users')->insert([
            ['user_id' => 'adm-1', 'name' => 'Admin', 'email' => 'admin@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
            ['user_id' => 'gru-1', 'name' => 'Guru', 'email' => 'guru@test.sch.id', 'sekolah_id' => 'sek-1', 'password' => 'x'],
        ]);

        DB::table('role_user')->insert([
            ['role_id' => 1, 'user_id' => 'adm-1', 'user_type' => User::class, 'team_id' => '1'],
            ['role_id' => 2, 'user_id' => 'gru-1', 'user_type' => User::class, 'team_id' => '1'],
        ]);

        DB::table('settings')->insert([
            'key' => 'semester_id',
            'value' => '20261',
            'sekolah_id' => 'sek-1',
        ]);

        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'nama' => '12 TSM',
        ]);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'p-1',
            'rombongan_belajar_id' => 'r-1',
            'nama_mata_pelajaran' => 'Matematika',
        ]);

        DB::table('peserta_didik')->insert([
            'peserta_didik_id' => 'pd-1',
            'nama' => 'Budi Santoso',
            'nisn' => '0012345678',
        ]);

        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => 'ar-1',
            'rombongan_belajar_id' => 'r-1',
            'peserta_didik_id' => 'pd-1',
        ]);

        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => 'na-1',
            'pembelajaran_id' => 'p-1',
            'anggota_rombel_id' => 'ar-1',
            'kompetensi_id' => 4,
            'nilai' => 88,
        ]);

        return [
            'admin' => User::findOrFail('adm-1'),
            'guru' => User::findOrFail('gru-1'),
        ];
    }

    public function test_non_admin_is_denied_access(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['guru'], 'sanctum');

        $this->getJson('/api/audit-log/logs')->assertStatus(403);
        $this->getJson('/api/audit-log/snapshots')->assertStatus(403);
    }

    public function test_snapshot_detects_changed_scores_and_records_audit_log(): void
    {
        $users = $this->setupSchema();
        $this->actingAs($users['admin'], 'sanctum');

        app(DapodikSnapshotService::class)->recordBatch(
            'sek-1',
            '20261',
            'r-1',
            'p-1',
            'eval-1',
            [['nilai_id' => 'na-1', 'anggota_rombel_id' => 'ar-1', 'nilai_kognitif_angka' => 80]],
            'admin@test.sch.id',
        );

        AuditLogService::record(
            'kirim_nilai',
            'kirim_nilai_dapodik',
            'Kirim nilai kelas 12 TSM',
            ['nilai_success' => 1],
            'sek-1',
            $users['admin'],
        );

        $summaryRes = $this->getJson('/api/audit-log/snapshots?semester_id=20261');
        $summaryRes->assertStatus(200);
        $summaryRes->assertJsonPath('data.0.nama_rombel', '12 TSM');
        $summaryRes->assertJsonPath('data.0.jumlah_berubah', 1);

        $diffRes = $this->getJson('/api/audit-log/snapshots/r-1?semester_id=20261');
        $diffRes->assertStatus(200);
        $diffRes->assertJsonPath('data.0.nama_siswa', 'Budi Santoso');
        $diffRes->assertJsonPath('data.0.nilai_lama', 80);
        $diffRes->assertJsonPath('data.0.nilai_baru', 88);

        $logRes = $this->getJson('/api/audit-log/logs?category=kirim_nilai&search=12%20tsm');
        $logRes->assertStatus(200);
        $logRes->assertJsonPath('total', 1);
        $logRes->assertJsonPath('data.0.action', 'kirim_nilai_dapodik');
    }
}
