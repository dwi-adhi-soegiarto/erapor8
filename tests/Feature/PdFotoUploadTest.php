<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class PdFotoUploadTest extends TestCase
{
    use DatabaseTransactions;

    private function createFixture(): array
    {
        Storage::fake('public');

        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $existingRombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan belajar aktif untuk fixture test');

        $sekolahId = $existingRombel->sekolah_id;
        $semesterId = $existingRombel->semester_id;

        $guruA = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Walas Foto Test A',
            'nuptk' => '7777777777770001',
            'nip' => '198401012010011701',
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
            'email' => 'walas_foto_a_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $guruB = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Guru NonWalas Foto Test B',
            'nuptk' => '7777777777770002',
            'nip' => '198401012010011702',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1985-01-01',
            'status_kepegawaian_id' => 1,
            'jenis_ptk_id' => 4,
            'agama_id' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'email' => 'guru_foto_b_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $rombelA = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => 'XII FOTO TEST A',
            'guru_id' => $guruA->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'last_sync' => now(),
        ]);

        $rombelB = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => 'XII FOTO TEST B',
            'guru_id' => $guruB->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'last_sync' => now(),
        ]);

        $nisnA = '9911' . random_int(100000, 999999);
        $nisnB = '9922' . random_int(100000, 999999);

        $pdA = $this->createStudent($sekolahId, $semesterId, $rombelA->rombongan_belajar_id, 'Siswa Foto A', $nisnA, '991001');
        $pdB = $this->createStudent($sekolahId, $semesterId, $rombelB->rombongan_belajar_id, 'Siswa Foto B', $nisnB, '992002');

        $userWalas = User::create([
            'name' => 'Walas Foto User',
            'email' => 'walas.foto.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruA->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);
        $userWalas->addRole('wali', $semester->nama);

        $userGuru = User::create([
            'name' => 'Guru Biasa Foto User',
            'email' => 'guru.foto.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruB->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);
        $userGuru->addRole('guru', $semester->nama);

        $userAdmin = User::create([
            'name' => 'Admin Foto User',
            'email' => 'admin.foto.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolahId,
            'active' => 1,
            'last_sync' => now(),
        ]);
        $userAdmin->addRole('admin', $semester->nama);

        Setting::updateOrCreate(
            ['key' => 'foto_rapor', 'sekolah_id' => $sekolahId],
            ['value' => '0']
        );

        return compact('semester', 'sekolahId', 'semesterId', 'rombelA', 'rombelB', 'pdA', 'pdB', 'userWalas', 'userGuru', 'userAdmin');
    }

    private function createStudent(string $sekolahId, string $semesterId, string $rombelId, string $nama, string $nisn, string $noInduk): PesertaDidik
    {
        $pd = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'peserta_didik_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'no_induk' => $noInduk,
            'nama' => $nama,
            'nisn' => $nisn,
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

        AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'rombongan_belajar_id' => $rombelId,
            'peserta_didik_id' => $pd->peserta_didik_id,
            'semester_id' => $semesterId,
            'last_sync' => now(),
        ]);

        return $pd;
    }

    private function makePhotoZip(array $fileNames): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'foto_zip_') . '.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        $img = imagecreatetruecolor(120, 160);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
        ob_start();
        imagejpeg($img, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($img);

        foreach ($fileNames as $name) {
            $zip->addFromString($name, $jpeg);
        }
        $zip->close();

        return new UploadedFile($tmpPath, 'foto.zip', 'application/zip', null, true);
    }

    public function test_walas_foto_info_only_counts_own_rombel_and_cannot_toggle(): void
    {
        $f = $this->createFixture();
        Sanctum::actingAs($f['userWalas']);

        $res = $this->getJson('/api/referensi/pd/foto-info?sekolah_id=' . $f['sekolahId'] . '&semester_id=' . $f['semesterId']);

        $res->assertOk()
            ->assertJson([
                'tampil_di_rapor' => false,
                'jumlah_siswa' => 1,
                'jumlah_berfoto' => 0,
                'can_toggle' => false,
                'scope' => 'wali',
            ]);
    }

    public function test_walas_upload_foto_zip_only_matches_own_rombel(): void
    {
        $f = $this->createFixture();
        Sanctum::actingAs($f['userWalas']);

        $zip = $this->makePhotoZip([
            $f['pdA']->nisn . '.jpg',
            $f['pdB']->nisn . '.jpg',
        ]);

        $res = $this->post('/api/referensi/pd/upload-foto', [
            'zip_file' => $zip,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('color', 'success')
            ->assertJsonPath('hasil.tersimpan', 1)
            ->assertJsonPath('hasil.tidak_cocok.0', $f['pdB']->nisn . '.jpg');

        $f['pdA']->refresh();
        $f['pdB']->refresh();
        $this->assertNotEmpty($f['pdA']->getRawOriginal('photo'));
        $this->assertEmpty($f['pdB']->getRawOriginal('photo'));
    }

    public function test_walas_cannot_change_foto_setelan(): void
    {
        $f = $this->createFixture();
        Sanctum::actingAs($f['userWalas']);

        $res = $this->postJson('/api/referensi/pd/foto-setelan', [
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'tampil_di_rapor' => true,
        ]);

        $res->assertStatus(403);
    }

    public function test_non_admin_non_walas_cannot_access_foto_info_or_upload(): void
    {
        $f = $this->createFixture();
        Sanctum::actingAs($f['userGuru']);

        $this->getJson('/api/referensi/pd/foto-info?sekolah_id=' . $f['sekolahId'] . '&semester_id=' . $f['semesterId'])
            ->assertStatus(403);

        $zip = $this->makePhotoZip([$f['pdA']->nisn . '.jpg']);
        $this->post('/api/referensi/pd/upload-foto', [
            'zip_file' => $zip,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ], ['Accept' => 'application/json'])
            ->assertStatus(403);
    }

    public function test_admin_can_toggle_and_upload_foto_for_all_active_students(): void
    {
        $f = $this->createFixture();
        Sanctum::actingAs($f['userAdmin']);

        $infoRes = $this->getJson('/api/referensi/pd/foto-info?sekolah_id=' . $f['sekolahId'] . '&semester_id=' . $f['semesterId']);
        $infoRes->assertOk()
            ->assertJson([
                'can_toggle' => true,
                'scope' => 'admin',
            ]);
        $this->assertGreaterThanOrEqual(2, $infoRes->json('jumlah_siswa'));

        $this->postJson('/api/referensi/pd/foto-setelan', [
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'tampil_di_rapor' => true,
        ])->assertOk()->assertJsonPath('tampil_di_rapor', true);

        $zip = $this->makePhotoZip([
            $f['pdA']->nisn . '.jpg',
            $f['pdB']->nisn . '.jpg',
        ]);

        $res = $this->post('/api/referensi/pd/upload-foto', [
            'zip_file' => $zip,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('color', 'success')
            ->assertJsonPath('hasil.tersimpan', 2);

        $f['pdA']->refresh();
        $f['pdB']->refresh();
        $this->assertNotEmpty($f['pdA']->getRawOriginal('photo'));
        $this->assertNotEmpty($f['pdB']->getRawOriginal('photo'));
    }

    public function test_upload_foto_matches_by_nik_and_normalized_name(): void
    {
        $f = $this->createFixture();
        $f['pdA']->update(['nik' => '3327010101080001']);
        $pdC = $this->createStudent(
            $f['sekolahId'],
            $f['semesterId'],
            $f['rombelA']->rombongan_belajar_id,
            'Andini Ayu Saputri',
            '9933' . random_int(100000, 999999),
            '993003'
        );

        Sanctum::actingAs($f['userWalas']);

        $zip = $this->makePhotoZip([
            '3327010101080001.jpg',
            'andini_ayu_saputri.jpg',
        ]);

        $res = $this->post('/api/referensi/pd/upload-foto', [
            'zip_file' => $zip,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('color', 'success')
            ->assertJsonPath('hasil.tersimpan', 2);

        $f['pdA']->refresh();
        $pdC->refresh();
        $this->assertNotEmpty($f['pdA']->getRawOriginal('photo'));
        $this->assertNotEmpty($pdC->getRawOriginal('photo'));
    }

    public function test_upload_foto_skips_ambiguous_duplicate_names(): void
    {
        $f = $this->createFixture();
        $pd1 = $this->createStudent(
            $f['sekolahId'],
            $f['semesterId'],
            $f['rombelA']->rombongan_belajar_id,
            'Budi Santoso',
            '9944' . random_int(100000, 999999),
            '994001'
        );
        $pd2 = $this->createStudent(
            $f['sekolahId'],
            $f['semesterId'],
            $f['rombelA']->rombongan_belajar_id,
            'Budi Santoso',
            '9955' . random_int(100000, 999999),
            '995002'
        );

        Sanctum::actingAs($f['userWalas']);

        $zip = $this->makePhotoZip(['Budi Santoso.jpg']);

        $res = $this->post('/api/referensi/pd/upload-foto', [
            'zip_file' => $zip,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ], ['Accept' => 'application/json']);

        $res->assertOk()
            ->assertJsonPath('color', 'error')
            ->assertJsonPath('hasil.tersimpan', 0)
            ->assertJsonPath('hasil.ambigu.0', 'Budi Santoso.jpg');

        $pd1->refresh();
        $pd2->refresh();
        $this->assertEmpty($pd1->getRawOriginal('photo'));
        $this->assertEmpty($pd2->getRawOriginal('photo'));
    }
}
