<?php

namespace Tests\Feature;

use App\Exports\KetidakhadiranExport;
use App\Services\KetidakhadiranExcelService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class KetidakhadiranExcelTest extends TestCase
{
    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/ketidakhadiran/rombel')->assertStatus(401);
        $this->getJson('/api/ketidakhadiran/list?rombongan_belajar_id=r1')->assertStatus(401);
        $this->postJson('/api/ketidakhadiran/import')->assertStatus(401);
    }

    public function test_service_validates_and_imports_excel_safely(): void
    {
        $origConnection = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $validFile = tempnam(sys_get_temp_dir(), 'abs_ok_').'.xlsx';
        $legacyFile = tempnam(sys_get_temp_dir(), 'abs_old_').'.xlsx';
        $badFile = tempnam(sys_get_temp_dir(), 'abs_bad_').'.xlsx';

        try {
            $this->createMinimalSchema();

            $ar1 = (string) Str::uuid();
            $ar2 = (string) Str::uuid();

            DB::table('guru')->insert(['guru_id' => 'g-1', 'nama' => 'Wali Satu']);
            DB::table('rombongan_belajar')->insert([
                'rombongan_belajar_id' => 'r-1',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20261',
                'nama' => '10 AKL',
                'tingkat' => 10,
                'jenis_rombel' => 1,
                'guru_id' => 'g-1',
                'deleted_at' => null,
            ]);
            DB::table('peserta_didik')->insert([
                ['peserta_didik_id' => 'pd-1', 'nama' => 'Ani', 'nisn' => '001', 'no_induk' => '101', 'deleted_at' => null],
                ['peserta_didik_id' => 'pd-2', 'nama' => 'Budi', 'nisn' => '002', 'no_induk' => '102', 'deleted_at' => null],
            ]);
            DB::table('anggota_rombel')->insert([
                ['anggota_rombel_id' => $ar1, 'rombongan_belajar_id' => 'r-1', 'peserta_didik_id' => 'pd-1', 'deleted_at' => null],
                ['anggota_rombel_id' => $ar2, 'rombongan_belajar_id' => 'r-1', 'peserta_didik_id' => 'pd-2', 'deleted_at' => null],
            ]);

            $service = new KetidakhadiranExcelService();

            // 1. Export template berhasil menghasilkan workbook valid
            $raw = Excel::raw(
                new KetidakhadiranExport(
                    ['rombongan_belajar_id' => 'r-1', 'nama' => '10 AKL'],
                    $service->listSiswa('r-1', 'sek-1', '20261')['siswa'],
                    '2026/2027 Ganjil'
                ),
                \Maatwebsite\Excel\Excel::XLSX
            );
            $this->assertNotEmpty($raw);

            // 2. Preview & Import valid dengan kolom TERLAMBAT
            $this->writeExcel($validFile, [
                ['TEMPLATE IMPORT KETIDAKHADIRAN — 10 AKL'],
                ['Semester: 2026/2027 Ganjil'],
                ['NO', 'NISN', 'NAMA PESERTA DIDIK', 'SAKIT', 'IZIN', 'ALPA', 'TERLAMBAT', 'ANGGOTA_ROMBEL_ID'],
                [1, '001', 'Ani', 2, 1, 0, 4, $ar1],
                [2, '002', 'Budi', '', 3, 1, '', $ar2],
            ]);

            $preview = $service->parseAndImport($validFile, 'r-1', 'sek-1', '20261', true);
            $this->assertTrue($preview['ok']);
            $this->assertSame(2, $preview['total_valid']);
            $this->assertSame(0, $preview['saved']);
            $this->assertSame(4, $preview['rows'][0]['terlambat']);
            $this->assertSame(0, $preview['rows'][1]['terlambat']);
            $this->assertSame(0, DB::table('absensi')->count());

            $commit = $service->parseAndImport($validFile, 'r-1', 'sek-1', '20261', false);
            $this->assertTrue($commit['ok']);
            $this->assertSame(2, $commit['saved']);
            $this->assertSame(2, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('sakit'));
            $this->assertSame(4, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('terlambat'));
            $this->assertSame(0, DB::table('absensi')->where('anggota_rombel_id', $ar2)->value('sakit'));
            $this->assertSame(3, DB::table('absensi')->where('anggota_rombel_id', $ar2)->value('izin'));
            $this->assertSame(0, DB::table('absensi')->where('anggota_rombel_id', $ar2)->value('terlambat'));

            // 2b. listSiswa mengembalikan key terlambat
            $list = $service->listSiswa('r-1', 'sek-1', '20261')['siswa'];
            $this->assertArrayHasKey('terlambat', $list[0]);
            $this->assertSame(4, $list[0]['terlambat']);

            // 2c. Import template lama tanpa kolom TERLAMBAT harus mempertahankan nilai lama
            $this->writeExcel($legacyFile, [
                ['NO', 'NISN', 'NAMA PESERTA DIDIK', 'SAKIT', 'IZIN', 'ALPA', 'ANGGOTA_ROMBEL_ID'],
                [1, '001', 'Ani', 5, 1, 0, $ar1],
            ]);
            $legacy = $service->parseAndImport($legacyFile, 'r-1', 'sek-1', '20261', false);
            $this->assertTrue($legacy['ok']);
            $this->assertSame(5, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('sakit'));
            $this->assertSame(4, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('terlambat'));

            // 3. Tolak seluruh berkas jika ada nilai tidak valid (tidak boleh partial update)
            $this->writeExcel($badFile, [
                ['NO', 'NISN', 'NAMA PESERTA DIDIK', 'SAKIT', 'IZIN', 'ALPA', 'TERLAMBAT', 'ANGGOTA_ROMBEL_ID'],
                [1, '001', 'Ani', 9, 9, 9, 9, $ar1],
                [2, '002', 'Budi', 'abc', -1, 400, 367, $ar2],
            ]);

            $bad = $service->parseAndImport($badFile, 'r-1', 'sek-1', '20261', false);
            $this->assertFalse($bad['ok']);
            $this->assertCount(1, $bad['errors']);
            $this->assertStringContainsString('Terlambat', $bad['errors'][0]['message']);
            $this->assertSame(5, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('sakit'));
            $this->assertSame(4, DB::table('absensi')->where('anggota_rombel_id', $ar1)->value('terlambat'));
        } finally {
            @unlink($validFile);
            @unlink($legacyFile);
            @unlink($badFile);
            config(['database.default' => $origConnection]);
        }
    }

    private function writeExcel(string $path, array $rows): void
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($rows, null, 'A1');
        (new Xlsx($spreadsheet))->save($path);
    }

    private function createMinimalSchema(): void
    {
        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('nama');
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
        });
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('nama');
            $table->integer('tingkat');
            $table->integer('jenis_rombel');
            $table->string('guru_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('nama');
            $table->string('nisn')->nullable();
            $table->string('no_induk')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->string('anggota_rombel_id')->primary();
            $table->string('rombongan_belajar_id');
            $table->string('peserta_didik_id');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('absensi', function (Blueprint $table) {
            $table->string('absensi_id')->primary();
            $table->string('sekolah_id');
            $table->string('anggota_rombel_id');
            $table->integer('sakit')->default(0);
            $table->integer('izin')->default(0);
            $table->integer('alpa')->default(0);
            $table->integer('terlambat')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
        });
    }
}
