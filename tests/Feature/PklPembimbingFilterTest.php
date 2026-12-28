<?php

namespace Tests\Feature;

use App\Models\AktPd;
use App\Models\AnggotaAktPd;
use App\Models\AnggotaRombel;
use App\Models\BimbingPd;
use App\Models\CapaianPembelajaran;
use App\Models\Dudi;
use App\Models\Mou;
use App\Models\NilaiAkhir;
use App\Models\NilaiPkl;
use App\Models\PdPkl;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\PraktikKerjaLapangan;
use App\Models\Ptk;
use App\Models\Role;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\TpMapel;
use App\Models\TpPkl;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PklPembimbingFilterTest extends TestCase
{
    use DatabaseTransactions;

    private function createPklFixture(): array
    {
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $existingRombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan belajar aktif untuk fixture test');

        $sekolahId = $existingRombel->sekolah_id;
        $semesterId = $existingRombel->semester_id;

        $guruWisnu = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Wisnu Dapodik Test',
            'nuptk' => '1111111111111111',
            'nip' => '198001012005011001',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1980-01-01',
            'status_kepegawaian_id' => 1,
            'jenis_ptk_id' => 4,
            'agama_id' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'email' => 'wisnu_test_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $guruDwiAdhi = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Dwi Adhi Pengampu Test',
            'nuptk' => '2222222222222222',
            'nip' => '198501012010011002',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1985-01-01',
            'status_kepegawaian_id' => 1,
            'jenis_ptk_id' => 11,
            'agama_id' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'email' => 'dwiadhi_test_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $guruIda = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Ida Matematika Test',
            'nuptk' => '3333333333333333',
            'nip' => '198201012008012003',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1982-01-01',
            'status_kepegawaian_id' => 1,
            'jenis_ptk_id' => 4,
            'agama_id' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'email' => 'ida_test_' . Str::random(6) . '@example.com',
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
            'nama' => '12 AK TEST',
            'guru_id' => $guruIda->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        $pdZaki = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'ZAKI TEST',
            'no_induk' => '9901',
            'nisn' => '0095126367',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2008-01-01',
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

        $pdErna = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'ERNA TEST',
            'no_induk' => '9902',
            'nisn' => '0096668601',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2008-02-01',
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

        $anggotaZaki = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $pdZaki->peserta_didik_id,
            'last_sync' => now(),
        ]);

        $anggotaErna = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $pdErna->peserta_didik_id,
            'last_sync' => now(),
        ]);

        $pbMapil = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruWisnu->guru_id,
            'guru_pengajar_id' => $guruDwiAdhi->guru_id,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'PKL_Mapil',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
        ]);

        $pbMatematika = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guruIda->guru_id,
            'guru_pengajar_id' => null,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Matematika',
            'kelompok_id' => 1,
            'no_urut' => 2,
            'last_sync' => now(),
        ]);

        $bidangUsahaId = Dudi::first()?->bidang_usaha_id ?? '01';
        $dudi1 = Dudi::create([
            'dudi_id' => (string) Str::uuid(),
            'dudi_id_dapodik' => (string) Str::uuid(),
            'bidang_usaha_id' => $bidangUsahaId,
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'sekolah_id' => $sekolahId,
            'nama' => 'DUDI TEST MAPIL',
            'alamat_jalan' => 'Jl. Test 1',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'last_sync' => now(),
        ]);

        $dudi2 = Dudi::create([
            'dudi_id' => (string) Str::uuid(),
            'dudi_id_dapodik' => (string) Str::uuid(),
            'bidang_usaha_id' => $bidangUsahaId,
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'sekolah_id' => $sekolahId,
            'nama' => 'DUDI TEST MAT',
            'alamat_jalan' => 'Jl. Test 2',
            'desa_kelurahan' => 'Test',
            'kode_wilayah' => '032700',
            'kode_pos' => '52300',
            'last_sync' => now(),
        ]);

        $mou1 = Mou::create([
            'mou_id' => (string) Str::uuid(),
            'mou_id_dapodik' => (string) Str::uuid(),
            'id_jns_ks' => 1,
            'dudi_id' => $dudi1->dudi_id,
            'dudi_id_dapodik' => $dudi1->dudi_id_dapodik,
            'sekolah_id' => $sekolahId,
            'nomor_mou' => 'MOU-1',
            'judul_mou' => 'MOU 1',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'nama_dudi' => 'DUDI TEST MAPIL',
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'last_sync' => now(),
        ]);

        $mou2 = Mou::create([
            'mou_id' => (string) Str::uuid(),
            'mou_id_dapodik' => (string) Str::uuid(),
            'id_jns_ks' => 1,
            'dudi_id' => $dudi2->dudi_id,
            'dudi_id_dapodik' => $dudi2->dudi_id_dapodik,
            'sekolah_id' => $sekolahId,
            'nomor_mou' => 'MOU-2',
            'judul_mou' => 'MOU 2',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-31',
            'nama_dudi' => 'DUDI TEST MAT',
            'nama_bidang_usaha' => 'Bidang Usaha Test',
            'last_sync' => now(),
        ]);

        $akt1 = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'mou_id' => $mou1->mou_id,
            'id_jns_akt_pd' => 1,
            'judul_akt_pd' => 'PKL_Mapil',
            'sk_tugas' => 'SK-1',
            'a_komunal' => 0,
            'last_sync' => now(),
        ]);

        $akt2 = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'mou_id' => $mou2->mou_id,
            'id_jns_akt_pd' => 1,
            'judul_akt_pd' => 'PKL_Matematika',
            'sk_tugas' => 'SK-2',
            'a_komunal' => 0,
            'last_sync' => now(),
        ]);

        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $akt1->akt_pd_id,
            'peserta_didik_id' => $pdZaki->peserta_didik_id,
            'nm_pd' => $pdZaki->nama,
            'nipd' => '9901',
            'last_sync' => now(),
        ]);

        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $akt2->akt_pd_id,
            'peserta_didik_id' => $pdErna->peserta_didik_id,
            'nm_pd' => $pdErna->nama,
            'nipd' => '9902',
            'last_sync' => now(),
        ]);

        BimbingPd::create([
            'bimbing_pd_id' => (string) Str::uuid(),
            'id_bimb_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $akt1->akt_pd_id,
            'guru_id' => $guruWisnu->guru_id,
            'ptk_id' => $guruWisnu->guru_id,
            'urutan_pembimbing' => 1,
            'last_sync' => now(),
        ]);

        BimbingPd::create([
            'bimbing_pd_id' => (string) Str::uuid(),
            'id_bimb_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $akt2->akt_pd_id,
            'guru_id' => $guruIda->guru_id,
            'ptk_id' => $guruIda->guru_id,
            'urutan_pembimbing' => 1,
            'last_sync' => now(),
        ]);

        $pklWisnu = PraktikKerjaLapangan::create([
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruWisnu->guru_id,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'akt_pd_id' => $akt1->akt_pd_id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'semester_id' => $semesterId,
            'instruktur' => 'Instruktur 1',
            'last_sync' => now(),
        ]);

        $pklIda = PraktikKerjaLapangan::create([
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruIda->guru_id,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'akt_pd_id' => $akt2->akt_pd_id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'semester_id' => $semesterId,
            'instruktur' => 'Instruktur 2',
            'last_sync' => now(),
        ]);

        PdPkl::create([
            'peserta_didik_id' => $pdZaki->peserta_didik_id,
            'pkl_id' => $pklWisnu->pkl_id,
        ]);

        PdPkl::create([
            'peserta_didik_id' => $pdErna->peserta_didik_id,
            'pkl_id' => $pklIda->pkl_id,
        ]);

        $tp = TujuanPembelajaran::create([
            'tp_id' => (string) Str::uuid(),
            'kd_id' => null,
            'cp_id' => null,
            'deskripsi' => 'TP PKL Test',
            'last_sync' => now(),
        ]);

        TpMapel::create([
            'tp_mapel_id' => (string) Str::uuid(),
            'tp_id' => $tp->tp_id,
            'pembelajaran_id' => $pbMapil->pembelajaran_id,
            'last_sync' => now(),
        ]);

        TpPkl::create([
            'tp_id' => $tp->tp_id,
            'pkl_id' => $pklWisnu->pkl_id,
        ]);

        NilaiPkl::create([
            'peserta_didik_id' => $pdZaki->peserta_didik_id,
            'pkl_id' => $pklWisnu->pkl_id,
            'tp_id' => $tp->tp_id,
            'nilai' => 48,
            'deskripsi' => 'Deskripsi Zaki',
        ]);

        $user = User::first();
        $semesterModel = Semester::find($semesterId);
        if ($user && $semesterModel) {
            $adminRole = \App\Models\Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Administrator']);
            $team = \App\Models\Team::firstOrCreate(['name' => $semesterModel->nama], ['display_name' => $semesterModel->nama]);
            if (!$user->hasRole('admin', $team)) {
                $user->addRole($adminRole, $team);
            }
        }

        return compact(
            'user',
            'sekolahId',
            'semesterId',
            'guruWisnu',
            'guruDwiAdhi',
            'guruIda',
            'rombel',
            'pdZaki',
            'pdErna',
            'anggotaZaki',
            'anggotaErna',
            'pbMapil',
            'pbMatematika',
            'dudi1',
            'akt1',
            'pklWisnu',
            'pklIda',
            'tp'
        );
    }

    public function test_detil_penilaian_pkl_only_returns_students_for_that_pembimbing(): void
    {
        $f = $this->createPklFixture();

        $resMapil = $this->actingAs($f['user'])->postJson('/api/dashboard/detil-penilaian', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resMapil->assertStatus(200);
        $siswaMapil = collect($resMapil->json('data_siswa'))->pluck('peserta_didik_id')->all();
        $this->assertEquals([$f['pdZaki']->peserta_didik_id], $siswaMapil);

        $resMat = $this->actingAs($f['user'])->postJson('/api/dashboard/detil-penilaian', [
            'pembelajaran_id' => $f['pbMatematika']->pembelajaran_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resMat->assertStatus(200);
        $siswaMat = collect($resMat->json('data_siswa'))->pluck('peserta_didik_id')->all();
        $this->assertEquals([$f['pdErna']->peserta_didik_id], $siswaMat);
    }

    public function test_wali_counts_pd_pkl_and_dinilai_per_pembimbing(): void
    {
        $f = $this->createPklFixture();

        $resWali = $this->actingAs($f['user'])->postJson('/api/dashboard/wali', [
            'guru_id' => $f['guruIda']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
        ]);
        $resWali->assertStatus(200);

        $rows = collect($resWali->json('pembelajaran'))->keyBy('pembelajaran_id');
        $mapil = $rows->get($f['pbMapil']->pembelajaran_id);
        $mat = $rows->get($f['pbMatematika']->pembelajaran_id);

        $this->assertEquals(1, $mapil['pd_pkl_count']);
        $this->assertEquals(1, $mapil['pd_pkl_dinilai']);
        $this->assertEquals(1, $mat['pd_pkl_count']);
        $this->assertEquals(0, $mat['pd_pkl_dinilai']);
    }

    public function test_generate_nilai_pkl_only_generates_for_matching_pembimbing(): void
    {
        $f = $this->createPklFixture();

        // Matematika (Ida) belum ada nilai_pkl untuk Erna -> harus warning, tidak boleh generate nilai Zaki
        $resMat = $this->actingAs($f['user'])->postJson('/api/dashboard/generate-nilai', [
            'pembelajaran_id' => $f['pbMatematika']->pembelajaran_id,
            'mata_pelajaran_id' => '800001000',
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resMat->assertStatus(200)->assertJson(['color' => 'warning']);
        $this->assertDatabaseMissing('nilai_akhir', [
            'pembelajaran_id' => $f['pbMatematika']->pembelajaran_id,
            'anggota_rombel_id' => $f['anggotaZaki']->anggota_rombel_id,
        ]);

        // PKL_Mapil (Wisnu / Dwi Adhi) -> hanya generate NilaiAkhir untuk Zaki, tidak untuk Erna
        $resMapil = $this->actingAs($f['user'])->postJson('/api/dashboard/generate-nilai', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'mata_pelajaran_id' => '800001000',
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resMapil->assertStatus(200)->assertJson(['color' => 'success']);
        $this->assertDatabaseHas('nilai_akhir', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'anggota_rombel_id' => $f['anggotaZaki']->anggota_rombel_id,
            'nilai' => 48,
        ]);
        $this->assertDatabaseMissing('nilai_akhir', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'anggota_rombel_id' => $f['anggotaErna']->anggota_rombel_id,
        ]);
    }

    public function test_guru_pengajar_can_access_pkl_and_save_under_dapodik_guru_id(): void
    {
        $f = $this->createPklFixture();

        // index() dengan guru_id Dwi Adhi harus menampilkan PKL milik Wisnu
        $resIndex = $this->actingAs($f['user'])->getJson('/api/praktik-kerja-lapangan?' . http_build_query([
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'sortby' => 'created_at',
            'sortbydesc' => 'ASC',
            'per_page' => 10,
        ]));
        $resIndex->assertStatus(200);
        $pklIds = collect($resIndex->json('data.data'))->pluck('pkl_id')->all();
        $this->assertContains($f['pklWisnu']->pkl_id, $pklIds);
        $this->assertNotContains($f['pklIda']->pkl_id, $pklIds);

        // get_dudi & get_akt_pd dengan guru_id Dwi Adhi harus mengembalikan DUDI & AktPd Wisnu
        $resDudi = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'dudi',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDudi->assertStatus(200);
        $this->assertContains($f['dudi1']->dudi_id, collect($resDudi->json())->pluck('dudi_id')->all());

        // save(aksi=add) oleh Dwi Adhi harus menyimpan praktik_kerja_lapangan.guru_id = Wisnu (sesuai Dapodik)
        $resSave = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/save', [
            'aksi' => 'add',
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'tingkat' => 12,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'dudi_id' => $f['dudi1']->dudi_id,
            'akt_pd_id' => $f['akt1']->akt_pd_id,
            'tanggal_mulai' => '2026-07-02',
            'tanggal_selesai' => '2026-12-02',
            'instruktur' => 'Instruktur Baru',
            'tp_id' => [$f['tp']->tp_id],
        ]);
        $resSave->assertStatus(200)->assertJson(['color' => 'success']);
        $this->assertDatabaseHas('praktik_kerja_lapangan', [
            'akt_pd_id' => $f['akt1']->akt_pd_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'instruktur' => 'Instruktur Baru',
            'guru_id' => $f['guruWisnu']->guru_id,
        ]);
    }

    public function test_pembimbing_role_query_includes_guru_pengajar_id(): void
    {
        $f = $this->createPklFixture();

        $userDwi = User::create([
            'name' => $f['guruDwiAdhi']->nama,
            'email' => $f['guruDwiAdhi']->email,
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'last_sync' => now(),
        ]);

        // Simulasikan logika cek role pembimbing pada SettingController
        $pembimbingRole = Role::where('name', 'pembimbing')->first();
        $this->assertNotNull($pembimbingRole);

        $controller = new \App\Http\Controllers\SettingController();
        $method = new \ReflectionMethod($controller, 'hasMapelPkl');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($controller, $f['guruDwiAdhi']->guru_id, $f['semesterId']));
        $this->assertTrue($method->invoke($controller, $f['guruWisnu']->guru_id, $f['semesterId']));
    }

    public function test_clearing_nilai_pkl_deletes_nilai_without_error(): void
    {
        $f = $this->createPklFixture();
        $key = $f['tp']->tp_id . '#' . $f['pdZaki']->peserta_didik_id;

        $res = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/save', [
            'aksi' => 'nilai',
            'pkl_id' => $f['pklWisnu']->pkl_id,
            'nilai' => [
                $key => null,
            ],
            'deskripsi' => [
                $key => null,
            ],
            'catatan' => [
                $f['pdZaki']->peserta_didik_id => null,
            ],
        ]);

        $res->assertStatus(200)->assertJson(['color' => 'success']);
        $this->assertDatabaseMissing('nilai_pkl', [
            'peserta_didik_id' => $f['pdZaki']->peserta_didik_id,
            'pkl_id' => $f['pklWisnu']->pkl_id,
            'tp_id' => $f['tp']->tp_id,
        ]);
        $this->assertDatabaseHas('pd_pkl', [
            'peserta_didik_id' => $f['pdZaki']->peserta_didik_id,
            'pkl_id' => $f['pklWisnu']->pkl_id,
        ]);
    }

    public function test_mapping_tp_pkl_returns_all_rombels_and_saves_for_null_kelompok_and_bimbing_pd(): void
    {
        $f = $this->createPklFixture();
        $pembimbingRole = Role::where('name', 'pembimbing')->first();
        $userDwi = User::create([
            'name' => $f['guruDwiAdhi']->nama,
            'email' => $f['guruDwiAdhi']->email,
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'last_sync' => now(),
        ]);
        $semester = Semester::find($f['semesterId']);
        $periodeAktif = $semester?->nama ?? $f['semesterId'];
        if ($pembimbingRole) {
            $userDwi->addRole($pembimbingRole, $periodeAktif);
        }

        $cp = CapaianPembelajaran::create([
            'cp_id' => ((int) CapaianPembelajaran::max('cp_id')) + 1,
            'mata_pelajaran_id' => 800001000,
            'fase' => 'F',
            'elemen' => 'Internalisasi Soft Skills',
            'deskripsi' => 'CP PKL Test',
            'aktif' => 1,
            'last_sync' => now(),
        ]);

        $tpCp = TujuanPembelajaran::create([
            'tp_id' => (string) Str::uuid(),
            'kd_id' => null,
            'cp_id' => $cp->cp_id,
            'deskripsi' => 'TP PKL Multi Rombel Test',
            'last_sync' => now(),
        ]);

        // Rombel 2: guru_pengajar_id = guruDwiAdhi, namun kelompok_id & no_urut NULL
        $rombel2 = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'jurusan_id' => $f['rombel']->jurusan_id,
            'jurusan_sp_id' => $f['rombel']->jurusan_sp_id,
            'kurikulum_id' => $f['rombel']->kurikulum_id,
            'nama' => '12 ATPH 2 TEST',
            'guru_id' => $f['guruIda']->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        $pbRombel2 = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $rombel2->rombongan_belajar_id,
            'guru_id' => $f['guruIda']->guru_id,
            'guru_pengajar_id' => $f['guruDwiAdhi']->guru_id,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => null,
            'no_urut' => null,
            'last_sync' => now(),
        ]);

        // Rombel 3: guruDwiAdhi TIDAK ada di pembelajaran, hanya sebagai pembimbing di bimbing_pd
        $rombel3 = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'jurusan_id' => $f['rombel']->jurusan_id,
            'jurusan_sp_id' => $f['rombel']->jurusan_sp_id,
            'kurikulum_id' => $f['rombel']->kurikulum_id,
            'nama' => '12 ATPH 3 TEST',
            'guru_id' => $f['guruIda']->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        $pbRombel3 = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $rombel3->rombongan_belajar_id,
            'guru_id' => $f['guruIda']->guru_id,
            'guru_pengajar_id' => null,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
        ]);

        $pdRombel3 = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'nama' => 'SISWA BIMBING PD TEST',
            'no_induk' => '9903',
            'nisn' => '0095126399',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2008-03-01',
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
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $rombel3->rombongan_belajar_id,
            'peserta_didik_id' => $pdRombel3->peserta_didik_id,
            'last_sync' => now(),
        ]);

        $akt3 = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'mou_id' => $f['dudi1']->mou()->first()?->mou_id ?? Mou::where('dudi_id', $f['dudi1']->dudi_id)->value('mou_id'),
            'id_jns_akt_pd' => 1,
            'judul_akt_pd' => 'PKL BimbingPd Rombel 3',
            'sk_tugas' => 'SK-3',
            'a_komunal' => 0,
            'last_sync' => now(),
        ]);

        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'akt_pd_id' => $akt3->akt_pd_id,
            'peserta_didik_id' => $pdRombel3->peserta_didik_id,
            'nm_pd' => $pdRombel3->nama,
            'nipd' => '9903',
            'last_sync' => now(),
        ]);

        BimbingPd::create([
            'bimbing_pd_id' => (string) Str::uuid(),
            'id_bimb_pd' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'akt_pd_id' => $akt3->akt_pd_id,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'ptk_id' => $f['guruDwiAdhi']->guru_id,
            'urutan_pembimbing' => 1,
            'last_sync' => now(),
        ]);

        // 1. Referensi > Tujuan Pembelajaran > Mapping Rombel harus memunculkan ke-3 rombel
        $resRombel = $this->actingAs($userDwi)->postJson('/api/referensi/get-data', [
            'data' => 'rombel',
            'mapping' => 1,
            'tp_id' => $tpCp->tp_id,
            'tingkat' => 12,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'periode_aktif' => $periodeAktif,
        ]);
        $resRombel->assertStatus(200);
        $rombelIds = collect($resRombel->json())->pluck('rombongan_belajar_id')->all();
        $this->assertContains($f['rombel']->rombongan_belajar_id, $rombelIds);
        $this->assertContains($rombel2->rombongan_belajar_id, $rombelIds);
        $this->assertContains($rombel3->rombongan_belajar_id, $rombelIds);

        // 2. Simpan Mapping TP untuk ke-3 rombel
        $resSave = $this->actingAs($userDwi)->postJson('/api/referensi/tujuan-pembelajaran/save', [
            'aksi' => 'mapping',
            'tp_id' => $tpCp->tp_id,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => [
                $f['rombel']->rombongan_belajar_id,
                $rombel2->rombongan_belajar_id,
                $rombel3->rombongan_belajar_id,
            ],
        ]);
        $resSave->assertStatus(200)->assertJson(['color' => 'success']);
        $this->assertDatabaseHas('tp_mapel', [
            'tp_id' => $tpCp->tp_id,
            'pembelajaran_id' => $pbRombel2->pembelajaran_id,
        ]);
        $this->assertDatabaseHas('tp_mapel', [
            'tp_id' => $tpCp->tp_id,
            'pembelajaran_id' => $pbRombel3->pembelajaran_id,
        ]);

        // 3. PKL > Perencanaan: get_rombel dan get_tp juga harus menyertakan rombel3 (bimbing_pd)
        $resPklRombel = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'rombel',
            'tingkat' => 12,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ]);
        $resPklRombel->assertStatus(200);
        $pklRombelIds = collect($resPklRombel->json())->pluck('rombongan_belajar_id')->all();
        $this->assertContains($f['rombel']->rombongan_belajar_id, $pklRombelIds);
        $this->assertContains($rombel2->rombongan_belajar_id, $pklRombelIds);
        $this->assertContains($rombel3->rombongan_belajar_id, $pklRombelIds);

        $resPklTp = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'tp',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
        ]);
        $resPklTp->assertStatus(200);
        $pklTpIds = collect($resPklTp->json())->pluck('tp_id')->all();
        $this->assertContains($tpCp->tp_id, $pklTpIds);
    }

    public function test_non_pkl_keeps_kelompok_constraint_and_unrelated_teacher_isolated(): void
    {
        $f = $this->createPklFixture();

        $nonPklMapelId = CapaianPembelajaran::where('mata_pelajaran_id', '<>', 800001000)->value('mata_pelajaran_id')
            ?? \DB::table('ref.mata_pelajaran')->where('mata_pelajaran_id', '<>', 800001000)->value('mata_pelajaran_id');
        $cpNonPkl = CapaianPembelajaran::create([
            'cp_id' => ((int) CapaianPembelajaran::max('cp_id')) + 1,
            'mata_pelajaran_id' => $nonPklMapelId,
            'fase' => 'F',
            'elemen' => 'Non PKL',
            'deskripsi' => 'CP Non PKL Test',
            'aktif' => 1,
            'last_sync' => now(),
        ]);

        $tpNonPkl = TujuanPembelajaran::create([
            'tp_id' => (string) Str::uuid(),
            'kd_id' => null,
            'cp_id' => $cpNonPkl->cp_id,
            'deskripsi' => 'TP Non PKL Test',
            'last_sync' => now(),
        ]);

        $rombelNonPklNull = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'jurusan_id' => $f['rombel']->jurusan_id,
            'jurusan_sp_id' => $f['rombel']->jurusan_sp_id,
            'kurikulum_id' => $f['rombel']->kurikulum_id,
            'nama' => '12 NON PKL NULL',
            'guru_id' => $f['guruIda']->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $rombelNonPklNull->rombongan_belajar_id,
            'guru_id' => $f['guruWisnu']->guru_id,
            'guru_pengajar_id' => $f['guruDwiAdhi']->guru_id,
            'mata_pelajaran_id' => $nonPklMapelId,
            'nama_mata_pelajaran' => 'Mapel Non PKL',
            'kelompok_id' => null,
            'no_urut' => null,
            'last_sync' => now(),
        ]);

        // Non-PKL dengan kelompok_id/no_urut NULL tidak boleh muncul
        $resNonPkl = $this->actingAs($f['user'])->postJson('/api/referensi/get-data', [
            'data' => 'rombel',
            'mapping' => 1,
            'tp_id' => $tpNonPkl->tp_id,
            'tingkat' => 12,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'periode_aktif' => Semester::find($f['semesterId'])?->nama ?? $f['semesterId'],
        ]);
        $resNonPkl->assertStatus(200);
        $this->assertNotContains(
            $rombelNonPklNull->rombongan_belajar_id,
            collect($resNonPkl->json())->pluck('rombongan_belajar_id')->all()
        );

        // Guru lain (guruIda tidak membimbing akt1/rombel Wisnu di bimbing_pd? Di fixture Ida membimbing akt2 pada rombel yang sama,
        // jadi buat rombel PKL baru milik Wisnu saja tanpa Ida)
        $rombelWisnuOnly = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'jurusan_id' => $f['rombel']->jurusan_id,
            'jurusan_sp_id' => $f['rombel']->jurusan_sp_id,
            'kurikulum_id' => $f['rombel']->kurikulum_id,
            'nama' => '12 PKL WISNU ONLY',
            'guru_id' => $f['guruWisnu']->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'kunci_nilai' => 0,
            'last_sync' => now(),
        ]);

        Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $rombelWisnuOnly->rombongan_belajar_id,
            'guru_id' => $f['guruWisnu']->guru_id,
            'guru_pengajar_id' => null,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'Praktik Kerja Lapangan',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
        ]);

        $resIdaPkl = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'rombel',
            'tingkat' => 12,
            'guru_id' => $f['guruIda']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
        ]);
        $resIdaPkl->assertStatus(200);
        $this->assertNotContains(
            $rombelWisnuOnly->rombongan_belajar_id,
            collect($resIdaPkl->json())->pluck('rombongan_belajar_id')->all()
        );
    }

    public function test_generate_pengguna_ptk_guards_default_password_column_and_assigns_pembimbing(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);

        $res = $this->actingAs($f['user'])->postJson('/api/setting/generate-pengguna', [
            'aksi' => 'ptk',
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'periode_aktif' => $semester->nama,
        ]);

        $res->assertStatus(200)->assertJson(['color' => 'success']);

        $userDwi = User::where('guru_id', $f['guruDwiAdhi']->guru_id)->first();
        $this->assertNotNull($userDwi);
        $this->assertTrue($userDwi->hasRole('pembimbing', $semester->nama));

        $source = file_get_contents(app_path('Http/Controllers/SettingController.php'));
        $this->assertSame(1, preg_match_all('/User::ensureDefaultPasswordColumn\(\)/', $source));
        $this->assertStringContainsString("method_exists(User::class, 'ensureDefaultPasswordColumn')", $source);
    }

    public function test_beranda_hides_pkl_without_students_and_hides_delegated_pkl_from_dapodik_guru(): void
    {
        $f = $this->createPklFixture();

        // PKL_Aswaja has guru_id = Dwi Adhi, guru_pengajar_id = Ida, and 0 students in PKS Dapodik / pd_pkl.
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);
        $pembAswaja = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'guru_pengajar_id' => $f['guruIda']->guru_id,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'PKL_Aswaja',
            'kelompok_id' => 1,
            'no_urut' => 3,
            'last_sync' => now(),
        ]);

        $semester = Semester::find($f['semesterId']);
        $guruUser = User::create([
            'name' => 'Guru Test Beranda',
            'email' => 'guru.beranda.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'last_sync' => now(),
        ]);
        $guruUser->addRole('guru', $semester->nama);

        // Ensure Wisnu (Dapodik guru_id for PKL_Mapil delegated to Dwi Adhi) does NOT see PKL_Mapil in Beranda.
        $resWisnu = $this->actingAs($guruUser)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruWisnu']->guru_id,
        ]);
        $resWisnu->assertStatus(200);
        $this->assertNotContains(
            $f['pbMapil']->pembelajaran_id,
            collect($resWisnu->json('pembelajaran'))->pluck('pembelajaran_id')->all()
        );

        // Dwi Adhi sees PKL_Mapil (delegated to him with students) and does NOT see PKL_Aswaja.
        $resDwi = $this->actingAs($guruUser)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
        ]);
        $resDwi->assertStatus(200);
        $dwiIds = collect($resDwi->json('pembelajaran'))->pluck('pembelajaran_id')->all();
        $this->assertContains($f['pbMapil']->pembelajaran_id, $dwiIds);
        $this->assertNotContains($pembAswaja->pembelajaran_id, $dwiIds);

        // Ida sees PKL_Matematika (has student Erna) and does NOT see PKL_Aswaja (0 students).
        $resIda = $this->actingAs($guruUser)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
        ]);
        $resIda->assertStatus(200);
        $idaIds = collect($resIda->json('pembelajaran'))->pluck('pembelajaran_id')->all();
        $this->assertContains($f['pbMatematika']->pembelajaran_id, $idaIds);
        $this->assertNotContains($pembAswaja->pembelajaran_id, $idaIds);
    }

    public function test_beranda_and_detil_separate_multiple_pkl_subjects_for_same_guru_in_same_rombel(): void
    {
        $f = $this->createPklFixture();

        // Update existing akt_pd for Ida to match pbMatematika's nama_mata_pelajaran.
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);

        // Create a second PKL subject for Ida in the same rombel: PKL_KIK with its own student.
        $pdBudi = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'nama' => 'BUDI PKL KIK',
            'no_induk' => '9903',
            'nisn' => '0099990003',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '2008-03-03',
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
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'peserta_didik_id' => $pdBudi->peserta_didik_id,
            'semester_id' => $f['semesterId'],
            'last_sync' => now(),
        ]);

        $aktKik = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'mou_id' => AktPd::find($f['pklIda']->akt_pd_id)->mou_id,
            'id_jns_akt_pd' => 1,
            'judul_akt_pd' => 'PKL_KIK',
            'sk_tugas' => 'SK-KIK',
            'a_komunal' => 0,
            'last_sync' => now(),
        ]);
        BimbingPd::create([
            'bimbing_pd_id' => (string) Str::uuid(),
            'id_bimb_pd' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'akt_pd_id' => $aktKik->akt_pd_id,
            'guru_id' => $f['guruIda']->guru_id,
            'ptk_id' => $f['guruIda']->guru_id,
            'urutan_pembimbing' => 1,
            'last_sync' => now(),
        ]);
        $pklKik = PraktikKerjaLapangan::create([
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $aktKik->akt_pd_id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur KIK',
            'last_sync' => now(),
        ]);
        PdPkl::create([
            'peserta_didik_id' => $pdBudi->peserta_didik_id,
            'pkl_id' => $pklKik->pkl_id,
        ]);

        $pembKik = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'guru_id' => $f['guruIda']->guru_id,
            'guru_pengajar_id' => null,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'PKL_KIK',
            'kelompok_id' => 1,
            'no_urut' => 4,
            'last_sync' => now(),
        ]);

        $semester = Semester::find($f['semesterId']);
        $guruUser = User::create([
            'name' => 'Guru Test Multi PKL',
            'email' => 'guru.multipkl.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'last_sync' => now(),
        ]);
        $guruUser->addRole('guru', $semester->nama);

        $resIda = $this->actingAs($guruUser)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
        ]);
        $resIda->assertStatus(200);
        $byId = collect($resIda->json('pembelajaran'))->keyBy('pembelajaran_id');
        $this->assertSame(1, $byId[$f['pbMatematika']->pembelajaran_id]['pd_pkl_count']);
        $this->assertSame(1, $byId[$pembKik->pembelajaran_id]['pd_pkl_count']);

        $resDetilKik = $this->actingAs($guruUser)->postJson('/api/dashboard/detil-penilaian', [
            'pembelajaran_id' => $pembKik->pembelajaran_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDetilKik->assertStatus(200);
        $this->assertSame(
            [$pdBudi->peserta_didik_id],
            collect($resDetilKik->json('data_siswa'))->pluck('peserta_didik_id')->all()
        );
    }

    public function test_pkl_perencanaan_dudi_akt_pd_and_rapor_scope_to_effective_pembelajaran_judul(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);

        $guruTyas = $f['guruIda']->replicate();
        $guruTyas->guru_id = (string) Str::uuid();
        $guruTyas->nama = 'Tyas Pengampu PKL';
        $guruTyas->save();

        // Set judul_akt_pd pada akt1 agar cocok dengan nama_mata_pelajaran 'PKL_Mapil'
        $f['akt1']->update(['judul_akt_pd' => 'PKL_Mapil']);

        // Buat pembelajaran PKL kedua dengan guru_id Dapodik sama (guruWisnu) tapi pengampu berbeda (guruTyas)
        Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'guru_id' => $f['guruWisnu']->guru_id,
            'guru_pengajar_id' => $guruTyas->guru_id,
            'mata_pelajaran_id' => 800001000,
            'nama_mata_pelajaran' => 'PKL_Indonesia',
            'kelompok_id' => 1,
            'no_urut' => 3,
            'last_sync' => now(),
        ]);

        $dudiIndo = $f['dudi1']->replicate();
        $dudiIndo->dudi_id = (string) Str::uuid();
        $dudiIndo->nama = 'DUDI Indonesia Test';
        $dudiIndo->save();

        $mouIndo = \App\Models\Mou::find($f['akt1']->mou_id)->replicate();
        $mouIndo->mou_id = (string) Str::uuid();
        $mouIndo->dudi_id = $dudiIndo->dudi_id;
        $mouIndo->save();

        $aktPdIndo = $f['akt1']->replicate();
        $aktPdIndo->akt_pd_id = (string) Str::uuid();
        $aktPdIndo->mou_id = $mouIndo->mou_id;
        $aktPdIndo->judul_akt_pd = 'PKL_Indonesia';
        $aktPdIndo->save();
        $bimbIndo = BimbingPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $bimbIndo->bimbing_pd_id = (string) Str::uuid();
        $bimbIndo->id_bimb_pd = (string) Str::uuid();
        $bimbIndo->akt_pd_id = $aktPdIndo->akt_pd_id;
        $bimbIndo->guru_id = $f['guruWisnu']->guru_id;
        $bimbIndo->save();

        $angIndo = AnggotaAktPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $angIndo->anggota_akt_pd_id = (string) Str::uuid();
        $angIndo->id_ang_akt_pd = (string) Str::uuid();
        $angIndo->akt_pd_id = $aktPdIndo->akt_pd_id;
        $angIndo->peserta_didik_id = $f['pdErna']->peserta_didik_id;
        $angIndo->nm_pd = $f['pdErna']->nama;
        $angIndo->nipd = $f['pdErna']->no_induk;
        $angIndo->save();
        $pklIndo = PraktikKerjaLapangan::create([
            'pkl_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruWisnu']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $aktPdIndo->akt_pd_id,
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-12-31',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur Indo',
        ]);
        PdPkl::create([
            'peserta_didik_id' => $f['pdErna']->peserta_didik_id,
            'pkl_id' => $pklIndo->pkl_id,
        ]);

        $userDwi = User::create([
            'name' => 'Dwi Pengampu PKL',
            'email' => 'dwi.scope.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'last_sync' => now(),
        ]);
        $userDwi->addRole('guru', $semester->nama);

        // 1. /api/praktik-kerja-lapangan (Perencanaan) untuk Dwi hanya menampilkan PKL_Mapil, bukan PKL_Indonesia
        $resIndex = $this->actingAs($userDwi)->getJson('/api/praktik-kerja-lapangan?' . http_build_query([
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'per_page' => 25,
            'sortby' => 'created_at',
            'sortbydesc' => 'DESC',
        ]));
        $resIndex->assertStatus(200);
        $this->assertSame(
            [$f['pklWisnu']->pkl_id],
            collect($resIndex->json('data.data'))->pluck('pkl_id')->all()
        );

        // 2. get_dudi & get_akt_pd untuk Dwi hanya menampilkan DUDI/PKS PKL_Mapil
        $resDudi = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'dudi',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDudi->assertStatus(200);
        $this->assertSame(
            [$f['dudi1']->dudi_id],
            collect($resDudi->json())->pluck('dudi_id')->all()
        );

        $resAktIndo = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'akt-pd',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'dudi_id' => $dudiIndo->dudi_id,
        ]);
        $resAktIndo->assertStatus(200);
        $this->assertSame([], $resAktIndo->json());

        // 3. get_pkl & get_rapor untuk Dwi hanya menampilkan PKL_Mapil & Zaki
        $resGetPkl = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'pkl',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resGetPkl->assertStatus(200);
        $this->assertSame([$f['pklWisnu']->pkl_id], collect($resGetPkl->json())->pluck('pkl_id')->all());

        $resRapor = $this->actingAs($userDwi)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'rapor',
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'semester_id' => $f['semesterId'],
        ]);
        $resRapor->assertStatus(200);
        $this->assertSame([$f['pdZaki']->peserta_didik_id], collect($resRapor->json())->pluck('peserta_didik_id')->all());

        // 4. Guru Dapodik (Wisnu) yang semua PKL-nya didelegasikan tidak melihat perencanaan orang lain
        $userWisnu = User::create([
            'name' => 'Wisnu Dapodik PKL',
            'email' => 'wisnu.scope.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruWisnu']->guru_id,
            'last_sync' => now(),
        ]);
        $userWisnu->addRole('guru', $semester->nama);

        $resWisnu = $this->actingAs($userWisnu)->getJson('/api/praktik-kerja-lapangan?' . http_build_query([
            'guru_id' => $f['guruWisnu']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'per_page' => 25,
            'sortby' => 'created_at',
            'sortbydesc' => 'DESC',
        ]));
        $resWisnu->assertStatus(200);
        $this->assertSame([], $resWisnu->json('data.data'));
    }

    public function test_detil_penilaian_deduplicates_student_present_in_multiple_pd_pkl(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);

        $pklMapil2 = PraktikKerjaLapangan::create([
            'pkl_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruWisnu']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $f['akt1']->akt_pd_id,
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-12-31',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur 2',
        ]);
        PdPkl::create([
            'peserta_didik_id' => $f['pdZaki']->peserta_didik_id,
            'pkl_id' => $pklMapil2->pkl_id,
        ]);

        $userDwi = User::create([
            'name' => 'Dwi Dedup PKL',
            'email' => 'dwi.dedup.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruDwiAdhi']->guru_id,
            'last_sync' => now(),
        ]);
        $userDwi->addRole('guru', $semester->nama);

        $resDetil = $this->actingAs($userDwi)->postJson('/api/dashboard/detil-penilaian', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDetil->assertStatus(200);
        $this->assertSame(
            [$f['pdZaki']->peserta_didik_id],
            collect($resDetil->json('data_siswa'))->pluck('peserta_didik_id')->all()
        );
    }

    public function test_dashboard_hides_pkl_when_akt_pd_already_planned_by_another_guru(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => $f['pbMatematika']->nama_mata_pelajaran,
        ]);

        // Pembelajaran PKL_Jawa dipegang oleh Ida di Dapodik + bimbing_pd Ida,
        // namun praktik_kerja_lapangan & pd_pkl untuk akt_pd PKL_Jawa sudah dibuat oleh Wisnu.
        $pbJawa = $f['pbMapil']->replicate();
        $pbJawa->pembelajaran_id = (string) Str::uuid();
        $pbJawa->guru_id = $f['guruIda']->guru_id;
        $pbJawa->guru_pengajar_id = null;
        $pbJawa->nama_mata_pelajaran = 'PKL_Jawa';
        $pbJawa->no_urut = 99;
        $pbJawa->save();

        $aktJawa = $f['akt1']->replicate();
        $aktJawa->akt_pd_id = (string) Str::uuid();
        $aktJawa->judul_akt_pd = 'PKL_Jawa';
        $aktJawa->sk_tugas = 'SK-JAWA-01';
        $aktJawa->save();
        $bimbingJawa = \App\Models\BimbingPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $bimbingJawa->bimbing_pd_id = (string) Str::uuid();
        $bimbingJawa->id_bimb_pd = (string) Str::uuid();
        $bimbingJawa->akt_pd_id = $aktJawa->akt_pd_id;
        $bimbingJawa->guru_id = $f['guruIda']->guru_id;
        $bimbingJawa->save();

        $anggotaJawa = \App\Models\AnggotaAktPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $anggotaJawa->anggota_akt_pd_id = (string) Str::uuid();
        $anggotaJawa->id_ang_akt_pd = (string) Str::uuid();
        $anggotaJawa->akt_pd_id = $aktJawa->akt_pd_id;
        $anggotaJawa->peserta_didik_id = $f['pdErna']->peserta_didik_id;
        $anggotaJawa->save();

        $pklJawaByWisnu = PraktikKerjaLapangan::create([
            'pkl_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruWisnu']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $aktJawa->akt_pd_id,
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-12-31',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur Jawa',
        ]);
        PdPkl::create([
            'peserta_didik_id' => $f['pdErna']->peserta_didik_id,
            'pkl_id' => $pklJawaByWisnu->pkl_id,
        ]);

        $userIda = User::create([
            'name' => 'Ida Dashboard PKL',
            'email' => 'ida.dash.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'last_sync' => now(),
        ]);
        $userIda->addRole('guru', $semester->nama);

        $res = $this->actingAs($userIda)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'guru_id' => $f['guruIda']->guru_id,
        ]);
        $res->assertStatus(200);
        $pembelajaranIds = collect($res->json('pembelajaran'))->pluck('pembelajaran_id')->all();
        $this->assertContains($f['pbMatematika']->pembelajaran_id, $pembelajaranIds);
        $this->assertNotContains($pbJawa->pembelajaran_id, $pembelajaranIds);
    }

    public function test_pkl_prefix_mismatch_between_nama_mapel_and_judul_akt_pd_works_in_dudi_and_dashboard(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);

        // Guru Indah memiliki 2 pembelajaran PKL di rombel yang sama tanpa awalan "PKL_"
        // (Pancasila & KIK), sedangkan di Dapodik judul_akt_pd memakai awalan "PKL_"
        // (PKL_Pancasila & PKL_KIK).
        $pbPancasila = $f['pbMatematika']->replicate();
        $pbPancasila->pembelajaran_id = (string) Str::uuid();
        $pbPancasila->guru_id = $f['guruIda']->guru_id;
        $pbPancasila->guru_pengajar_id = null;
        $pbPancasila->nama_mata_pelajaran = 'Pancasila';
        $pbPancasila->no_urut = 91;
        $pbPancasila->save();

        $pbKik = $f['pbMatematika']->replicate();
        $pbKik->pembelajaran_id = (string) Str::uuid();
        $pbKik->guru_id = $f['guruIda']->guru_id;
        $pbKik->guru_pengajar_id = null;
        $pbKik->nama_mata_pelajaran = 'KIK';
        $pbKik->no_urut = 92;
        $pbKik->save();

        // Hapus pembelajaran Matematika milik Ida agar fokus 2 mapel ini saja
        $f['pbMatematika']->delete();

        $aktKik = $f['akt1']->replicate();
        $aktKik->akt_pd_id = (string) Str::uuid();
        $aktKik->judul_akt_pd = 'PKL_KIK';
        $aktKik->sk_tugas = 'SK-KIK-01';
        $aktKik->save();

        $bimbingKik = \App\Models\BimbingPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $bimbingKik->bimbing_pd_id = (string) Str::uuid();
        $bimbingKik->id_bimb_pd = (string) Str::uuid();
        $bimbingKik->akt_pd_id = $aktKik->akt_pd_id;
        $bimbingKik->guru_id = $f['guruIda']->guru_id;
        $bimbingKik->save();

        $anggotaKik = \App\Models\AnggotaAktPd::where('akt_pd_id', $f['akt1']->akt_pd_id)->first()->replicate();
        $anggotaKik->anggota_akt_pd_id = (string) Str::uuid();
        $anggotaKik->id_ang_akt_pd = (string) Str::uuid();
        $anggotaKik->akt_pd_id = $aktKik->akt_pd_id;
        $anggotaKik->peserta_didik_id = $f['pdErna']->peserta_didik_id;
        $anggotaKik->save();

        // Update akt_pd milik pklIda (yang sudah punya pklIda + pdErna + nilai) menjadi PKL_Pancasila
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update([
            'judul_akt_pd' => 'PKL_Pancasila',
        ]);

        // Buat rencana PKL_KIK untuk Ida + Erna
        $pklKik = PraktikKerjaLapangan::create([
            'pkl_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $aktKik->akt_pd_id,
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-12-31',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur KIK',
        ]);
        PdPkl::create([
            'peserta_didik_id' => $f['pdErna']->peserta_didik_id,
            'pkl_id' => $pklKik->pkl_id,
        ]);

        $userIda = User::create([
            'name' => 'Ida Prefix PKL',
            'email' => 'ida.prefix.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'last_sync' => now(),
        ]);
        $userIda->addRole('guru', $semester->nama);
        $userIda->addRole('pembimbing', $semester->nama);

        // 1. Perencanaan: get-dudi & get-akt-pd harus menemukan DUDI/PKS PKL_KIK & PKL_Pancasila
        $resDudi = $this->actingAs($userIda)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'dudi',
            'guru_id' => $f['guruIda']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDudi->assertStatus(200);
        $this->assertNotEmpty($resDudi->json());

        // 2. Beranda Guru: Pancasila & KIK harus menampilkan pd_pkl_count = 1
        $resDash = $this->actingAs($userIda)->postJson('/api/dashboard', [
            'periode_aktif' => $semester->nama,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'guru_id' => $f['guruIda']->guru_id,
        ]);
        $resDash->assertStatus(200);
        $byMapel = collect($resDash->json('pembelajaran'))->keyBy('pembelajaran_id');
        $this->assertSame(1, $byMapel->get($pbPancasila->pembelajaran_id)['pd_pkl_count'] ?? null);
        $this->assertSame(1, $byMapel->get($pbKik->pembelajaran_id)['pd_pkl_count'] ?? null);

        // 3. Detil Penilaian untuk KIK harus mengembalikan siswa PKL_KIK
        $resDetil = $this->actingAs($userIda)->postJson('/api/dashboard/detil-penilaian', [
            'pembelajaran_id' => $pbKik->pembelajaran_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resDetil->assertStatus(200);
        $this->assertSame(
            [$f['pdErna']->peserta_didik_id],
            collect($resDetil->json('data_siswa'))->pluck('peserta_didik_id')->all()
        );

        // 4. Fallback: jika judul_akt_pd sama sekali berbeda (mis. "PKL AK_KK"),
        // get-dudi & get-akt-pd tetap fallback ke bimbing_pd agar guru tidak terkunci.
        AktPd::where('akt_pd_id', $aktKik->akt_pd_id)->update(['judul_akt_pd' => 'PKL AK_KK']);
        AktPd::where('akt_pd_id', $f['pklIda']->akt_pd_id)->update(['judul_akt_pd' => 'PKL AK_UMUM']);
        $resFallbackDudi = $this->actingAs($userIda)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'dudi',
            'guru_id' => $f['guruIda']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $resFallbackDudi->assertStatus(200);
        $this->assertNotEmpty($resFallbackDudi->json());

        $fallbackDudiId = $resFallbackDudi->json()[0]['dudi_id'];
        $resFallbackAkt = $this->actingAs($userIda)->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'akt-pd',
            'guru_id' => $f['guruIda']->guru_id,
            'semester_id' => $f['semesterId'],
            'sekolah_id' => $f['sekolahId'],
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'dudi_id' => $fallbackDudiId,
        ]);
        $resFallbackAkt->assertStatus(200);
        $this->assertNotEmpty($resFallbackAkt->json());
    }

    public function test_walas_dashboard_hides_pkl_with_zero_students(): void
    {
        $f = $this->createPklFixture();
        $semester = Semester::find($f['semesterId']);

        // Tambah mapel PKL tanpa siswa bimbingan (seperti PKL_Aswaja)
        $pbKosong = $f['pbMatematika']->replicate();
        $pbKosong->pembelajaran_id = (string) Str::uuid();
        $pbKosong->guru_id = $f['guruIda']->guru_id;
        $pbKosong->guru_pengajar_id = null;
        $pbKosong->nama_mata_pelajaran = 'PKL_Aswaja';
        $pbKosong->no_urut = 93;
        $pbKosong->save();

        // Tambah 1 mapel reguler (bukan 800001000) agar memastikan mapel reguler tetap tampil
        $pbReguler = $f['pbMatematika']->replicate();
        $pbReguler->pembelajaran_id = (string) Str::uuid();
        $pbReguler->mata_pelajaran_id = 300110000;
        $pbReguler->guru_id = $f['guruIda']->guru_id;
        $pbReguler->guru_pengajar_id = null;
        $pbReguler->nama_mata_pelajaran = 'Bahasa Indonesia';
        $pbReguler->no_urut = 1;
        $pbReguler->save();

        $userWalas = User::create([
            'name' => 'Walas Test',
            'email' => 'walas.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['rombel']->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $res = $this->actingAs($userWalas)->postJson('/api/dashboard/wali', [
            'periode_aktif' => $semester->nama,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'guru_id' => $f['rombel']->guru_id,
        ]);
        $res->assertStatus(200);

        $names = collect($res->json('pembelajaran'))->pluck('nama_mata_pelajaran')->all();
        $this->assertContains('Bahasa Indonesia', $names);
        $this->assertContains('Matematika', $names);
        $this->assertContains('PKL_Mapil', $names);
        $this->assertNotContains('PKL_Aswaja', $names);
    }

    public function test_walas_bulk_generate_nilai_pkl_generates_all_and_skips_missing_nilai_pkl(): void
    {
        $f = $this->createPklFixture();

        // Hapus NilaiPkl default fixture untuk Zaki (48) agar rata-rata 86 & 90 = 88, dan tambah NilaiPkl untuk Erna (pklIda)
        \App\Models\NilaiPkl::where('pkl_id', $f['pklWisnu']->pkl_id)->delete();
        $tp = \App\Models\TujuanPembelajaran::first() ?? \App\Models\TujuanPembelajaran::create([
            'tp_id' => (string) Str::uuid(),
            'cp_id' => 1,
            'kd_id' => null,
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
            'deskripsi' => 'TP PKL Test',
        ]);
        \App\Models\NilaiPkl::create([
            'nilai_pkl_id' => (string) Str::uuid(),
            'peserta_didik_id' => $f['pdZaki']->peserta_didik_id,
            'pkl_id' => $f['pklWisnu']->pkl_id,
            'tp_id' => $tp->tp_id,
            'nilai' => 86,
            'deskripsi' => 'Kompeten Mapil',
        ]);
        \App\Models\NilaiPkl::create([
            'nilai_pkl_id' => (string) Str::uuid(),
            'peserta_didik_id' => $f['pdZaki']->peserta_didik_id,
            'pkl_id' => $f['pklWisnu']->pkl_id,
            'tp_id' => $tp->tp_id,
            'nilai' => 90,
            'deskripsi' => 'Disiplin',
        ]);
        \App\Models\NilaiPkl::create([
            'nilai_pkl_id' => (string) Str::uuid(),
            'peserta_didik_id' => $f['pdErna']->peserta_didik_id,
            'pkl_id' => $f['pklIda']->pkl_id,
            'tp_id' => $tp->tp_id,
            'nilai' => 84,
            'deskripsi' => 'Kompeten Matematika',
        ]);

        // Tambah 1 mapel PKL lagi yang sudah punya rencana (pd_pkl) tetapi belum punya nilai_pkl
        $pbBelumDinilai = $f['pbMatematika']->replicate();
        $pbBelumDinilai->pembelajaran_id = (string) Str::uuid();
        $pbBelumDinilai->guru_id = $f['guruIda']->guru_id;
        $pbBelumDinilai->guru_pengajar_id = null;
        $pbBelumDinilai->nama_mata_pelajaran = 'PKL_Agama';
        $pbBelumDinilai->no_urut = 94;
        $pbBelumDinilai->save();

        $aktAgama = $f['akt1']->replicate();
        $aktAgama->akt_pd_id = (string) Str::uuid();
        $aktAgama->judul_akt_pd = 'PKL_Agama';
        $aktAgama->sk_tugas = 'SK-AGAMA-01';
        $aktAgama->save();

        $pklAgama = PraktikKerjaLapangan::create([
            'pkl_id' => (string) Str::uuid(),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['guruIda']->guru_id,
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
            'akt_pd_id' => $aktAgama->akt_pd_id,
            'tanggal_mulai' => '2026-07-15',
            'tanggal_selesai' => '2026-12-31',
            'semester_id' => $f['semesterId'],
            'instruktur' => 'Instruktur Agama',
        ]);
        PdPkl::create([
            'peserta_didik_id' => $f['pdErna']->peserta_didik_id,
            'pkl_id' => $pklAgama->pkl_id,
        ]);

        $userWalas = User::create([
            'name' => 'Walas Bulk Test',
            'email' => 'walas.bulk.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['rombel']->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $res = $this->actingAs($userWalas)->postJson('/api/dashboard/generate-nilai-pkl-bulk', [
            'rombongan_belajar_id' => $f['rombel']->rombongan_belajar_id,
        ]);
        $res->assertStatus(200);
        $this->assertSame('warning', $res->json('color'));
        $this->assertSame(2, $res->json('generated_count'));
        $this->assertSame(1, $res->json('skipped_count'));
        $this->assertContains('PKL_Agama', $res->json('skipped_mapel'));

        // Pastikan NilaiAkhir PKL_Mapil (rata-rata 86 dan 90 = 88) tersimpan untuk Zaki
        $anggotaZaki = \App\Models\AnggotaRombel::where('rombongan_belajar_id', $f['rombel']->rombongan_belajar_id)
            ->where('peserta_didik_id', $f['pdZaki']->peserta_didik_id)
            ->first();
        $nilaiZaki = \App\Models\NilaiAkhir::where('pembelajaran_id', $f['pbMapil']->pembelajaran_id)
            ->where('anggota_rombel_id', $anggotaZaki->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $this->assertNotNull($nilaiZaki);
        $this->assertSame(88, (int) $nilaiZaki->nilai);

        // Pastikan NilaiAkhir Matematika untuk Erna juga ikut ter-generate
        $anggotaErna = \App\Models\AnggotaRombel::where('rombongan_belajar_id', $f['rombel']->rombongan_belajar_id)
            ->where('peserta_didik_id', $f['pdErna']->peserta_didik_id)
            ->first();
        $nilaiErna = \App\Models\NilaiAkhir::where('pembelajaran_id', $f['pbMatematika']->pembelajaran_id)
            ->where('anggota_rombel_id', $anggotaErna->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $this->assertNotNull($nilaiErna);
    }

    public function test_generate_nilai_pkl_turunan_rolls_up_to_induk_pembelajaran(): void
    {
        $f = $this->createPklFixture();

        // Jadikan pbMatematika sebagai induk, dan pbMapil sebagai turunan (induk_pembelajaran_id = pbMatematika)
        $f['pbMapil']->induk_pembelajaran_id = $f['pbMatematika']->pembelajaran_id;
        $f['pbMapil']->save();

        $userWalas = User::create([
            'name' => 'Walas Rollup Test',
            'email' => 'walas.rollup.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $f['sekolahId'],
            'guru_id' => $f['rombel']->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $res = $this->actingAs($userWalas)->postJson('/api/dashboard/generate-nilai', [
            'pembelajaran_id' => $f['pbMapil']->pembelajaran_id,
        ]);
        $res->assertStatus(200);
        $this->assertSame('success', $res->json('color'));

        $anggotaZaki = \App\Models\AnggotaRombel::where('rombongan_belajar_id', $f['rombel']->rombongan_belajar_id)
            ->where('peserta_didik_id', $f['pdZaki']->peserta_didik_id)
            ->first();

        // Nilai & deskripsi harus tersimpan di turunan (pbMapil) sekaligus di induk (pbMatematika)
        $nilaiTurunan = \App\Models\NilaiAkhir::where('pembelajaran_id', $f['pbMapil']->pembelajaran_id)
            ->where('anggota_rombel_id', $anggotaZaki->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $nilaiInduk = \App\Models\NilaiAkhir::where('pembelajaran_id', $f['pbMatematika']->pembelajaran_id)
            ->where('anggota_rombel_id', $anggotaZaki->anggota_rombel_id)
            ->where('kompetensi_id', 4)
            ->first();
        $descInduk = \App\Models\DeskripsiMataPelajaran::where('pembelajaran_id', $f['pbMatematika']->pembelajaran_id)
            ->where('anggota_rombel_id', $anggotaZaki->anggota_rombel_id)
            ->first();

        $this->assertNotNull($nilaiTurunan);
        $this->assertNotNull($nilaiInduk);
        $this->assertSame((int) $nilaiTurunan->nilai, (int) $nilaiInduk->nilai);
        $this->assertNotNull($descInduk);
        $this->assertSame('Deskripsi Zaki', $descInduk->deskripsi_pengetahuan);
    }
}
