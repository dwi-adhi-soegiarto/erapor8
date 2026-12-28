<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
use App\Models\CatatanWali;
use App\Models\PesertaDidik;
use App\Models\Ptk;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class WalasKokurikulerTest extends TestCase
{
    use DatabaseTransactions;

    private function createFixture(bool $withRombel = true): array
    {
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $existingRombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan belajar aktif untuk fixture test');

        $sekolahId = $existingRombel->sekolah_id;
        $semesterId = $existingRombel->semester_id;

        $guruWalas = Ptk::create([
            'guru_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolahId,
            'nama' => 'Walas Kokurikuler Test',
            'nuptk' => '5555555555555555',
            'nip' => '198501012010011005',
            'jenis_kelamin' => 'L',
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
            'email' => 'walas_kokurikuler_' . Str::random(6) . '@example.com',
            'is_dapodik' => 1,
            'last_sync' => now(),
        ]);

        $userWalas = User::create([
            'name' => 'Walas Kokurikuler User',
            'email' => 'walas.kokurikuler.' . Str::random(6) . '@test.local',
            'password' => bcrypt('password'),
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruWalas->guru_id,
            'active' => 1,
            'last_sync' => now(),
        ]);

        $rombel = null;
        $anggota = null;

        if ($withRombel) {
            $rombel = RombonganBelajar::create([
                'rombongan_belajar_id' => (string) Str::uuid(),
                'rombel_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolahId,
                'semester_id' => $semesterId,
                'jurusan_id' => $existingRombel->jurusan_id,
                'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
                'kurikulum_id' => $existingRombel->kurikulum_id,
                'nama' => 'XII KOKURIKULER TEST',
                'guru_id' => $guruWalas->guru_id,
                'tingkat' => 12,
                'jenis_rombel' => 1,
                'last_sync' => now(),
            ]);

            $pd = PesertaDidik::create([
                'peserta_didik_id' => (string) Str::uuid(),
                'peserta_didik_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolahId,
                'no_induk' => '654321',
                'nama' => 'Siswa Kokurikuler Test',
                'nisn' => '0011223344',
                'jenis_kelamin' => 'P',
                'tempat_lahir' => 'Pemalang',
                'tanggal_lahir' => '2008-06-06',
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
        }

        $semesterModel = \App\Models\Semester::find($semesterId);
        if ($semesterModel) {
            $waliRole = \App\Models\Role::firstOrCreate(['name' => 'wali'], ['display_name' => 'Wali Kelas']);
            $team = \App\Models\Team::firstOrCreate(['name' => $semesterModel->nama], ['display_name' => $semesterModel->nama]);
            if (!$userWalas->hasRole('wali', $team)) {
                $userWalas->addRole($waliRole, $team);
            }
        }

        return compact('sekolahId', 'semesterId', 'guruWalas', 'userWalas', 'rombel', 'anggota');
    }

    public function test_kokurikuler_dan_catatan_walas_tidak_error_saat_rombel_null(): void
    {
        $f = $this->createFixture(false);

        foreach (['kokurikuler', 'catatan_walas'] as $aksi) {
            $res = $this->actingAs($f['userWalas'])->getJson('/api/walas?' . http_build_query([
                'aksi' => $aksi,
                'guru_id' => $f['guruWalas']->guru_id,
                'sekolah_id' => $f['sekolahId'],
                'semester_id' => $f['semesterId'],
            ]));

            $res->assertStatus(200)
                ->assertJson([
                    'rombel' => null,
                    'merdeka' => false,
                    'data_siswa' => null,
                    'is_new_ppa' => is_new_ppa($f['semesterId']),
                ]);
        }

        // Semester lama (sebelum PPA Revisi) tetap mengembalikan is_new_ppa = false
        // Uji semester lama (20242): wali kelas juga memiliki role wali di semester tersebut
        $semLama = \App\Models\Semester::find('20242');
        if ($semLama) {
            $waliRole = \App\Models\Role::firstOrCreate(['name' => 'wali'], ['display_name' => 'Wali Kelas']);
            $teamLama = \App\Models\Team::firstOrCreate(['name' => $semLama->nama], ['display_name' => $semLama->nama]);
            if (!$f['userWalas']->hasRole('wali', $teamLama)) {
                $f['userWalas']->addRole($waliRole, $teamLama);
            }
        }
        $resLama = $this->actingAs($f['userWalas'])->getJson('/api/walas?' . http_build_query([
            'aksi' => 'kokurikuler',
            'guru_id' => $f['guruWalas']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => '20242',
        ]));

        $resLama->assertStatus(200)
            ->assertJson([
                'rombel' => null,
                'is_new_ppa' => false,
            ]);
    }

    public function test_simpan_kokurikuler_memakai_sekolah_id_rombel_dan_hapus_saat_kosong(): void
    {
        $f = $this->createFixture(true);
        $anggotaId = $f['anggota']->anggota_rombel_id;

        // Simpan catatan kokurikuler
        $resSave = $this->actingAs($f['userWalas'])->postJson('/api/walas/save', [
            'aksi' => 'kokurikuler',
            'guru_id' => $f['guruWalas']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'uraian_deskripsi' => [
                $anggotaId => 'Aktif dalam kegiatan kokurikuler.',
            ],
        ]);

        $resSave->assertStatus(200)->assertJson(['color' => 'success']);

        $catatan = CatatanWali::where('anggota_rombel_id', $anggotaId)
            ->where('type', 'kokurikuler')
            ->first();
        $this->assertNotNull($catatan);
        $this->assertSame($f['rombel']->sekolah_id, $catatan->sekolah_id);
        $this->assertSame('Aktif dalam kegiatan kokurikuler.', $catatan->uraian_deskripsi);

        // Kosongkan catatan -> terhapus
        $resDelete = $this->actingAs($f['userWalas'])->postJson('/api/walas/save', [
            'aksi' => 'kokurikuler',
            'guru_id' => $f['guruWalas']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'uraian_deskripsi' => [
                $anggotaId => '   ',
            ],
        ]);

        $resDelete->assertStatus(200)->assertJson(['color' => 'success']);
        $this->assertNull(
            CatatanWali::where('anggota_rombel_id', $anggotaId)->where('type', 'kokurikuler')->first()
        );
    }

    public function test_simpan_kokurikuler_aman_terhadap_payload_non_array(): void
    {
        $f = $this->createFixture(true);

        $res = $this->actingAs($f['userWalas'])->postJson('/api/walas/save', [
            'aksi' => 'kokurikuler',
            'guru_id' => $f['guruWalas']->guru_id,
            'sekolah_id' => $f['sekolahId'],
            'semester_id' => $f['semesterId'],
            'uraian_deskripsi' => 'bukan-array',
        ]);

        $res->assertStatus(200)->assertJson(['color' => 'warning']);
    }
}
