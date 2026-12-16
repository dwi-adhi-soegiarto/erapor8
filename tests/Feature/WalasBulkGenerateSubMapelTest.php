<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
use App\Models\DeskripsiMataPelajaran;
use App\Models\MataPelajaran;
use App\Models\NilaiAkhir;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class WalasBulkGenerateSubMapelTest extends TestCase
{
    use DatabaseTransactions;

    private function createSubMapelFixture(): array
    {
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $existingRombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan belajar aktif untuk fixture test');

        $sekolahId = $existingRombel->sekolah_id;
        $semesterId = $existingRombel->semester_id;

        $mapelIds = MataPelajaran::where('mata_pelajaran_id', '!=', '800001000')
            ->take(5)
            ->pluck('mata_pelajaran_id')
            ->values();
        $this->assertGreaterThanOrEqual(5, $mapelIds->count(), 'Harus ada minimal 5 mata pelajaran non-PKL');

        $guruWalas = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Walas SubMapel Test',
            'nuptk' => '4444444444444444',
            'nip' => '198401012010011004',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1984-01-01',
            'status_kepegawaian_id' => 1,
            'jenis_ptk_id' => 4,
            'agama_id' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'email' => 'walas_submapel_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $rombel = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => 'XII SUBMAPEL TEST',
            'guru_id' => $guruWalas->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'last_sync' => now(),
        ]);

        $pd = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'peserta_didik_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'no_induk' => '123456',
            'nama' => 'Siswa SubMapel Test',
            'nisn' => '0099887766',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2008-05-05',
            'agama_id' => 1,
            'anak_ke' => 1,
            'status' => '1',
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'nama_ayah' => 'Ayah',
            'nama_ibu' => 'Ibu',
            'kerja_ayah' => 1,
            'kerja_ibu' => 1,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $anggota = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $pd->peserta_didik_id,
            'semester_id' => $semesterId,
            'last_sync' => now(),
        ]);

        $userWalas = User::create([
            'name' => 'Walas SubMapel User',
            'email' => 'walas.submapel.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruWalas->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $pbInduk = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[0],
            'nama_mata_pelajaran' => 'Mapel Induk A',
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
        ]);

        $pbSub1 = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[1],
            'nama_mata_pelajaran' => 'Sub Mapel A1',
            'induk_pembelajaran_id' => $pbInduk->pembelajaran_id,
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 2,
            'last_sync' => now(),
        ]);

        $pbSub2 = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[2],
            'nama_mata_pelajaran' => 'Sub Mapel A2',
            'induk_pembelajaran_id' => $pbInduk->pembelajaran_id,
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 3,
            'last_sync' => now(),
        ]);

        $pbStandalone = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[3],
            'nama_mata_pelajaran' => 'Mapel Biasa',
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 4,
            'last_sync' => now(),
        ]);

        $pbIndukKosong = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[4],
            'nama_mata_pelajaran' => 'Mapel Induk Kosong',
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 5,
            'last_sync' => now(),
        ]);

        Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWalas->guru_id,
            'mata_pelajaran_id' => $mapelIds[4],
            'nama_mata_pelajaran' => 'Sub Mapel Kosong',
            'induk_pembelajaran_id' => $pbIndukKosong->pembelajaran_id,
            'semester_id' => $semesterId,
            'kelompok_id' => 1,
            'no_urut' => 6,
            'last_sync' => now(),
        ]);

        // Nilai awal induk (kompetensi_id = 99) = 80, sub1 = 86, sub2 = 90 => avg = 85
        NilaiAkhir::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbInduk->pembelajaran_id,
            'kompetensi_id' => 99,
            'nilai' => 80,
            'last_sync' => now(),
        ]);
        NilaiAkhir::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbSub1->pembelajaran_id,
            'kompetensi_id' => 4,
            'nilai' => 86,
            'last_sync' => now(),
        ]);
        NilaiAkhir::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbSub2->pembelajaran_id,
            'kompetensi_id' => 4,
            'nilai' => 90,
            'last_sync' => now(),
        ]);

        DeskripsiMataPelajaran::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbInduk->pembelajaran_id,
            'asal' => 0,
            'deskripsi_pengetahuan' => 'Induk mahir',
            'deskripsi_keterampilan' => 'Induk terampil',
            'last_sync' => now(),
        ]);
        DeskripsiMataPelajaran::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbSub1->pembelajaran_id,
            'asal' => 0,
            'deskripsi_pengetahuan' => 'Sub1 mahir',
            'deskripsi_keterampilan' => 'Sub1 terampil',
            'last_sync' => now(),
        ]);
        DeskripsiMataPelajaran::create([
            'sekolah_id' => $sekolahId,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pbSub2->pembelajaran_id,
            'asal' => 0,
            'deskripsi_pengetahuan' => 'Sub2 mahir',
            'deskripsi_keterampilan' => 'Sub2 terampil',
            'last_sync' => now(),
        ]);

        return compact('sekolahId', 'semesterId', 'guruWalas', 'rombel', 'anggota', 'userWalas', 'pbInduk', 'pbStandalone', 'pbIndukKosong');
    }

    public function test_walas_dashboard_marks_has_sub_mapel_only_for_regular_induk_with_sub_mapel(): void
    {
        $f = $this->createSubMapelFixture();

        $res = $this->actingAs($f['userWalas'])->postJson('/api/dashboard/wali', [
            'guru_id' => $f['guruWalas']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
        ]);

        $res->assertStatus(200);
        $items = collect($res->json('pembelajaran'));

        $induk = $items->firstWhere('pembelajaran_id', $f['pbInduk']->pembelajaran_id);
        $standalone = $items->firstWhere('pembelajaran_id', $f['pbStandalone']->pembelajaran_id);

        $this->assertNotNull($induk);
        $this->assertArrayHasKey('has_sub_mapel', $induk);
        $this->assertTrue($induk['has_sub_mapel']);

        $this->assertNotNull($standalone);
        $this->assertArrayHasKey('has_sub_mapel', $standalone);
        $this->assertFalse($standalone['has_sub_mapel']);
    }

    public function test_walas_bulk_generate_sub_mapel_merges_scores_and_skips_empty_sub_mapel(): void
    {
        $f = $this->createSubMapelFixture();

        $res = $this->actingAs($f['userWalas'])->postJson('/api/dashboard/generate-nilai-sub-mapel-bulk', [
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);

        $res->assertStatus(200);
        $this->assertSame('warning', $res->json('color'));
        $this->assertSame(1, $res->json('generated_count'));
        $this->assertSame(1, $res->json('skipped_count'));
        $this->assertContains('Mapel Induk Kosong', $res->json('skipped_mapel'));

        $nilaiAkhir = NilaiAkhir::where('pembelajaran_id', $f['pbInduk']->pembelajaran_id)
            ->where('anggota_rombel_id', $f['anggota']->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $this->assertNotNull($nilaiAkhir);
        $this->assertSame(85, (int) $nilaiAkhir->nilai);

        $desk = DeskripsiMataPelajaran::where('pembelajaran_id', $f['pbInduk']->pembelajaran_id)
            ->where('anggota_rombel_id', $f['anggota']->anggota_rombel_id)
            ->where('asal', 0)
            ->first();
        $this->assertNotNull($desk);
        $this->assertStringContainsString('Sub1 mahir', $desk->deskripsi_pengetahuan);
        $this->assertStringContainsString('Sub2 mahir', $desk->deskripsi_pengetahuan);
    }

    public function test_walas_bulk_generate_sub_mapel_is_idempotent_on_repeated_calls(): void
    {
        $f = $this->createSubMapelFixture();

        $this->actingAs($f['userWalas'])->postJson('/api/dashboard/generate-nilai-sub-mapel-bulk', [
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ])->assertStatus(200);

        $this->actingAs($f['userWalas'])->postJson('/api/dashboard/generate-nilai-sub-mapel-bulk', [
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ])->assertStatus(200);

        $nilaiAkhir = NilaiAkhir::where('pembelajaran_id', $f['pbInduk']->pembelajaran_id)
            ->where('anggota_rombel_id', $f['anggota']->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $this->assertNotNull($nilaiAkhir);
        $this->assertSame(85, (int) $nilaiAkhir->nilai);

        $nilaiAsliInduk = NilaiAkhir::where('pembelajaran_id', $f['pbInduk']->pembelajaran_id)
            ->where('anggota_rombel_id', $f['anggota']->anggota_rombel_id)
            ->where('kompetensi_id', 99)
            ->first();
        $this->assertNotNull($nilaiAsliInduk);
        $this->assertSame(80, (int) $nilaiAsliInduk->nilai);
    }
}
