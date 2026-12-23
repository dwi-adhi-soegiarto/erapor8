<?php

namespace Tests\Feature;

use App\Exports\PusatEkskulExport;
use App\Services\PusatEkskulService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class PusatEkskulTest extends TestCase
{
    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/api/pusat-ekskul')->assertStatus(401);
        $this->postJson('/api/pusat-ekskul/simpan', [])->assertStatus(401);
        $this->postJson('/api/pusat-ekskul/simpan-bulk', [])->assertStatus(401);
    }

    public function test_service_summary_filter_export_and_save(): void
    {
        $origConnection = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        $tmpFile = tempnam(sys_get_temp_dir(), 'ekskul_').'.xlsx';
        try {
            $this->createMinimalSchema();

            DB::table('guru')->insert(['guru_id' => 'g-1', 'nama' => 'Pembina Pramuka']);
            DB::table('rombongan_belajar')->insert([
                ['rombongan_belajar_id' => 'r-reg-10', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'nama' => '10 AKL', 'tingkat' => 10, 'jenis_rombel' => 1, 'deleted_at' => null],
                ['rombongan_belajar_id' => 'r-eks-1', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'nama' => 'Pramuka', 'tingkat' => 10, 'jenis_rombel' => 51, 'deleted_at' => null],
            ]);
            DB::table('ekstrakurikuler')->insert([
                'ekstrakurikuler_id' => 'eks-1',
                'rombongan_belajar_id' => 'r-eks-1',
                'guru_id' => 'g-1',
                'nama_ekskul' => 'Pramuka',
                'deleted_at' => null,
            ]);
            DB::table('peserta_didik')->insert([
                ['peserta_didik_id' => 'pd-1', 'nama' => 'Ani', 'nisn' => '001', 'deleted_at' => null],
                ['peserta_didik_id' => 'pd-2', 'nama' => 'Budi', 'nisn' => '002', 'deleted_at' => null],
            ]);
            DB::table('anggota_rombel')->insert([
                ['anggota_rombel_id' => 'ar-reg-1', 'rombongan_belajar_id' => 'r-reg-10', 'peserta_didik_id' => 'pd-1', 'deleted_at' => null],
                ['anggota_rombel_id' => 'ar-reg-2', 'rombongan_belajar_id' => 'r-reg-10', 'peserta_didik_id' => 'pd-2', 'deleted_at' => null],
                ['anggota_rombel_id' => 'ar-eks-1', 'rombongan_belajar_id' => 'r-eks-1', 'peserta_didik_id' => 'pd-1', 'deleted_at' => null],
                ['anggota_rombel_id' => 'ar-eks-2', 'rombongan_belajar_id' => 'r-eks-1', 'peserta_didik_id' => 'pd-2', 'deleted_at' => null],
            ]);
            DB::table('nilai_ekstrakurikuler')->insert([
                'nilai_ekstrakurikuler_id' => 'ne-1',
                'sekolah_id' => 'sek-1',
                'ekstrakurikuler_id' => 'eks-1',
                'anggota_rombel_id' => 'ar-eks-1',
                'nilai' => 4,
                'deskripsi_ekskul' => 'Sangat aktif dalam kegiatan pramuka.',
                'deleted_at' => null,
            ]);

            $service = new PusatEkskulService();
            $data = $service->summaryAndData('sek-1', '20261');

            $this->assertSame(1, $data['summary']['total_ekskul']);
            $this->assertSame(2, $data['summary']['total_anggota']);
            $this->assertSame(1, $data['summary']['sudah_dinilai']);
            $this->assertSame(1, $data['summary']['belum_dinilai']);
            $this->assertSame(50.0, $data['summary']['persen']);

            // Filter belum dinilai
            $belum = $service->summaryAndData('sek-1', '20261', ['status' => 'belum']);
            $this->assertCount(1, $belum['items']);
            $this->assertSame('Budi', $belum['items'][0]['siswa_nama']);
            $this->assertSame('10 AKL', $belum['items'][0]['kelas_nama']);

            // Export 2 sheet
            $raw = Excel::raw(new PusatEkskulExport($data, '2026/2027 Ganjil'), \Maatwebsite\Excel\Excel::XLSX);
            file_put_contents($tmpFile, $raw);
            $spreadsheet = IOFactory::load($tmpFile);
            $this->assertSame(['Ringkasan', 'Detail Siswa'], $spreadsheet->getSheetNames());

            // Simpan nilai baru
            $saved = $service->simpanNilai('sek-1', 'eks-1', 'ar-eks-2', 3, 'Baik');
            $this->assertTrue($saved['ok']);
            $this->assertSame('saved', $saved['action']);

            // Nilai invalid ditolak
            $invalid = $service->simpanNilai('sek-1', 'eks-1', 'ar-eks-2', 9, 'Invalid');
            $this->assertFalse($invalid['ok']);

            // Nilai kosong menghapus
            $deleted = $service->simpanNilai('sek-1', 'eks-1', 'ar-eks-2', '', '');
            $this->assertTrue($deleted['ok']);
            $this->assertSame('deleted', $deleted['action']);

            // Bulk update: ubah predikat saja tanpa menimpa deskripsi yang sudah ada
            $bulkPredikat = $service->simpanNilaiBulk(
                'sek-1',
                [
                    ['ekstrakurikuler_id' => 'eks-1', 'anggota_rombel_id' => 'ar-eks-1'],
                    ['ekstrakurikuler_id' => 'eks-1', 'anggota_rombel_id' => 'ar-eks-2'],
                ],
                true,
                1,
                false,
                ''
            );
            $this->assertTrue($bulkPredikat['ok']);
            $this->assertSame(2, $bulkPredikat['saved']);
            $this->assertSame(
                'Sangat aktif dalam kegiatan pramuka.',
                DB::table('nilai_ekstrakurikuler')->where('anggota_rombel_id', 'ar-eks-1')->whereNull('deleted_at')->value('deskripsi_ekskul')
            );
            $this->assertSame(
                1,
                (int) DB::table('nilai_ekstrakurikuler')->where('anggota_rombel_id', 'ar-eks-2')->whereNull('deleted_at')->value('nilai')
            );

            // Bulk update: ubah deskripsi saja
            $bulkDeskripsi = $service->simpanNilaiBulk(
                'sek-1',
                [['ekstrakurikuler_id' => 'eks-1', 'anggota_rombel_id' => 'ar-eks-2']],
                false,
                null,
                true,
                'Sangat aktif Pramuka'
            );
            $this->assertTrue($bulkDeskripsi['ok']);
            $this->assertSame(1, $bulkDeskripsi['saved']);
            $this->assertSame(
                'Sangat aktif Pramuka',
                DB::table('nilai_ekstrakurikuler')->where('anggota_rombel_id', 'ar-eks-2')->whereNull('deleted_at')->value('deskripsi_ekskul')
            );

            // Bulk update: hapus nilai secara massal
            $bulkDelete = $service->simpanNilaiBulk(
                'sek-1',
                [['ekstrakurikuler_id' => 'eks-1', 'anggota_rombel_id' => 'ar-eks-2']],
                true,
                null,
                false,
                ''
            );
            $this->assertTrue($bulkDelete['ok']);
            $this->assertSame(1, $bulkDelete['deleted']);
            $this->assertNull(
                DB::table('nilai_ekstrakurikuler')->where('anggota_rombel_id', 'ar-eks-2')->whereNull('deleted_at')->first()
            );
        } finally {
            @unlink($tmpFile);
            config(['database.default' => $origConnection]);
        }
    }

    private function createMinimalSchema(): void
    {
        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('nama');
        });
        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('nama');
            $table->integer('tingkat');
            $table->integer('jenis_rombel');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('ekstrakurikuler', function (Blueprint $table) {
            $table->string('ekstrakurikuler_id')->primary();
            $table->string('rombongan_belajar_id');
            $table->string('guru_id')->nullable();
            $table->string('nama_ekskul');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('nama');
            $table->string('nisn')->nullable();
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
        Schema::create('nilai_ekstrakurikuler', function (Blueprint $table) {
            $table->string('nilai_ekstrakurikuler_id')->primary();
            $table->string('sekolah_id');
            $table->string('ekstrakurikuler_id');
            $table->string('anggota_rombel_id');
            $table->integer('nilai')->nullable();
            $table->text('deskripsi_ekskul')->nullable();
            $table->timestamp('last_sync')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }
}
