<?php

namespace Tests\Feature;

use App\Models\AbsensiPkl;
use App\Models\AktPd;
use App\Models\AnggotaAktPd;
use App\Models\AnggotaRombel;
use App\Models\Dudi;
use App\Models\Mou;
use App\Models\NilaiPkl;
use App\Models\PdPkl;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\PraktikKerjaLapangan;
use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\TujuanPembelajaran;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class PklPerencanaanPdManagementTest extends TestCase
{
    use DatabaseTransactions;

    private function createPklDetilFixture(): array
    {
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $existingRombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($existingRombel);

        $sekolahId = $existingRombel->sekolah_id;
        $semesterId = $existingRombel->semester_id;

        $guru = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Guru PKL Mgmt Test',
            'nuptk' => '8888888888888801',
            'nip' => '198501012010011005',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '1985-01-01',
            'agama_id' => 1,
            'kode_wilayah' => '030000',
            'email' => 'pklmgmt@example.test',
            'jenis_ptk_id' => 4,
            'status_kepegawaian_id' => 1,
            'last_sync' => now(),
        ]);

        $user = User::create([
            'user_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guru->guru_id,
            'name' => $guru->nama,
            'email' => 'pklmgmt-user@example.test',
            'password' => bcrypt('password'),
            'active' => 1,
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
            'nama' => '12 PKL MGMT',
            'guru_id' => $guru->guru_id,
            'tingkat' => 12,
            'jenis_rombel' => 1,
            'last_sync' => now(),
        ]);

        $pembelajaran = Pembelajaran::create([
            'pembelajaran_id' => (string) Str::uuid(),
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'semester_id' => $semesterId,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'guru_id' => $guru->guru_id,
            'mata_pelajaran_id' => '800001000',
            'nama_mata_pelajaran' => 'PKL_MGMT',
            'last_sync' => now(),
        ]);

        $dudi = Dudi::create([
            'dudi_id' => (string) Str::uuid(),
            'dudi_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Bengkel Mgmt',
            'bidang_usaha_id' => '1',
            'nama_bidang_usaha' => 'Otomotif',
            'alamat_jalan' => 'Jl. Test',
            'desa_kelurahan' => 'Desa',
            'kode_wilayah' => '030000',
            'last_sync' => now(),
        ]);

        $mou = Mou::create([
            'mou_id' => (string) Str::uuid(),
            'mou_id_dapodik' => (string) Str::uuid(),
            'id_jns_ks' => '1',
            'dudi_id' => $dudi->dudi_id,
            'dudi_id_dapodik' => $dudi->dudi_id,
            'sekolah_id' => $sekolahId,
            'nomor_mou' => 'MOU-MGMT',
            'judul_mou' => 'MOU Mgmt',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2027-06-30',
            'nama_dudi' => 'Bengkel Mgmt',
            'nama_bidang_usaha' => 'Otomotif',
            'last_sync' => now(),
        ]);

        $aktPd = AktPd::create([
            'akt_pd_id' => (string) Str::uuid(),
            'akt_pd_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'mou_id' => $mou->mou_id,
            'id_jns_akt_pd' => '7',
            'judul_akt_pd' => 'PKL_MGMT',
            'sk_tugas' => 'SK-MGMT',
            'a_komunal' => '0',
            'last_sync' => now(),
        ]);

        $makeStudent = function (string $nama, string $nisn) use ($sekolahId, $semesterId, $rombel) {
            $pd = PesertaDidik::create([
                'peserta_didik_id' => (string) Str::uuid(),
                'peserta_didik_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolahId,
                'nama' => $nama,
                'no_induk' => substr($nisn, -4),
                'nisn' => $nisn,
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Pemalang',
                'tanggal_lahir' => '2009-01-01',
                'agama_id' => 1,
                'status' => 'Anak Kandung',
                'anak_ke' => 1,
                'kode_wilayah' => '030000',
                'email' => $nisn . '@example.test',
                'nama_ibu' => 'Ibu',
                'nama_ayah' => 'Ayah',
                'kerja_ibu' => 1,
                'kerja_ayah' => 1,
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

            return $pd;
        };

        $pdActive = $makeStudent('Siswa Aktif', '0099110001');
        $pdRemovedInDapodik = $makeStudent('Siswa Pindah', '0099110002');
        $pdNewInDapodik = $makeStudent('Siswa Baru', '0099110003');

        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'peserta_didik_id' => $pdActive->peserta_didik_id,
            'nm_pd' => $pdActive->nama,
            'nipd' => $pdActive->no_induk,
            'jns_peran_pd' => '3',
            'last_sync' => now(),
        ]);

        // Soft-deleted anggota_akt_pd (already pruned from Dapodik)
        $angRemoved = AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'peserta_didik_id' => $pdRemovedInDapodik->peserta_didik_id,
            'nm_pd' => $pdRemovedInDapodik->nama,
            'nipd' => $pdRemovedInDapodik->no_induk,
            'jns_peran_pd' => '3',
            'last_sync' => now(),
        ]);
        $angRemoved->delete();

        // New student in Dapodik not yet added to pd_pkl
        AnggotaAktPd::create([
            'anggota_akt_pd_id' => (string) Str::uuid(),
            'id_ang_akt_pd' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'peserta_didik_id' => $pdNewInDapodik->peserta_didik_id,
            'nm_pd' => $pdNewInDapodik->nama,
            'nipd' => $pdNewInDapodik->no_induk,
            'jns_peran_pd' => '3',
            'last_sync' => now(),
        ]);

        $pkl = PraktikKerjaLapangan::create([
            'sekolah_id' => $sekolahId,
            'guru_id' => $guru->guru_id,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'akt_pd_id' => $aktPd->akt_pd_id,
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-20',
            'semester_id' => $semesterId,
            'instruktur' => 'Pak Instruktur',
        ]);

        PdPkl::create([
            'peserta_didik_id' => $pdActive->peserta_didik_id,
            'pkl_id' => $pkl->pkl_id,
        ]);
        PdPkl::create([
            'peserta_didik_id' => $pdRemovedInDapodik->peserta_didik_id,
            'pkl_id' => $pkl->pkl_id,
        ]);

        $tp = TujuanPembelajaran::first();
        $this->assertNotNull($tp, 'Harus ada tujuan pembelajaran di database untuk fixture test');

        NilaiPkl::create([
            'peserta_didik_id' => $pdRemovedInDapodik->peserta_didik_id,
            'pkl_id' => $pkl->pkl_id,
            'tp_id' => $tp->tp_id,
            'nilai' => 85,
        ]);
        AbsensiPkl::create([
            'peserta_didik_id' => $pdRemovedInDapodik->peserta_didik_id,
            'pkl_id' => $pkl->pkl_id,
            'sakit' => 1,
            'izin' => 0,
            'alpa' => 0,
        ]);

        return compact('user', 'pkl', 'pdActive', 'pdRemovedInDapodik', 'pdNewInDapodik');
    }

    public function test_get_detil_includes_pd_pkl_dapodik_status_and_new_dapodik_students(): void
    {
        $f = $this->createPklDetilFixture();

        $res = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/get-data', [
            'data' => 'detil',
            'pkl_id' => $f['pkl']->pkl_id,
        ]);

        $res->assertOk();
        $json = $res->json();

        $this->assertArrayHasKey('pd_pkl', $json);
        $this->assertArrayHasKey('siswa_baru_dapodik', $json);

        $pdMap = collect($json['pd_pkl'])->keyBy('peserta_didik_id');
        $this->assertTrue($pdMap[$f['pdActive']->peserta_didik_id]['ada_di_dapodik']);
        $this->assertFalse($pdMap[$f['pdRemovedInDapodik']->peserta_didik_id]['ada_di_dapodik']);
        $this->assertEquals(1, $pdMap[$f['pdRemovedInDapodik']->peserta_didik_id]['nilai_pkl_count']);

        $newIds = collect($json['siswa_baru_dapodik'])->pluck('peserta_didik_id')->all();
        $this->assertSame([$f['pdNewInDapodik']->peserta_didik_id], $newIds);
    }

    public function test_hapus_pd_removes_only_target_student_and_sync_pd_adds_new_dapodik_students(): void
    {
        $f = $this->createPklDetilFixture();

        $hapusRes = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/save', [
            'aksi' => 'hapus-pd',
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdRemovedInDapodik']->peserta_didik_id,
        ]);

        $hapusRes->assertOk()->assertJson(['color' => 'success']);

        $this->assertDatabaseMissing('pd_pkl', [
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdRemovedInDapodik']->peserta_didik_id,
        ]);
        $this->assertDatabaseMissing('nilai_pkl', [
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdRemovedInDapodik']->peserta_didik_id,
        ]);
        $this->assertDatabaseMissing('absensi_pkl', [
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdRemovedInDapodik']->peserta_didik_id,
        ]);
        $this->assertDatabaseHas('pd_pkl', [
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdActive']->peserta_didik_id,
        ]);

        $syncRes = $this->actingAs($f['user'])->postJson('/api/praktik-kerja-lapangan/save', [
            'aksi' => 'sync-pd',
            'pkl_id' => $f['pkl']->pkl_id,
        ]);

        $syncRes->assertOk()->assertJson(['color' => 'success', 'added_count' => 1]);

        $this->assertDatabaseHas('pd_pkl', [
            'pkl_id' => $f['pkl']->pkl_id,
            'peserta_didik_id' => $f['pdNewInDapodik']->peserta_didik_id,
        ]);
    }
}
