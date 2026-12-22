<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BackwardKirimNilaiTest extends TestCase
{
    private function setupInMemorySchema(): User
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        DB::statement("ATTACH DATABASE ':memory:' AS ref");
        DB::statement("ATTACH DATABASE ':memory:' AS dapodik");

        DB::statement('CREATE TABLE users (user_id TEXT PRIMARY KEY, name TEXT, email TEXT, sekolah_id TEXT, password TEXT)');
        DB::statement('CREATE TABLE sekolah (sekolah_id TEXT PRIMARY KEY, nama TEXT, npsn TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, key TEXT, value TEXT, sekolah_id TEXT)');
        DB::statement('CREATE TABLE ref.semester (semester_id TEXT PRIMARY KEY, tahun_ajaran_id TEXT, nama TEXT, semester INTEGER, periode_aktif INTEGER, tanggal_mulai TEXT, tanggal_selesai TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE rombongan_belajar (rombongan_belajar_id TEXT PRIMARY KEY, sekolah_id TEXT, semester_id TEXT, guru_id TEXT, jenis_rombel INTEGER, nama TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE pembelajaran (pembelajaran_id TEXT PRIMARY KEY, rombongan_belajar_id TEXT, nama_mata_pelajaran TEXT, kelompok_id TEXT, no_urut INTEGER, induk_pembelajaran_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE dapodik.matev_rapor (id_evaluasi TEXT PRIMARY KEY, rombongan_belajar_id TEXT, mata_pelajaran_id INTEGER, pembelajaran_id TEXT, nm_mata_evaluasi TEXT, a_dari_template INTEGER, no_urut INTEGER, status INTEGER DEFAULT 0, create_date TEXT, last_update TEXT, soft_delete INTEGER DEFAULT 0, last_sync TEXT, updater_id TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE nilai_akhir (nilai_akhir_id TEXT PRIMARY KEY, pembelajaran_id TEXT, anggota_rombel_id TEXT, kompetensi_id INTEGER, nilai INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE deskripsi_mata_pelajaran (deskripsi_mata_pelajaran_id TEXT PRIMARY KEY, pembelajaran_id TEXT, anggota_rombel_id TEXT, deskripsi_pengetahuan TEXT, deskripsi_keterampilan TEXT, deleted_at TEXT)');

        DB::table('sekolah')->insert([
            'sekolah_id' => 'sek-1',
            'nama' => 'SMK Negeri 1 Test',
            'npsn' => '20500001',
        ]);

        DB::table('users')->insert([
            'user_id' => 'usr-1',
            'name' => 'Admin Test',
            'email' => 'admin@test.sch.id',
            'sekolah_id' => 'sek-1',
            'password' => 'secret',
        ]);

        DB::table('ref.semester')->insert([
            ['semester_id' => '20001', 'tahun_ajaran_id' => '2000', 'nama' => '2000/2001 Ganjil', 'semester' => 1, 'periode_aktif' => 0],
            ['semester_id' => '20252', 'tahun_ajaran_id' => '2025', 'nama' => '2025/2026 Genap', 'semester' => 2, 'periode_aktif' => 0],
            ['semester_id' => '20261', 'tahun_ajaran_id' => '2026', 'nama' => '2026/2027 Ganjil', 'semester' => 1, 'periode_aktif' => 1],
        ]);

        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'rombel-20252',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20252',
            'guru_id' => 'guru-1',
            'jenis_rombel' => 1,
            'nama' => 'XII RPL 1',
        ]);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pemb-20252',
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => '1',
            'no_urut' => 1,
            'induk_pembelajaran_id' => null,
        ]);

        DB::table('dapodik.matev_rapor')->insert([
            'id_evaluasi' => 'eval-1',
            'rombongan_belajar_id' => 'rombel-20252',
            'mata_pelajaran_id' => 300110000,
            'pembelajaran_id' => 'pemb-20252',
            'nm_mata_evaluasi' => 'Matematika',
            'a_dari_template' => 0,
            'no_urut' => 1,
            'status' => 0,
            'soft_delete' => 0,
        ]);

        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => 'nilai-1',
            'pembelajaran_id' => 'pemb-20252',
            'anggota_rombel_id' => 'ang-1',
            'kompetensi_id' => 4,
            'nilai' => 88,
        ]);

        return User::findOrFail('usr-1');
    }

    public function test_nilai_dapodik_returns_filtered_semesters_with_counts(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        $response = $this->getJson('/api/sinkronisasi/nilai-dapodik?sekolah_id=sek-1&npsn=20500001&semester_id=20261');

        $response->assertStatus(200);
        $response->assertJsonPath('active_semester_id', '20261');

        $semesters = collect($response->json('semesters'));
        $ids = $semesters->pluck('semester_id')->all();

        $this->assertContains('20261', $ids);
        $this->assertContains('20252', $ids);
        $this->assertNotContains('20001', $ids);

        $sem20252 = $semesters->firstWhere('semester_id', '20252');
        $this->assertSame(1, (int) ($sem20252['rombel_count'] ?? -1));
        $this->assertSame(1, (int) ($sem20252['matev_count'] ?? -1));

        $sem20261 = $semesters->firstWhere('semester_id', '20261');
        $this->assertSame(0, (int) ($sem20261['rombel_count'] ?? -1));
    }

    public function test_endpoints_reject_invalid_semester_id_format(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        $this->getJson('/api/sinkronisasi/rombongan-belajar?sekolah_id=sek-1&semester_id=abc&per_page=10&sortby=nama&sortbydesc=ASC')
            ->assertStatus(422);

        $this->getJson('/api/sinkronisasi/get-matev-rapor?sekolah_id=sek-1&semester_id=2025&per_page=10&sortby=mata_pelajaran_id&sortbydesc=ASC')
            ->assertStatus(422);

        $this->postJson('/api/sinkronisasi/kirim-nilai', [
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_kelas' => 'XII RPL 1',
            'npsn' => '20500001',
            'semester_id' => 'invalid',
            'url_dapodik' => 'http://localhost:5774',
            'token_dapodik' => 'tok-1',
        ])->assertStatus(422);
    }

    public function test_kirim_nilai_preflight_fails_when_rombel_missing_in_dapodik(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        Http::fake([
            'http://localhost:5774/WebService/getRombonganBelajar*' => Http::response([
                'results' => 0,
                'rows' => [],
            ], 200),
        ]);

        $response = $this->postJson('/api/sinkronisasi/kirim-nilai', [
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_kelas' => 'XII RPL 1',
            'npsn' => '20500001',
            'semester_id' => '20252',
            'url_dapodik' => 'http://localhost:5774',
            'token_dapodik' => 'tok-1',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('color', 'error');

        Http::assertNotSent(function (Request $request) {
            return str_contains($request->url(), 'postMatevRapor') || str_contains($request->url(), 'postNilai');
        });
    }

    public function test_kirim_nilai_catches_matev_and_nilai_failures_honestly(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        Http::fake([
            'http://localhost:5774/WebService/getRombonganBelajar*' => Http::response([
                'results' => 1,
                'rows' => [['rombongan_belajar_id' => 'rombel-20252', 'nama' => 'XII RPL 1']],
            ], 200),
            'http://localhost:5774/WebService/postMatevRapor*' => Http::response([
                'success' => false,
                'message' => 'Semester terkunci di Dapodik',
            ], 200),
        ]);

        $response = $this->postJson('/api/sinkronisasi/kirim-nilai', [
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_kelas' => 'XII RPL 1',
            'npsn' => '20500001',
            'semester_id' => '20252',
            'url_dapodik' => 'http://localhost:5774',
            'token_dapodik' => 'tok-1',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('color', 'error')
            ->assertJsonPath('matev_success', 0)
            ->assertJsonPath('matev_failed', 1);

        $status = DB::table('dapodik.matev_rapor')->where('id_evaluasi', 'eval-1')->value('status');
        $this->assertSame(0, (int) $status);
    }

    public function test_kirim_nilai_sends_multiple_scores_via_adaptive_pool(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        for ($i = 2; $i <= 12; $i++) {
            DB::table('nilai_akhir')->insert([
                'nilai_akhir_id' => "nilai-{$i}",
                'pembelajaran_id' => 'pemb-20252',
                'anggota_rombel_id' => "ang-{$i}",
                'kompetensi_id' => 4,
                'nilai' => 80 + ($i % 15),
            ]);
        }

        Http::fake([
            'http://localhost:5774/WebService/getRombonganBelajar*' => Http::response([
                'results' => 1,
                'rows' => [['rombongan_belajar_id' => 'rombel-20252', 'nama' => 'XII RPL 1']],
            ], 200),
            'http://localhost:5774/WebService/postMatevRapor*' => Http::response(['success' => true], 200),
            'http://localhost:5774/WebService/postNilai*' => Http::response(['success' => true], 200),
        ]);

        $response = $this->postJson('/api/sinkronisasi/kirim-nilai', [
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_kelas' => 'XII RPL 1',
            'npsn' => '20500001',
            'semester_id' => '20252',
            'url_dapodik' => 'http://localhost:5774',
            'token_dapodik' => 'tok-1',
            'batch_size' => 5,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('color', 'success')
            ->assertJsonPath('matev_success', 1)
            ->assertJsonPath('nilai_success', 12)
            ->assertJsonPath('nilai_failed', 0);
    }

    public function test_kirim_nilai_retries_transient_5xx_and_counts_failures_honestly(): void
    {
        $user = $this->setupInMemorySchema();
        $this->actingAs($user, 'sanctum');

        $attempts = 0;
        Http::fake([
            'http://localhost:5774/WebService/getRombonganBelajar*' => Http::response([
                'results' => 1,
                'rows' => [['rombongan_belajar_id' => 'rombel-20252', 'nama' => 'XII RPL 1']],
            ], 200),
            'http://localhost:5774/WebService/postMatevRapor*' => Http::response(['success' => true], 200),
            'http://localhost:5774/WebService/postNilai*' => function () use (&$attempts) {
                $attempts++;
                if ($attempts === 1) {
                    return Http::response(['message' => 'Server sibuk'], 503);
                }

                return Http::response(['success' => true], 200);
            },
        ]);

        $response = $this->postJson('/api/sinkronisasi/kirim-nilai', [
            'rombongan_belajar_id' => 'rombel-20252',
            'nama_kelas' => 'XII RPL 1',
            'npsn' => '20500001',
            'semester_id' => '20252',
            'url_dapodik' => 'http://localhost:5774',
            'token_dapodik' => 'tok-1',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('color', 'success')
            ->assertJsonPath('nilai_success', 1)
            ->assertJsonPath('nilai_failed', 0);
        $this->assertSame(2, $attempts);
    }
}
