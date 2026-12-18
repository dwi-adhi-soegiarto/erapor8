<?php

namespace Tests\Feature;

use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\WalasController;
use App\Models\RombonganBelajar;
use App\Services\LegerService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LegerServicePreviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::statement("ATTACH DATABASE ':memory:' AS ref");

        $tables = [
            'ref.semester' => 'semester_id, nama',
            'ref.kurikulum' => 'kurikulum_id, nama_kurikulum',
            'sekolah' => 'sekolah_id, nama, npsn',
            'rombongan_belajar' => 'rombongan_belajar_id, sekolah_id, semester_id, guru_id, jenis_rombel, nama, kurikulum_id, jurusan_id',
            'peserta_didik' => 'peserta_didik_id, nama, nisn',
            'anggota_rombel' => 'anggota_rombel_id, peserta_didik_id, rombongan_belajar_id, semester_id, sekolah_id',
            'absensi' => 'anggota_rombel_id, sakit, izin, alpa',
            'pembelajaran' => 'pembelajaran_id, rombongan_belajar_id, mata_pelajaran_id, nama_mata_pelajaran, kelompok_id, no_urut, induk_pembelajaran_id, rasio_p, rasio_k',
            'nilai_akhir' => 'pembelajaran_id, anggota_rombel_id, kompetensi_id, nilai',
            'rombel_4_tahun' => 'rombongan_belajar_id',
        ];

        foreach ($tables as $table => $columns) {
            DB::statement("CREATE TABLE $table (" . str_replace(', ', ' TEXT, ', $columns) . ' TEXT, deleted_at TEXT)');
        }

        DB::statement("INSERT INTO ref.semester VALUES ('20251', '2025/2026 Ganjil', NULL)");
        DB::statement("INSERT INTO ref.kurikulum VALUES ('kurmer', 'SMK Merdeka', NULL)");
        DB::statement("INSERT INTO sekolah VALUES ('k', 'SMK Test', '12345678', NULL)");
        DB::statement("INSERT INTO peserta_didik VALUES ('p', 'Siswa Satu', '001', NULL)");

        foreach (['Utama', 'PilihanA', 'PilihanB', 'Lain'] as $i => $name) {
            DB::table('rombongan_belajar')->insert([
                'rombongan_belajar_id' => $name,
                'sekolah_id' => 'k',
                'semester_id' => '20251',
                'guru_id' => $i === 2 ? 'lain' : 'wali',
                'jenis_rombel' => $i === 0 ? 1 : 16,
                'nama' => $name,
                'kurikulum_id' => 'kurmer',
                'jurusan_id' => 'j1',
            ]);
            DB::table('pembelajaran')->insert([
                'pembelajaran_id' => $name,
                'rombongan_belajar_id' => $name,
                'nama_mata_pelajaran' => $name,
                'kelompok_id' => 1,
                'no_urut' => $i + 1,
            ]);

            if ($name === 'Lain') {
                continue;
            }

            DB::table('anggota_rombel')->insert([
                'anggota_rombel_id' => $name,
                'peserta_didik_id' => 'p',
                'rombongan_belajar_id' => $name,
                'semester_id' => '20251',
                'sekolah_id' => 'k',
            ]);
            DB::table('nilai_akhir')->insert([
                'pembelajaran_id' => $name,
                'anggota_rombel_id' => $name,
                'kompetensi_id' => 4,
                'nilai' => 80 + $i,
            ]);
        }

        // Mapel aktif belum di-mapping kelompok_id / no_urut + sub-mapel yang tidak boleh memicu warning palsu
        DB::table('pembelajaran')->insert([
            [
                'pembelajaran_id' => 'UnmappedKelompok',
                'rombongan_belajar_id' => 'Utama',
                'nama_mata_pelajaran' => 'Mapel Tanpa Kelompok',
                'kelompok_id' => null,
                'no_urut' => 10,
                'induk_pembelajaran_id' => null,
            ],
            [
                'pembelajaran_id' => 'UnmappedUrut',
                'rombongan_belajar_id' => 'PilihanB',
                'nama_mata_pelajaran' => 'Mapel Tanpa Urut',
                'kelompok_id' => 2,
                'no_urut' => null,
                'induk_pembelajaran_id' => null,
            ],
            [
                'pembelajaran_id' => 'SubMapel',
                'rombongan_belajar_id' => 'Utama',
                'nama_mata_pelajaran' => 'Sub Mapel Agama',
                'kelompok_id' => null,
                'no_urut' => null,
                'induk_pembelajaran_id' => 'Utama',
            ],
        ]);
    }

    public function test_leger_service_includes_all_electives_and_reports_unmapped_subjects(): void
    {
        $rombel = RombonganBelajar::with(['kurikulum'])->findOrFail('Utama');
        $result = app(LegerService::class)->getLeggerSemester($rombel, 'k', '20251', false);

        $mapelNames = $result['pembelajaran']->pluck('nama_mata_pelajaran')->all();
        $this->assertEqualsCanonicalizing(['Utama', 'PilihanA', 'PilihanB'], $mapelNames);
        $this->assertNotContains('Lain', $mapelNames);

        $siswa = $result['data_siswa']->first();
        $this->assertCount(2, $siswa->all_anggota_pilihan);

        $skippedNames = collect($result['mapel_terlewati'])->pluck('nama_mata_pelajaran')->all();
        $this->assertEqualsCanonicalizing(['Mapel Tanpa Kelompok', 'Mapel Tanpa Urut'], $skippedNames);
        $this->assertNotContains('Sub Mapel Agama', $skippedNames);
        $this->assertSame([], $result['mapel_duplikat']);
    }

    public function test_leger_service_detects_duplicate_elective_enrollment_for_same_subject(): void
    {
        DB::table('pembelajaran')
            ->where('pembelajaran_id', 'Lain')
            ->update([
                'mata_pelajaran_id' => 'MAPEL_DUP',
                'nama_mata_pelajaran' => 'PilihanA',
            ]);
        DB::table('pembelajaran')
            ->where('pembelajaran_id', 'PilihanA')
            ->update(['mata_pelajaran_id' => 'MAPEL_DUP']);

        DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => 'LainAnggota',
            'peserta_didik_id' => 'p',
            'rombongan_belajar_id' => 'Lain',
            'semester_id' => '20251',
            'sekolah_id' => 'k',
        ]);

        $rombel = RombonganBelajar::with(['kurikulum'])->findOrFail('Utama');
        $result = app(LegerService::class)->getLeggerSemester($rombel, 'k', '20251', false);

        $this->assertCount(1, $result['mapel_duplikat']);
        $this->assertSame('SISWA SATU', $result['mapel_duplikat'][0]['nama_siswa']);
        $this->assertSame('MAPEL_DUP', $result['mapel_duplikat'][0]['mata_pelajaran_id']);
        $this->assertEqualsCanonicalizing(['PilihanA', 'Lain'], $result['mapel_duplikat'][0]['rombongan_belajar']);
    }

    public function test_walas_and_monitoring_controllers_return_electives_and_skipped_subjects(): void
    {
        request()->merge([
            'rombongan_belajar_id' => 'Utama',
            'sekolah_id' => 'k',
            'semester_id' => '20251',
            'guru_id' => 'wali',
            'pilihan' => 0,
        ]);

        $walas = app(WalasController::class)->unduh_legger();
        $this->assertEqualsCanonicalizing(
            ['Utama', 'PilihanA', 'PilihanB'],
            $walas['pembelajaran']->pluck('nama_mata_pelajaran')->all()
        );
        $this->assertCount(2, $walas['mapel_terlewati']);

        request()->merge(['aksi' => 'legger']);
        $monitoringMethod = new \ReflectionMethod(MonitoringController::class, 'get_legger');
        $monitoringMethod->setAccessible(true);
        $monitoring = $monitoringMethod->invoke(app(MonitoringController::class));

        $this->assertEqualsCanonicalizing(
            ['Utama', 'PilihanA', 'PilihanB'],
            $monitoring['pembelajaran']->pluck('nama_mata_pelajaran')->all()
        );
        $this->assertCount(2, $monitoring['mapel_terlewati']);
    }
}
