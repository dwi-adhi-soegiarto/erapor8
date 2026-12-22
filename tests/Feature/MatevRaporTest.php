<?php

namespace Tests\Feature;

use App\Http\Controllers\SinkronisasiController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MatevRaporTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        // Attached schemas 'dapodik' and 'ref' for SQLite so dapodik.matev_rapor and ref.mata_pelajaran work.
        DB::statement("ATTACH DATABASE ':memory:' AS dapodik");
        DB::statement("ATTACH DATABASE ':memory:' AS ref");

        Schema::create('sekolah', function (Blueprint $table) {
            $table->string('sekolah_id')->primary();
            $table->string('npsn')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('semester_id')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('
            CREATE TABLE ref.mata_pelajaran (
                mata_pelajaran_id INTEGER PRIMARY KEY,
                nama TEXT,
                created_at TEXT,
                updated_at TEXT,
                deleted_at TEXT
            )
        ');

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('rombongan_belajar_id')->nullable();
            $table->integer('mata_pelajaran_id')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->string('induk_pembelajaran_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::statement('
            CREATE TABLE dapodik.matev_rapor (
                id_evaluasi TEXT PRIMARY KEY,
                rombongan_belajar_id TEXT,
                mata_pelajaran_id INTEGER,
                pembelajaran_id TEXT,
                nm_mata_evaluasi TEXT,
                a_dari_template INTEGER,
                no_urut INTEGER,
                create_date TEXT,
                last_update TEXT,
                soft_delete INTEGER DEFAULT 0,
                last_sync TEXT,
                updater_id TEXT,
                status INTEGER DEFAULT 0
            )
        ');
    }

    public function test_returns_json_error_when_rombel_not_found(): void
    {
        $request = Request::create('/sinkronisasi/matev-rapor', 'POST', [
            'rombongan_belajar_id' => '00000000-0000-0000-0000-000000000000',
            'nama_kelas' => 'X TEST',
        ]);
        $this->app->instance('request', $request);

        $controller = new SinkronisasiController();
        $response = $controller->matev_rapor();

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertSame('error', $payload['color']);
        $this->assertSame('Gagal!', $payload['title']);
        $this->assertStringContainsString('tidak ditemukan', $payload['text']);
    }

    public function test_falls_back_to_local_generation_when_dapodik_unreachable_and_mapel_null(): void
    {
        DB::table('sekolah')->insert([
            'sekolah_id' => 'sek-1',
            'npsn' => '12345678',
            'nama' => 'SMK Test',
        ]);
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'rombel-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'nama' => 'X TKR 1',
        ]);
        // mata_pelajaran_id 999999 has no row in mata_pelajaran table -> null relation
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-1',
            'rombongan_belajar_id' => 'rombel-1',
            'mata_pelajaran_id' => 999999,
            'nama_mata_pelajaran' => 'Mapel Fallback',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'induk_pembelajaran_id' => null,
        ]);

        $request = Request::create('/sinkronisasi/matev-rapor', 'POST', [
            'rombongan_belajar_id' => 'rombel-1',
            'nama_kelas' => 'X TKR 1',
        ]);
        $this->app->instance('request', $request);

        $controller = new SinkronisasiController();
        $response = $controller->matev_rapor();

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertSame('success', $payload['color'], $payload['text'] ?? 'no text');
        $this->assertSame('Berhasil!', $payload['title']);
        $this->assertStringContainsString('1 Mata Evaluasi', $payload['text']);

        $row = DB::table('dapodik.matev_rapor')->where('pembelajaran_id', 'pb-1')->first();
        $this->assertNotNull($row);
        $this->assertSame('Mapel Fallback', $row->nm_mata_evaluasi);
    }
}
