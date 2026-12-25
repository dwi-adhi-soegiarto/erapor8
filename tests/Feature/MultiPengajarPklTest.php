<?php

namespace Tests\Feature;

use App\Models\Pembelajaran;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MultiPengajarPklTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('mata_pelajaran_id');
            $table->string('guru_id');
            $table->string('guru_pengajar_id')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function test_pengajar_pkl_table_exists_via_migration(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('pengajar_pkl'));
        $this->assertTrue(Schema::hasColumns('pengajar_pkl', ['pembelajaran_id', 'guru_id']));
    }

    public function test_scope_pkl_untuk_guru_includes_dapodik_pengajar_and_pengajar_tambahan(): void
    {
        $migration = require database_path('migrations/2026_12_19_000000_create_pengajar_pkl_table.php');
        $migration->up();

        DB::table('guru')->insert([
            ['guru_id' => 'g-dapodik', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Dapodik'],
            ['guru_id' => 'g-pengajar', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Pengajar'],
            ['guru_id' => 'g-extra', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Tambahan'],
            ['guru_id' => 'g-other', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Lain'],
        ]);

        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-12',
            'mata_pelajaran_id' => '800001000',
            'guru_id' => 'g-dapodik',
            'guru_pengajar_id' => 'g-pengajar',
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);

        DB::table('pengajar_pkl')->insert([
            'pembelajaran_id' => 'pb-pkl-1',
            'guru_id' => 'g-extra',
        ]);

        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-dapodik', 'sek-1', '20261')->count());
        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-pengajar', 'sek-1', '20261')->count());
        $this->assertSame(1, Pembelajaran::pklUntukGuru('g-extra', 'sek-1', '20261')->count());
        $this->assertSame(0, Pembelajaran::pklUntukGuru('g-other', 'sek-1', '20261')->count());
    }
}
