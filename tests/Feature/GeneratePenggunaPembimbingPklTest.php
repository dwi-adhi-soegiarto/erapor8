<?php

namespace Tests\Feature;

use App\Models\AktPd;
use App\Models\AnggotaAktPd;
use App\Models\AnggotaRombel;
use App\Models\BimbingPd;
use App\Models\Dudi;
use App\Models\Mou;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\Role;
use App\Models\RombonganBelajar;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeneratePenggunaPembimbingPklTest extends TestCase
{
    use DatabaseTransactions;

    private function createBaseFixture(): array
    {
        $sekolahId = (string) Str::uuid();
        Sekolah::create([
            'sekolah_id' => $sekolahId,
            'npsn' => '99998888',
            'nama' => 'SMK Uji Pembimbing PKL',
            'status_sekolah' => 1,
            'last_sync' => now(),
        ]);

        foreach (['guru', 'admin', 'pembimbing'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName)]);
        }

        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $this->assertNotNull($semester, 'Harus ada semester di database');
        $semesterId = $semester->semester_id;
        $periode = $semester->nama;
        $team = Team::firstOrCreate(['name' => $periode], ['display_name' => $periode]);
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrator']);

        $admin = User::create([
            'name' => 'Admin Uji PKL',
            'sekolah_id' => $sekolahId,
            'email' => 'admin.pkl.' . Str::random(6) . '@example.test',
            'password' => bcrypt('password'),
            'last_sync' => now(),
        ]);
        $admin->addRole('admin', $team);

        return [$sekolahId, $semesterId, $periode, $admin];
    }

    private function createPtk(string $sekolahId, string $nama): Ptk
    {
        return Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => $nama,
            'jenis_ptk_id' => 4,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '1990-01-01',
            'agama_id' => 1,
            'status_kepegawaian_id' => 1,
            'kode_wilayah' => '000000',
            'last_sync' => now(),
            'email' => 'ptk.' . Str::random(8) . '@example.test',
        ]);
    }

    private function createStudentInRombel(string $sekolahId, string $semesterId, string $guruWaliId): array
    {
        $existingRombel = RombonganBelajar::where('jenis_rombel', 1)->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan belajar referensi');

        $rombel = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => '12 PKL TEST',
            'guru_id' => $guruWaliId,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        $pd = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'SISWA PKL TEST',
            'no_induk' => '9988',
            'nisn' => '0099887766',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '2008-01-01',
            'agama_id' => 1,
            'anak_ke' => 1,
            'status' => '1',
            'alamat' => 'Jakarta',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '000000',
            'kode_pos' => '10000',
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
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $pd->peserta_didik_id,
            'last_sync' => now(),
        ]);

        return [$rombel, $pd];
    }

    private function attachBimbingPd(string $sekolahId, PesertaDidik $pd, Ptk $pembimbing): void
    {
        $bidangUsahaId = Dudi::first()?->bidang_usaha_id ?? '01';
        $dudi = Dudi::create([
            'dudi_id' => (string) Str::uuid(),
            'dudi_id_dapodik' => (string) Str::uuid(),
            'bidang_usaha_id' => $bidangUsahaId,
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'sekolah_id' => $sekolahId,
            'nama' => 'DUDI TEST',
            'alamat_jalan' => 'Jl. Test',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '000000',
            'kode_pos' => '10000',
            'last_sync' => now(),
        ]);

        $mou = Mou::create([
            'mou_id' => (string) Str::uuid(),
            'mou_id_dapodik' => (string) Str::uuid(),
            'id_jns_ks' => 1,
            'dudi_id' => $dudi->dudi_id,
            'dudi_id_dapodik' => $dudi->dudi_id_dapodik,
            'sekolah_id' => $sekolahId,
            'nomor_mou' => 'MOU-TEST',
            'judul_mou' => 'MOU TEST',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'nama_dudi' => 'DUDI TEST',
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'last_sync' => now(),
        ]);

        $aktPd = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'mou_id' => $mou->mou_id,
            'id_jns_akt_pd' => 1,
            'judul_akt_pd' => 'PKL Test',
            'sk_tugas' => 'SK-TEST',
            'a_komunal' => 0,
            'last_sync' => now(),
        ]);

        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'peserta_didik_id' => $pd->peserta_didik_id,
            'nm_pd' => $pd->nama,
            'nipd' => '9988',
            'last_sync' => now(),
        ]);

        BimbingPd::create([
            'bimbing_pd_id' => (string) Str::uuid(),
            'id_bimb_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'guru_id' => $pembimbing->guru_id,
            'ptk_id' => $pembimbing->guru_id,
            'urutan_pembimbing' => 1,
            'last_sync' => now(),
        ]);
    }

    public function test_ptk_only_in_bimbing_pd_with_rombel_mapel_pkl_gets_pembimbing_role(): void
    {
        [$sekolahId, $semesterId, $periode, $admin] = $this->createBaseFixture();
        $guruMapel = $this->createPtk($sekolahId, 'Guru Mapel PKL');
        $guruPembimbingDudi = $this->createPtk($sekolahId, 'Guru Pembimbing DUDI');

        [$rombel, $pd] = $this->createStudentInRombel($sekolahId, $semesterId, $guruMapel->guru_id);

        Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruMapel->guru_id,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
        ]);

        $this->attachBimbingPd($sekolahId, $pd, $guruPembimbingDudi);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/setting/generate-pengguna', [
                'aksi' => 'ptk',
                'sekolah_id' => $sekolahId,
                'semester_id' => $semesterId,
                'periode_aktif' => $periode,
            ])
            ->assertOk();

        $userMapel = User::where('guru_id', $guruMapel->guru_id)->first();
        $userDudi = User::where('guru_id', $guruPembimbingDudi->guru_id)->first();

        $this->assertNotNull($userMapel);
        $this->assertNotNull($userDudi);
        $this->assertTrue($userMapel->hasRole('pembimbing', $periode));
        $this->assertTrue($userDudi->hasRole('pembimbing', $periode));
    }

    public function test_ptk_in_bimbing_pd_without_rombel_mapel_pkl_does_not_get_pembimbing_role(): void
    {
        [$sekolahId, $semesterId, $periode, $admin] = $this->createBaseFixture();
        $guruWali = $this->createPtk($sekolahId, 'Guru Wali');
        $guruPembimbingDudi = $this->createPtk($sekolahId, 'Guru Pembimbing Tanpa Mapel PKL');

        [, $pd] = $this->createStudentInRombel($sekolahId, $semesterId, $guruWali->guru_id);
        $this->attachBimbingPd($sekolahId, $pd, $guruPembimbingDudi);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/setting/generate-pengguna', [
                'aksi' => 'ptk',
                'sekolah_id' => $sekolahId,
                'semester_id' => $semesterId,
                'periode_aktif' => $periode,
            ])
            ->assertOk();

        $userDudi = User::where('guru_id', $guruPembimbingDudi->guru_id)->first();
        $this->assertNotNull($userDudi);
        $this->assertFalse($userDudi->hasRole('pembimbing', $periode));
    }
}
