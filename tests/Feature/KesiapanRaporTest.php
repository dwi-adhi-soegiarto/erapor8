<?php

namespace Tests\Feature;

use App\Services\KesiapanRaporService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class KesiapanRaporTest extends TestCase
{
    public function test_kesiapan_rapor_api_requires_authentication(): void
    {
        $this->getJson('/api/kesiapan-rapor')->assertStatus(401);
        $this->getJson('/api/kesiapan-rapor/detail')->assertStatus(401);
        $this->getJson('/api/kesiapan-rapor/walas')->assertStatus(401);
    }

    public function test_service_detects_ready_vs_incomplete_rombels_and_ungenerated_pkl(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('guru', function (Blueprint $table) {
            $table->uuid('guru_id')->primary();
            $table->string('nama');
            $table->softDeletes();
        });
        Schema::create('jurusan_sp', function (Blueprint $table) {
            $table->uuid('jurusan_sp_id')->primary();
            $table->string('nama_jurusan_sp');
        });
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->uuid('rombongan_belajar_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('semester_id', 5);
            $table->integer('tingkat');
            $table->integer('jenis_rombel');
            $table->uuid('jurusan_sp_id')->nullable();
            $table->uuid('guru_id')->nullable();
            $table->string('nama');
            $table->softDeletes();
        });
        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->uuid('anggota_rombel_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rombongan_belajar_id');
            $table->uuid('peserta_didik_id');
            $table->string('semester_id', 5);
            $table->softDeletes();
        });
        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->uuid('pembelajaran_id')->primary();
            $table->uuid('rombongan_belajar_id');
            $table->integer('mata_pelajaran_id');
            $table->string('nama_mata_pelajaran');
            $table->uuid('guru_id')->nullable();
            $table->uuid('guru_pengajar_id')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->uuid('induk_pembelajaran_id')->nullable();
            $table->softDeletes();
        });
        Schema::create('nilai_akhir', function (Blueprint $table) {
            $table->uuid('nilai_akhir_id')->primary();
            $table->uuid('anggota_rombel_id');
            $table->uuid('pembelajaran_id');
            $table->integer('kompetensi_id');
            $table->decimal('nilai', 5, 2);
            $table->softDeletes();
        });
        Schema::create('deskripsi_mata_pelajaran', function (Blueprint $table) {
            $table->uuid('deskripsi_mata_pelajaran_id')->primary();
            $table->uuid('anggota_rombel_id');
            $table->uuid('pembelajaran_id');
            $table->text('deskripsi_pengetahuan')->nullable();
            $table->softDeletes();
        });
        Schema::create('catatan_wali', function (Blueprint $table) {
            $table->uuid('catatan_wali_id')->primary();
            $table->uuid('anggota_rombel_id');
            $table->text('uraian_deskripsi')->nullable();
            $table->softDeletes();
        });
        Schema::create('absensi', function (Blueprint $table) {
            $table->uuid('absensi_id')->primary();
            $table->uuid('anggota_rombel_id');
            $table->integer('sakit')->nullable();
            $table->integer('izin')->nullable();
            $table->integer('alpa')->nullable();
            $table->softDeletes();
        });
        Schema::create('praktik_kerja_lapangan', function (Blueprint $table) {
            $table->uuid('pkl_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('rombongan_belajar_id');
            $table->string('semester_id', 5);
        });
        Schema::create('nilai_pkl', function (Blueprint $table) {
            $table->uuid('nilai_pkl_id')->primary();
            $table->uuid('peserta_didik_id');
            $table->uuid('pkl_id');
            $table->decimal('nilai', 5, 2);
        });

        $sekolahId = (string) Str::uuid();
        $guruWalas = (string) Str::uuid();
        $guruMapel = (string) Str::uuid();
        $jurusanId = (string) Str::uuid();
        DB::table('guru')->insert([
            ['guru_id' => $guruWalas, 'nama' => 'BU SITI'],
            ['guru_id' => $guruMapel, 'nama' => 'PAK BUDI'],
        ]);
        DB::table('jurusan_sp')->insert(['jurusan_sp_id' => $jurusanId, 'nama_jurusan_sp' => 'AKL']);

        // Rombel 1: Siap cetak (1 siswa, 1 mapel, ada nilai + deskripsi + catatan + absensi, PKL generated)
        $rReady = (string) Str::uuid();
        $pd1 = (string) Str::uuid();
        $ar1 = (string) Str::uuid();
        $p1 = (string) Str::uuid();
        $p1Pkl = (string) Str::uuid();
        $pkl1 = (string) Str::uuid();
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $rReady, 'sekolah_id' => $sekolahId, 'semester_id' => '20261',
            'tingkat' => 12, 'jenis_rombel' => 1, 'jurusan_sp_id' => $jurusanId, 'guru_id' => $guruWalas, 'nama' => '12 AKL 1',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $ar1, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $rReady,
            'peserta_didik_id' => $pd1, 'semester_id' => '20261',
        ]);
        DB::table('pembelajaran')->insert([
            ['pembelajaran_id' => $p1, 'rombongan_belajar_id' => $rReady, 'mata_pelajaran_id' => 1001, 'nama_mata_pelajaran' => 'Matematika', 'guru_id' => $guruMapel, 'kelompok_id' => 1, 'no_urut' => 1],
            ['pembelajaran_id' => $p1Pkl, 'rombongan_belajar_id' => $rReady, 'mata_pelajaran_id' => 800001000, 'nama_mata_pelajaran' => 'PKL', 'guru_id' => $guruWalas, 'kelompok_id' => 2, 'no_urut' => 2],
        ]);
        DB::table('nilai_akhir')->insert([
            ['nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'pembelajaran_id' => $p1, 'kompetensi_id' => 4, 'nilai' => 85],
            ['nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'pembelajaran_id' => $p1Pkl, 'kompetensi_id' => 4, 'nilai' => 90],
        ]);
        DB::table('deskripsi_mata_pelajaran')->insert([
            ['deskripsi_mata_pelajaran_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'pembelajaran_id' => $p1, 'deskripsi_pengetahuan' => 'Baik'],
            ['deskripsi_mata_pelajaran_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'pembelajaran_id' => $p1Pkl, 'deskripsi_pengetahuan' => 'Sangat baik'],
        ]);
        DB::table('catatan_wali')->insert([
            'catatan_wali_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'uraian_deskripsi' => 'Pertahankan prestasi',
        ]);
        DB::table('absensi')->insert([
            'absensi_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar1, 'sakit' => 0, 'izin' => 1, 'alpa' => 0,
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => $pkl1, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $rReady, 'semester_id' => '20261',
        ]);
        DB::table('nilai_pkl')->insert([
            'nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pd1, 'pkl_id' => $pkl1, 'nilai' => 90,
        ]);

        // Rombel 2: Belum siap (PKL belum digenerate, catatan & absensi kosong)
        $rPending = (string) Str::uuid();
        $pd2 = (string) Str::uuid();
        $ar2 = (string) Str::uuid();
        $p2 = (string) Str::uuid();
        $pkl2 = (string) Str::uuid();
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $rPending, 'sekolah_id' => $sekolahId, 'semester_id' => '20261',
            'tingkat' => 12, 'jenis_rombel' => 1, 'jurusan_sp_id' => $jurusanId, 'guru_id' => $guruMapel, 'nama' => '12 AKL 2',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $ar2, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $rPending,
            'peserta_didik_id' => $pd2, 'semester_id' => '20261',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $p2, 'rombongan_belajar_id' => $rPending, 'mata_pelajaran_id' => 1001, 'nama_mata_pelajaran' => 'Matematika', 'guru_id' => $guruMapel, 'kelompok_id' => 1, 'no_urut' => 1,
        ]);
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar2, 'pembelajaran_id' => $p2, 'kompetensi_id' => 4, 'nilai' => 80,
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => $pkl2, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $rPending, 'semester_id' => '20261',
        ]);
        DB::table('nilai_pkl')->insert([
            'nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pd2, 'pkl_id' => $pkl2, 'nilai' => 88,
        ]);

        $service = app(KesiapanRaporService::class);
        $summary = $service->ringkasanSekolah($sekolahId, '20261');

        $this->assertSame(2, $summary['ringkasan']['total_rombel']);
        $this->assertSame(1, $summary['ringkasan']['siap_cetak']);
        $this->assertSame(1, $summary['ringkasan']['belum_siap']);
        $this->assertSame(1, $summary['ringkasan']['rombel_pkl_belum_generate']);

        $readyRow = collect($summary['rombel'])->firstWhere('rombongan_belajar_id', $rReady);
        $pendingRow = collect($summary['rombel'])->firstWhere('rombongan_belajar_id', $rPending);

        $this->assertTrue($readyRow['siap_cetak']);
        $this->assertSame(0, $readyRow['pkl_belum_generate']);

        $this->assertFalse($pendingRow['siap_cetak']);
        $this->assertSame(1, $pendingRow['pkl_belum_generate']);
        $this->assertSame(0, $pendingRow['catatan_wali']['terisi']);
        $this->assertSame(0, $pendingRow['absensi']['terisi']);

        // Simulasi nilai_akhir lintas rombel yang memakai pembelajaran_id milik Rombel 1
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $ar2, 'pembelajaran_id' => $p1, 'kompetensi_id' => 4, 'nilai' => 77,
        ]);

        // Detail Rombel 1 tetap harus 1/1 (tidak ikut menghitung ar2 dari Rombel 2)
        $detailR1 = $service->detailRombel($sekolahId, $rReady);
        $mapel1 = collect($detailR1['mapel'])->firstWhere('pembelajaran_id', $p1);
        $this->assertSame(1, $mapel1['nilai_terisi']);
        $this->assertSame(1, $mapel1['deskripsi_terisi']);

        // Simulasi siswa Rombel 2 punya nilai_pkl yang nyasar ke pkl milik Rombel 1
        $pdNyasar = (string) Str::uuid();
        DB::table('nilai_pkl')->insert([
            'nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pdNyasar, 'pkl_id' => $pkl1, 'nilai' => 85,
        ]);

        $summaryAfterCrossRombel = $service->ringkasanSekolah($sekolahId, '20261');
        $r1After = collect($summaryAfterCrossRombel['rombel'])->firstWhere('rombongan_belajar_id', $rReady);
        $r2After = collect($summaryAfterCrossRombel['rombel'])->firstWhere('rombongan_belajar_id', $rPending);
        $this->assertSame(0, $r1After['pkl_belum_generate']);
        $this->assertSame(1, $r2After['nilai_akhir']['terisi']);

        // Walas filter hanya mengembalikan rombel miliknya
        $walasOnly = $service->untukWalas($sekolahId, '20261', $guruWalas);
        $this->assertCount(1, $walasOnly['rombel']);
        $this->assertSame('12 AKL 1', $walasOnly['rombel'][0]['nama']);
    }
}
