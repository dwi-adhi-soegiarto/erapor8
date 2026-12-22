<?php

namespace Tests\Feature;

use App\Exports\RekapPdssExport;
use App\Services\AuditAnomaliService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class AuditAnomaliTest extends TestCase
{
    public function test_audit_anomali_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/audit-anomali')->assertStatus(401);
        $this->postJson('/api/audit-anomali/fix', ['kategori' => 'nilai_pkl_nyasar'])->assertStatus(401);
    }

    public function test_service_detects_all_anomaly_categories_and_safely_fixes_stray_nilai_pkl(): void
    {
        $origConnection = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        try {
            $this->createMinimalSchema();

            $sekolahId = 'sek-1';
            DB::table('rombongan_belajar')->insert([
                ['rombongan_belajar_id' => 'r-12-tsm', 'sekolah_id' => $sekolahId, 'semester_id' => '20261', 'nama' => '12 TSM', 'tingkat' => 12, 'jenis_rombel' => 1, 'deleted_at' => null],
                ['rombongan_belajar_id' => 'r-12-ak', 'sekolah_id' => $sekolahId, 'semester_id' => '20261', 'nama' => '12 AK', 'tingkat' => 12, 'jenis_rombel' => 1, 'deleted_at' => null],
                ['rombongan_belajar_id' => 'r-11-ak', 'sekolah_id' => $sekolahId, 'semester_id' => '20252', 'nama' => '11 AK', 'tingkat' => 11, 'jenis_rombel' => 1, 'deleted_at' => null],
                ['rombongan_belajar_id' => 'r-11-mapil', 'sekolah_id' => $sekolahId, 'semester_id' => '20261', 'nama' => '11 AK', 'tingkat' => 11, 'jenis_rombel' => 16, 'deleted_at' => null],
            ]);

            DB::table('guru')->insert(['guru_id' => 'g-1', 'nama' => 'Guru Uji']);
            DB::table('peserta_didik')->insert([
                ['peserta_didik_id' => 'pd-valid', 'nama' => 'Siswa Valid', 'nisn' => '001', 'no_induk' => '1'],
                ['peserta_didik_id' => 'pd-nyasar', 'nama' => 'Siswa Nyasar', 'nisn' => '002', 'no_induk' => '2'],
            ]);

            DB::table('anggota_rombel')->insert([
                ['anggota_rombel_id' => 'ar-valid', 'rombongan_belajar_id' => 'r-12-tsm', 'peserta_didik_id' => 'pd-valid', 'deleted_at' => null],
                ['anggota_rombel_id' => 'ar-ak', 'rombongan_belajar_id' => 'r-12-ak', 'peserta_didik_id' => 'pd-nyasar', 'deleted_at' => null],
                ['anggota_rombel_id' => 'ar-mapil', 'rombongan_belajar_id' => 'r-11-mapil', 'peserta_didik_id' => 'pd-valid', 'deleted_at' => null],
            ]);

            DB::table('pembelajaran')->insert([
                // Mapel non-PKL tapi kode PKL
                ['pembelajaran_id' => 'p-aneh', 'rombongan_belajar_id' => 'r-11-ak', 'mata_pelajaran_id' => 800001000, 'nama_mata_pelajaran' => 'Bahasa Jawa', 'kelompok_id' => 16, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
                // Mapel rename / pindah kelompok
                ['pembelajaran_id' => 'p-old', 'rombongan_belajar_id' => 'r-11-ak', 'mata_pelajaran_id' => 300311900, 'nama_mata_pelajaran' => 'Bahasa Jawa', 'kelompok_id' => 16, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
                ['pembelajaran_id' => 'p-new', 'rombongan_belajar_id' => 'r-12-ak', 'mata_pelajaran_id' => 300311900, 'nama_mata_pelajaran' => 'Bahasa Jawa', 'kelompok_id' => 99, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
                // Duplikat pembelajaran
                ['pembelajaran_id' => 'p-dup1', 'rombongan_belajar_id' => 'r-12-tsm', 'mata_pelajaran_id' => 401000000, 'nama_mata_pelajaran' => 'Matematika', 'kelompok_id' => 16, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
                ['pembelajaran_id' => 'p-dup2', 'rombongan_belajar_id' => 'r-12-tsm', 'mata_pelajaran_id' => 401000000, 'nama_mata_pelajaran' => 'Matematika', 'kelompok_id' => 16, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
                // Mapel Pilihan (jenis_rombel = 16)
                ['pembelajaran_id' => 'p-mapil', 'rombongan_belajar_id' => 'r-11-mapil', 'mata_pelajaran_id' => 800000100, 'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka', 'kelompok_id' => 98, 'induk_pembelajaran_id' => null, 'guru_id' => 'g-1', 'deleted_at' => null],
            ]);

            DB::table('nilai_akhir')->insert([
                ['nilai_akhir_id' => 'na-zero', 'anggota_rombel_id' => 'ar-valid', 'pembelajaran_id' => 'p-dup1', 'kompetensi_id' => 4, 'nilai' => 0, 'deleted_at' => null],
                ['nilai_akhir_id' => 'na-mapil-zero', 'anggota_rombel_id' => 'ar-mapil', 'pembelajaran_id' => 'p-mapil', 'kompetensi_id' => 4, 'nilai' => 0, 'deleted_at' => null],
                // False positive lintas rombel (mis. p-new milik r-12-ak, tapi siswa di ar-valid milik r-12-tsm) harus diabaikan
                ['nilai_akhir_id' => 'na-cross-zero', 'anggota_rombel_id' => 'ar-valid', 'pembelajaran_id' => 'p-new', 'kompetensi_id' => 4, 'nilai' => 0, 'deleted_at' => null],
            ]);

            DB::table('praktik_kerja_lapangan')->insert([
                'pkl_id' => 'pkl-tsm',
                'sekolah_id' => $sekolahId,
                'guru_id' => 'g-1',
                'rombongan_belajar_id' => 'r-12-tsm',
                'semester_id' => '20261',
            ]);

            DB::table('nilai_pkl')->insert([
                ['nilai_pkl_id' => 'np-valid', 'peserta_didik_id' => 'pd-valid', 'pkl_id' => 'pkl-tsm', 'tp_id' => 'tp-1', 'nilai' => 88, 'deskripsi' => 'Baik'],
                ['nilai_pkl_id' => 'np-nyasar', 'peserta_didik_id' => 'pd-nyasar', 'pkl_id' => 'pkl-tsm', 'tp_id' => 'tp-1', 'nilai' => 90, 'deskripsi' => 'Nyasar'],
            ]);

            $service = new AuditAnomaliService();
            $scan = $service->scan($sekolahId, '20261');
            $byKode = collect($scan['kategori'])->keyBy('kode');

            $this->assertSame(1, $byKode['mapel_kode_aneh']['jumlah']);
            $this->assertSame(1, $byKode['nilai_pkl_nyasar']['jumlah']);
            $this->assertSame(1, $byKode['pkl_belum_generate']['jumlah']);
            $this->assertSame(1, $byKode['duplikat_pembelajaran_rombel']['jumlah']);
            $this->assertSame(2, $byKode['nilai_ekstrem_atau_kosong']['jumlah']);
            $this->assertSame(1, $byKode['mapel_rename_lintas_semester']['jumlah']);

            // Auto-fix harus hanya menghapus baris nyasar, bukan baris valid
            $fix = $service->fix($sekolahId, '20261', 'nilai_pkl_nyasar', [], 'admin@test.local');
            $this->assertSame(1, $fix['dihapus']);
            $this->assertSame(['np-valid'], DB::table('nilai_pkl')->pluck('nilai_pkl_id')->all());

            // Kategori non-fixable harus ditolak
            $this->expectException(\InvalidArgumentException::class);
            $service->fix($sekolahId, '20261', 'mapel_kode_aneh', [], 'admin@test.local');
        } finally {
            config(['database.default' => $origConnection]);
            DB::purge('sqlite');
        }
    }

    public function test_rekap_pdss_export_generates_3in1_sheets(): void
    {
        $hasil = [
            'jurusan' => ['nama' => 'Akuntansi'],
            'tingkat' => 12,
            'filter_rombel_nama' => null,
            'kolom' => [
                ['kunci' => '10-1', 'label' => 'Smt 1', 'keterangan' => 'Kelas X Smt 1'],
                ['kunci' => '10-2', 'label' => 'Smt 2', 'keterangan' => 'Kelas X Smt 2'],
            ],
            'pengaturan' => ['persen_kuota' => 40, 'pembulatan' => 'atas', 'wajib_lengkap' => false],
            'ringkasan' => ['total_siswa' => 1, 'kuota' => 1, 'jumlah_eligible' => 1],
            'siswa' => [
                [
                    'peringkat' => 1,
                    'nama' => 'Siswa A',
                    'nisn' => '0012345678',
                    'no_induk' => '1001',
                    'rombel' => '12 AK',
                    'status' => 'eligible',
                    'keputusan_panitia' => null,
                    'per_semester' => [
                        '10-1' => ['rata_rata' => 85.0, 'jumlah_mapel' => 1],
                        '10-2' => ['rata_rata' => 88.0, 'jumlah_mapel' => 1],
                    ],
                    'rata_rata' => 86.5,
                    'banyak_nilai' => 2,
                    'total_nilai' => 173.0,
                    'lengkap' => true,
                    'detail_mapel' => [
                        ['nama' => 'Matematika', 'nilai' => ['10-1' => 85.0, '10-2' => 88.0], 'rata_rata' => 86.5],
                    ],
                ],
            ],
        ];
        $sekolah = (object) ['nama' => 'SMK Uji'];

        $export = new RekapPdssExport($hasil, $sekolah);
        $sheets = $export->sheets();
        $this->assertCount(4, $sheets); // Ringkasan + Smt 1 + Smt 2 + Matriks

        $tmp = tempnam(sys_get_temp_dir(), 'pdss_') . '.xlsx';
        file_put_contents($tmp, Excel::raw($export, \Maatwebsite\Excel\Excel::XLSX));
        try {
            $spreadsheet = IOFactory::load($tmp);
            $this->assertSame(['Ringkasan Eligible', 'Smt 1', 'Smt 2', 'Matriks Siswa x Mapel'], $spreadsheet->getSheetNames());
            $smt1 = $spreadsheet->getSheetByName('Smt 1');
            $this->assertSame('0012345678', (string) $smt1->getCell('B5')->getValue());
            $this->assertSame('Matematika', (string) $smt1->getCell('F4')->getValue());
        } finally {
            @unlink($tmp);
        }
    }

    private function createMinimalSchema(): void
    {
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('nama');
            $table->integer('tingkat');
            $table->integer('jenis_rombel')->default(1);
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('nama');
        });
        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('nama');
            $table->string('nisn')->nullable();
            $table->string('no_induk')->nullable();
        });
        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->string('anggota_rombel_id')->primary();
            $table->string('rombongan_belajar_id');
            $table->string('peserta_didik_id');
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('rombongan_belajar_id');
            $table->integer('mata_pelajaran_id')->nullable();
            $table->string('nama_mata_pelajaran');
            $table->integer('kelompok_id')->nullable();
            $table->string('induk_pembelajaran_id')->nullable();
            $table->string('guru_id')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('nilai_akhir', function (Blueprint $table) {
            $table->string('nilai_akhir_id')->primary();
            $table->string('anggota_rombel_id');
            $table->string('pembelajaran_id');
            $table->integer('kompetensi_id');
            $table->decimal('nilai', 8, 2)->nullable();
            $table->timestamp('deleted_at')->nullable();
        });
        Schema::create('praktik_kerja_lapangan', function (Blueprint $table) {
            $table->string('pkl_id')->primary();
            $table->string('sekolah_id');
            $table->string('guru_id')->nullable();
            $table->string('rombongan_belajar_id');
            $table->string('semester_id');
        });
        Schema::create('nilai_pkl', function (Blueprint $table) {
            $table->string('nilai_pkl_id')->primary();
            $table->string('peserta_didik_id');
            $table->string('pkl_id');
            $table->string('tp_id')->nullable();
            $table->decimal('nilai', 8, 2)->nullable();
            $table->text('deskripsi')->nullable();
        });
    }
}
