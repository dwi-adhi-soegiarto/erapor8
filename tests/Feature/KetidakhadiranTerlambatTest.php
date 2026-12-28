<?php

namespace Tests\Feature;

use App\Http\Controllers\WalasController;
use App\Models\Absensi;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class KetidakhadiranTerlambatTest extends TestCase
{
    public function test_walas_simpan_ketidakhadiran_validates_and_saves_terlambat(): void
    {
        $origConnection = config('database.default');
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        try {
            Schema::create('absensi', function (Blueprint $table) {
                $table->string('absensi_id')->primary();
                $table->string('sekolah_id');
                $table->string('anggota_rombel_id');
                $table->integer('sakit')->nullable();
                $table->integer('izin')->nullable();
                $table->integer('alpa')->nullable();
                $table->integer('terlambat')->nullable();
                $table->timestamp('last_sync')->nullable();
                $table->timestamps();
            });

            $ar1 = (string) Str::uuid();
            $controller = new WalasController();

            // 1. Valid save dengan terlambat
            $req = Request::create('/api/walas/save', 'POST', [
                'sekolah_id' => 'sek-1',
                'sakit' => [$ar1 => 1],
                'izin' => [$ar1 => 2],
                'alpa' => [$ar1 => 0],
                'terlambat' => [$ar1 => 3],
            ]);
            app()->instance('request', $req);

            $res = $controller->simpan_ketidakhadiran();
            $this->assertSame('success', $res['color']);
            $this->assertSame(3, (int) Absensi::where('anggota_rombel_id', $ar1)->value('terlambat'));

            // 2. Reject invalid terlambat (> 366), existing record tetap utuh
            $badReq = Request::create('/api/walas/save', 'POST', [
                'sekolah_id' => 'sek-1',
                'sakit' => [$ar1 => 9],
                'izin' => [$ar1 => 9],
                'alpa' => [$ar1 => 9],
                'terlambat' => [$ar1 => 400],
            ]);
            app()->instance('request', $badReq);

            $badRes = $controller->simpan_ketidakhadiran();
            $this->assertSame('error', $badRes['color']);
            $this->assertSame(3, (int) Absensi::where('anggota_rombel_id', $ar1)->value('terlambat'));
            $this->assertSame(1, (int) Absensi::where('anggota_rombel_id', $ar1)->value('sakit'));

            // 3. Omit terlambat (legacy payload) -> nilai terlambat lama dipertahankan
            $legacyReq = Request::create('/api/walas/save', 'POST', [
                'sekolah_id' => 'sek-1',
                'sakit' => [$ar1 => 4],
                'izin' => [$ar1 => 2],
                'alpa' => [$ar1 => 0],
            ]);
            app()->instance('request', $legacyReq);

            $legacyRes = $controller->simpan_ketidakhadiran();
            $this->assertSame('success', $legacyRes['color']);
            $this->assertSame(4, (int) Absensi::where('anggota_rombel_id', $ar1)->value('sakit'));
            $this->assertSame(3, (int) Absensi::where('anggota_rombel_id', $ar1)->value('terlambat'));
        } finally {
            config(['database.default' => $origConnection]);
        }
    }

    public function test_rapor_views_include_terlambat_row(): void
    {
        $catatan = file_get_contents(resource_path('views/cetak/rapor_catatan.blade.php'));
        $lampiran = file_get_contents(resource_path('views/cetak/rapor_lampiran.blade.php'));
        $pendukung = file_get_contents(resource_path('views/cetak/rapor_pendukung.blade.php'));
        $legger = file_get_contents(resource_path('views/laporan/legger_nilai_kurmer.blade.php'));

        $this->assertStringContainsString('<td>Terlambat</td>', $catatan);
        $this->assertStringContainsString('->terlambat ?? 0', $catatan);
        $this->assertStringContainsString('<td>Terlambat</td>', $lampiran);
        $this->assertStringContainsString('->terlambat ?? 0', $lampiran);
        $this->assertStringContainsString('terlambat', strtolower($pendukung));
        $this->assertStringContainsString('<th>T</th>', $legger);
        $this->assertStringContainsString("\$item['terlambat']", $legger);
    }
}
