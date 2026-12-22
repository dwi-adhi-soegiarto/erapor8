<?php

namespace Tests\Feature;

use App\Services\LegerAkhirService;
use App\Services\RekapEligibleService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use ReflectionClass;
use Tests\TestCase;

class RekapEligibleLegerRefactorTest extends TestCase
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

        $this->createTestSchema();
    }

    private function createTestSchema(): void
    {
        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->uuid('peserta_didik_id')->primary();
            $table->uuid('sekolah_id');
            $table->string('nama');
            $table->string('no_induk')->nullable();
            $table->string('nisn')->nullable();
            $table->integer('agama_id')->nullable();
            $table->string('photo')->nullable();
            $table->softDeletes();
        });

        Schema::create('ref_kurikulum', function (Blueprint $table) {
            $table->integer('kurikulum_id')->primary();
            $table->string('nama_kurikulum');
        });

        Schema::create('ref_semester', function (Blueprint $table) {
            $table->string('semester_id', 5)->primary();
            $table->string('nama');
            $table->integer('semester');
            $table->integer('tahun_ajaran_id');
        });

        Schema::create('ref_kelompok', function (Blueprint $table) {
            $table->integer('kelompok_id')->primary();
            $table->string('nama_kelompok');
        });

        Schema::create('ref_agama', function (Blueprint $table) {
            $table->integer('agama_id')->primary();
            $table->string('nama');
        });

        Schema::create('ref_mata_pelajaran', function (Blueprint $table) {
            $table->integer('mata_pelajaran_id')->primary();
            $table->string('nama');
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
            $table->integer('kurikulum_id');
            $table->uuid('jurusan_sp_id')->nullable();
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

        Schema::create('transkrip_nilai_manual', function (Blueprint $table) {
            $table->uuid('transkrip_nilai_manual_id')->primary();
            $table->uuid('sekolah_id');
            $table->uuid('peserta_didik_id');
            $table->integer('mata_pelajaran_id');
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->smallInteger('tingkat');
            $table->smallInteger('semester');
            $table->decimal('nilai', 5, 2);
            $table->timestamps();
            $table->unique(['peserta_didik_id', 'mata_pelajaran_id', 'tingkat', 'semester'], 'transkrip_manual_unik');
        });

        // SQLite aliases ref.* tables via ATTACH ':memory:' AS ref
        DB::statement("ATTACH DATABASE ':memory:' AS ref");
        DB::statement('CREATE TABLE ref.kurikulum AS SELECT * FROM ref_kurikulum WHERE 0');
        DB::statement('CREATE TABLE ref.semester AS SELECT * FROM ref_semester WHERE 0');
        DB::statement('CREATE TABLE ref.kelompok AS SELECT * FROM ref_kelompok WHERE 0');
        DB::statement('CREATE TABLE ref.agama AS SELECT * FROM ref_agama WHERE 0');
        DB::statement('CREATE TABLE ref.mata_pelajaran AS SELECT * FROM ref_mata_pelajaran WHERE 0');
    }

    public function test_rekap_eligible_service_depends_on_leger_akhir_service_not_transkrip_nilai(): void
    {
        $ctor = (new ReflectionClass(RekapEligibleService::class))->getConstructor();
        $params = $ctor?->getParameters() ?? [];

        $this->assertCount(1, $params);
        $this->assertSame(LegerAkhirService::class, $params[0]->getType()?->getName());
        $this->assertFileDoesNotExist(app_path('Services/TranskripNilai.php'));
    }

    public function test_untuk_siswa_separates_electives_merges_renamed_electives_and_applies_manual_overrides(): void
    {
        $sekolahId = (string) Str::uuid();
        $pdId = (string) Str::uuid();
        $jurusanId = (string) Str::uuid();

        DB::table('ref.kurikulum')->insert(['kurikulum_id' => 1, 'nama_kurikulum' => 'Kurikulum Merdeka']);
        DB::table('ref.kelompok')->insert([
            ['kelompok_id' => 1, 'nama_kelompok' => 'Umum'],
            ['kelompok_id' => 3, 'nama_kelompok' => 'Pilihan'],
        ]);
        DB::table('ref.semester')->insert([
            ['semester_id' => '20231', 'nama' => '2023/2024 Ganjil', 'semester' => 1, 'tahun_ajaran_id' => 2023],
            ['semester_id' => '20241', 'nama' => '2024/2025 Ganjil', 'semester' => 1, 'tahun_ajaran_id' => 2024],
            ['semester_id' => '20242', 'nama' => '2024/2025 Genap', 'semester' => 2, 'tahun_ajaran_id' => 2024],
        ]);
        DB::table('jurusan_sp')->insert(['jurusan_sp_id' => $jurusanId, 'nama_jurusan_sp' => 'AKL']);
        DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdId,
            'sekolah_id' => $sekolahId,
            'nama' => 'ADE FINA',
            'no_induk' => '1001',
            'nisn' => '0012345678',
            'agama_id' => 1,
        ]);

        // Rombel reguler kelas 10 smt 1 (Informatika reguler, mapel id 401001000)
        $r10 = (string) Str::uuid();
        $a10 = (string) Str::uuid();
        $pInf = (string) Str::uuid();
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $r10, 'sekolah_id' => $sekolahId, 'semester_id' => '20231',
            'tingkat' => 10, 'jenis_rombel' => 1, 'kurikulum_id' => 1, 'jurusan_sp_id' => $jurusanId, 'nama' => '10 AKL',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $a10, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r10,
            'peserta_didik_id' => $pdId, 'semester_id' => '20231',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pInf, 'rombongan_belajar_id' => $r10, 'mata_pelajaran_id' => 401001000,
            'nama_mata_pelajaran' => 'Informatika', 'kelompok_id' => 1, 'no_urut' => 1,
        ]);
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $a10,
            'pembelajaran_id' => $pInf, 'kompetensi_id' => 4, 'nilai' => 80,
        ]);

        // Rombel mapel pilihan kelas 11 smt 1 ("Program Pengolah Angka", induk mapel id sama 401001000)
        $r11a = (string) Str::uuid();
        $a11a = (string) Str::uuid();
        $pOpt1 = (string) Str::uuid();
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $r11a, 'sekolah_id' => $sekolahId, 'semester_id' => '20241',
            'tingkat' => 11, 'jenis_rombel' => 16, 'kurikulum_id' => 1, 'jurusan_sp_id' => $jurusanId, 'nama' => 'Mapil 11-1',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $a11a, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r11a,
            'peserta_didik_id' => $pdId, 'semester_id' => '20241',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pOpt1, 'rombongan_belajar_id' => $r11a, 'mata_pelajaran_id' => 401001000,
            'nama_mata_pelajaran' => 'Program Pengolah Angka', 'kelompok_id' => 3, 'no_urut' => 1,
        ]);
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $a11a,
            'pembelajaran_id' => $pOpt1, 'kompetensi_id' => 4, 'nilai' => 85,
        ]);

        // Rombel mapel pilihan kelas 11 smt 2 ("Aplikasi Pengolah Angka", rename dari semester sebelumnya!)
        $r11b = (string) Str::uuid();
        $a11b = (string) Str::uuid();
        $pOpt2 = (string) Str::uuid();
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $r11b, 'sekolah_id' => $sekolahId, 'semester_id' => '20242',
            'tingkat' => 11, 'jenis_rombel' => 16, 'kurikulum_id' => 1, 'jurusan_sp_id' => $jurusanId, 'nama' => 'Mapil 11-2',
        ]);
        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $a11b, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r11b,
            'peserta_didik_id' => $pdId, 'semester_id' => '20242',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pOpt2, 'rombongan_belajar_id' => $r11b, 'mata_pelajaran_id' => 401001000,
            'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka', 'kelompok_id' => 3, 'no_urut' => 1,
        ]);
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $a11b,
            'pembelajaran_id' => $pOpt2, 'kompetensi_id' => 4, 'nilai' => 95,
        ]);

        // Override manual untuk siswa pindahan pada Informatika 10-2
        DB::table('transkrip_nilai_manual')->insert([
            'transkrip_nilai_manual_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'peserta_didik_id' => $pdId,
            'mata_pelajaran_id' => 401001000,
            'nama_mata_pelajaran' => 'Informatika',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'tingkat' => 10,
            'semester' => 2,
            'nilai' => 88,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(LegerAkhirService::class);
        $data = $service->untukSiswa([$pdId], $sekolahId);

        $this->assertArrayHasKey($pdId, $data);
        $mapel = $data[$pdId]['mapel'];

        // Harus terpisah jadi 2 baris: Informatika (reguler) & Pengolah Angka (pilihan hasil merge rename)
        $this->assertCount(2, $mapel);

        $inf = collect($mapel)->firstWhere('nama', 'Informatika');
        $this->assertNotNull($inf);
        $this->assertSame(401001000, $inf['mata_pelajaran_id']);
        $this->assertSame(80.0, $inf['rapor']['10-1']);
        $this->assertSame(88.0, $inf['manual']['10-2']);
        $this->assertSame(88.0, $inf['nilai']['10-2']);
        $this->assertArrayNotHasKey('11-1', $inf['nilai']);

        $pilihan = collect($mapel)->first(fn ($m) => $m['nama'] !== 'Informatika');
        $this->assertNotNull($pilihan);
        $this->assertSame(401001000, $pilihan['mata_pelajaran_id']);
        $this->assertSame(85.0, $pilihan['nilai']['11-1']);
        $this->assertSame(95.0, $pilihan['nilai']['11-2']);

        // Uji simpanIsian: tambah nilai manual baru & hapus saat dikosongkan
        $resSave = $service->simpanIsian($sekolahId, $pdId, [
            ['mata_pelajaran_id' => 401001000, 'kunci' => '10-1', 'nilai' => 91.5],
        ]);
        $this->assertSame(['disimpan' => 1, 'dihapus' => 0, 'dilewati' => 0], $resSave);

        $resDel = $service->simpanIsian($sekolahId, $pdId, [
            ['mata_pelajaran_id' => 401001000, 'kunci' => '10-1', 'nilai' => null],
        ]);
        $this->assertSame(['disimpan' => 0, 'dihapus' => 1, 'dilewati' => 0], $resDel);
    }

    public function test_pkl_uses_nilai_akhir_first_falls_back_to_nilai_pkl_and_flags_ungenerated(): void
    {
        $sekolahId = (string) Str::uuid();
        $jurusanId = (string) Str::uuid();
        $pdFallback = (string) Str::uuid();
        $pdGenerated = (string) Str::uuid();

        DB::table('ref.kurikulum')->insert(['kurikulum_id' => 1, 'nama_kurikulum' => 'Kurikulum Merdeka']);
        DB::table('ref.kelompok')->insert(['kelompok_id' => 2, 'nama_kelompok' => 'Kejuruan']);
        DB::table('ref.semester')->insert([
            'semester_id' => '20261', 'nama' => '2026/2027 Ganjil', 'semester' => 1, 'tahun_ajaran_id' => 2026,
        ]);
        DB::table('jurusan_sp')->insert(['jurusan_sp_id' => $jurusanId, 'nama_jurusan_sp' => 'AKL']);

        DB::table('peserta_didik')->insert([
            ['peserta_didik_id' => $pdFallback, 'sekolah_id' => $sekolahId, 'nama' => 'SISWA A', 'no_induk' => '1', 'nisn' => '001', 'agama_id' => 1],
            ['peserta_didik_id' => $pdGenerated, 'sekolah_id' => $sekolahId, 'nama' => 'SISWA B', 'no_induk' => '2', 'nisn' => '002', 'agama_id' => 1],
        ]);

        $r12 = (string) Str::uuid();
        $aFallback = (string) Str::uuid();
        $aGenerated = (string) Str::uuid();
        $pPkl = (string) Str::uuid();
        $pklId = (string) Str::uuid();

        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => $r12, 'sekolah_id' => $sekolahId, 'semester_id' => '20261',
            'tingkat' => 12, 'jenis_rombel' => 1, 'kurikulum_id' => 1, 'jurusan_sp_id' => $jurusanId, 'nama' => '12 AKL',
        ]);
        DB::table('anggota_rombel')->insert([
            ['anggota_rombel_id' => $aFallback, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r12, 'peserta_didik_id' => $pdFallback, 'semester_id' => '20261'],
            ['anggota_rombel_id' => $aGenerated, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r12, 'peserta_didik_id' => $pdGenerated, 'semester_id' => '20261'],
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pPkl, 'rombongan_belajar_id' => $r12, 'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan', 'kelompok_id' => 2, 'no_urut' => 1,
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => $pklId, 'sekolah_id' => $sekolahId, 'rombongan_belajar_id' => $r12, 'semester_id' => '20261',
        ]);
        DB::table('nilai_pkl')->insert([
            ['nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pdFallback, 'pkl_id' => $pklId, 'nilai' => 84],
            ['nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pdFallback, 'pkl_id' => $pklId, 'nilai' => 90],
            ['nilai_pkl_id' => (string) Str::uuid(), 'peserta_didik_id' => $pdGenerated, 'pkl_id' => $pklId, 'nilai' => 70],
        ]);
        // Hanya Siswa B yang sudah digenerate ke nilai_akhir
        DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(), 'anggota_rombel_id' => $aGenerated,
            'pembelajaran_id' => $pPkl, 'kompetensi_id' => 4, 'nilai' => 92,
        ]);

        $leger = app(LegerAkhirService::class);
        $data = $leger->untukSiswa([$pdFallback, $pdGenerated], $sekolahId);

        $pklA = collect($data[$pdFallback]['mapel'])->firstWhere('mata_pelajaran_id', 800001000);
        $this->assertNotNull($pklA);
        $this->assertSame(87.0, $pklA['nilai']['12-1']);
        $this->assertArrayNotHasKey('12-1', $pklA['rapor']);
        $this->assertTrue($pklA['pkl_belum_generate']['12-1'] ?? false);

        $pklB = collect($data[$pdGenerated]['mapel'])->firstWhere('mata_pelajaran_id', 800001000);
        $this->assertNotNull($pklB);
        $this->assertSame(92.0, $pklB['nilai']['12-1']);
        $this->assertSame(92.0, $pklB['rapor']['12-1']);
        $this->assertFalse($pklB['pkl_belum_generate']['12-1'] ?? false);
    }
}
