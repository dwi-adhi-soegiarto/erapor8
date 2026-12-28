<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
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

class NilaiAkhirClearTest extends TestCase
{
    use DatabaseTransactions;

    private function createNilaiAkhirFixture(int $initialNilai = 83): array
    {
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $rombel = RombonganBelajar::where('semester_id', $semester->semester_id)
            ->where('jenis_rombel', 1)
            ->first();
        $this->assertNotNull($rombel, 'Harus ada rombongan belajar aktif untuk fixture test');

        $pembelajaran = Pembelajaran::where('rombongan_belajar_id', $rombel->rombongan_belajar_id)
            ->where('semester_id', $semester->semester_id)
            ->where('mata_pelajaran_id', '!=', '800001000')
            ->first();
        $this->assertNotNull($pembelajaran, 'Harus ada pembelajaran non-PKL untuk fixture test');

        $user = User::first();
        $this->assertNotNull($user, 'Harus ada user untuk fixture test');
        $guruRole = \App\Models\Role::firstOrCreate(['name' => 'guru'], ['display_name' => 'Guru']);
        $team = \App\Models\Team::firstOrCreate(['name' => $semester->nama], ['display_name' => $semester->nama]);
        if (!$user->hasRole('guru', $team)) {
            $user->addRole($guruRole, $team);
        }

        $pd = PesertaDidik::create([
            'peserta_didik_id' => (string) Str::uuid(),
            'sekolah_id' => $rombel->sekolah_id,
            'nama' => 'Siswa Test Nilai Akhir',
            'no_induk' => '99990001',
            'nisn' => '0099990001',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Pemalang',
            'tanggal_lahir' => '2009-01-01',
            'agama_id' => 1,
            'status' => 'Anak Kandung',
            'anak_ke' => 1,
            'alamat' => 'Pemalang',
            'rt' => '01',
            'rw' => '01',
            'desa_kelurahan' => 'Test',
            'kecamatan' => 'Test',
            'kode_pos' => '52300',
            'kode_wilayah' => '032700',
            'email' => 'siswa_na_' . Str::random(6) . '@example.com',
            'active' => 1,
            'last_sync' => now(),
        ]);

        $anggotaRombel = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'sekolah_id' => $rombel->sekolah_id,
            'semester_id' => $semester->semester_id,
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'peserta_didik_id' => $pd->peserta_didik_id,
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'last_sync' => now(),
        ]);

        NilaiAkhir::create([
            'sekolah_id' => $rombel->sekolah_id,
            'anggota_rombel_id' => $anggotaRombel->anggota_rombel_id,
            'pembelajaran_id' => $pembelajaran->pembelajaran_id,
            'kompetensi_id' => 4,
            'nilai' => $initialNilai,
            'last_sync' => now(),
        ]);

        return [
            'user' => $user,
            'rombel' => $rombel,
            'pembelajaran' => $pembelajaran,
            'anggotaRombel' => $anggotaRombel,
        ];
    }

    public function test_clearing_nilai_akhir_deletes_existing_record_instead_of_saving_zero(): void
    {
        $f = $this->createNilaiAkhirFixture(83);

        $res = $this->actingAs($f['user'])->postJson('/api/penilaian/simpan', [
            'opsi' => 'nilai-akhir',
            'merdeka' => true,
            'sekolah_id' => $f['rombel']->sekolah_id,
            'pembelajaran_id' => $f['pembelajaran']->pembelajaran_id,
            'mata_pelajaran_id' => $f['pembelajaran']->mata_pelajaran_id,
            'akhir' => [
                $f['anggotaRombel']->anggota_rombel_id => null,
            ],
            'kompeten' => [],
        ]);

        $res->assertStatus(200);

        $this->assertSoftDeleted('nilai_akhir', [
            'anggota_rombel_id' => $f['anggotaRombel']->anggota_rombel_id,
            'pembelajaran_id' => $f['pembelajaran']->pembelajaran_id,
            'kompetensi_id' => 4,
        ]);
    }

    public function test_saving_explicit_zero_nilai_akhir_persists_zero(): void
    {
        $f = $this->createNilaiAkhirFixture(83);

        $res = $this->actingAs($f['user'])->postJson('/api/penilaian/simpan', [
            'opsi' => 'nilai-akhir',
            'merdeka' => true,
            'sekolah_id' => $f['rombel']->sekolah_id,
            'pembelajaran_id' => $f['pembelajaran']->pembelajaran_id,
            'mata_pelajaran_id' => $f['pembelajaran']->mata_pelajaran_id,
            'akhir' => [
                $f['anggotaRombel']->anggota_rombel_id => 0,
            ],
            'kompeten' => [],
        ]);

        $res->assertStatus(200);

        $this->assertDatabaseHas('nilai_akhir', [
            'anggota_rombel_id' => $f['anggotaRombel']->anggota_rombel_id,
            'pembelajaran_id' => $f['pembelajaran']->pembelajaran_id,
            'kompetensi_id' => 4,
            'nilai' => 0,
        ]);
    }
}
