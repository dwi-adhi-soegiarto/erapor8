<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\Ptk;
use App\Models\PtkKeluar;
use App\Models\Role;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\TahunAjaran;
use App\Models\Team;
use App\Models\User;
use App\Services\StructuralRoleCarryOverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class StructuralRoleCarryOverTest extends TestCase
{
    use DatabaseTransactions;

    public function test_structural_roles_carry_over_once_skip_ptk_keluar_and_respect_revoke(): void
    {
        $sekolahId = (string) Str::uuid();
        Sekolah::create([
            'sekolah_id' => $sekolahId,
            'npsn' => '99999998',
            'nama' => 'SMK Uji Coba Carry Over',
            'status_sekolah' => 1,
            'last_sync' => now(),
        ]);

        TahunAjaran::firstOrCreate(
            ['tahun_ajaran_id' => '2098'],
            ['nama' => '2098/2099', 'periode_aktif' => 0, 'tanggal_mulai' => '2098-07-01', 'tanggal_selesai' => '2099-06-30', 'last_sync' => now()]
        );
        TahunAjaran::firstOrCreate(
            ['tahun_ajaran_id' => '2099'],
            ['nama' => '2099/2100', 'periode_aktif' => 1, 'tanggal_mulai' => '2099-07-01', 'tanggal_selesai' => '2100-06-30', 'last_sync' => now()]
        );

        $semPrev = Semester::firstOrCreate(
            ['semester_id' => '20982'],
            [
                'tahun_ajaran_id' => '2098',
                'nama' => '2098/2099 Genap',
                'semester' => 2,
                'periode_aktif' => 0,
                'tanggal_mulai' => '2099-01-01',
                'tanggal_selesai' => '2099-06-30',
                'last_sync' => now(),
            ]
        );
        $semNew = Semester::firstOrCreate(
            ['semester_id' => '20991'],
            [
                'tahun_ajaran_id' => '2099',
                'nama' => '2099/2100 Ganjil',
                'semester' => 1,
                'periode_aktif' => 0,
                'tanggal_mulai' => '2099-07-01',
                'tanggal_selesai' => '2099-12-31',
                'last_sync' => now(),
            ]
        );

        Semester::where('periode_aktif', 1)->update(['periode_aktif' => 0]);
        $semNew->periode_aktif = 1;
        $semNew->save();

        foreach (['waka', 'kaprog', 'internal', 'guru', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName], ['display_name' => ucfirst($roleName)]);
        }

        $prevTeam = Team::firstOrCreate(
            ['name' => $semPrev->nama],
            ['display_name' => $semPrev->nama, 'description' => $semPrev->nama]
        );
        Team::where('name', $semNew->nama)->delete();

        $guruWakaId = (string) Str::uuid();
        Ptk::create([
            'guru_id' => $guruWakaId,
            'sekolah_id' => $sekolahId,
            'nama' => 'Waka Aktif',
            'jenis_ptk_id' => 4,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '1988-01-01',
            'agama_id' => 1,
            'status_kepegawaian_id' => 1,
            'kode_wilayah' => '000000',
            'last_sync' => now(),
            'email' => 'waka.aktif.' . Str::random(6) . '@example.test',
        ]);

        $guruKeluarId = (string) Str::uuid();
        Ptk::create([
            'guru_id' => $guruKeluarId,
            'sekolah_id' => $sekolahId,
            'nama' => 'Internal Keluar',
            'jenis_ptk_id' => 4,
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Bandung',
            'tanggal_lahir' => '1989-02-02',
            'agama_id' => 1,
            'status_kepegawaian_id' => 1,
            'kode_wilayah' => '000000',
            'last_sync' => now(),
            'email' => 'internal.keluar.' . Str::random(6) . '@example.test',
        ]);

        PtkKeluar::create([
            'guru_id' => $guruKeluarId,
            'sekolah_id' => $sekolahId,
            'semester_id' => $semNew->semester_id,
            'last_sync' => now(),
        ]);

        $userWaka = User::create([
            'name' => 'Waka Aktif',
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruWakaId,
            'email' => 'waka.user.' . Str::random(6) . '@example.test',
            'password' => bcrypt('password'),
            'last_sync' => now(),
        ]);
        $userKeluar = User::create([
            'name' => 'Internal Keluar',
            'sekolah_id' => $sekolahId,
            'guru_id' => $guruKeluarId,
            'email' => 'keluar.user.' . Str::random(6) . '@example.test',
            'password' => bcrypt('password'),
            'last_sync' => now(),
        ]);
        $admin = User::create([
            'name' => 'Admin Carry Over',
            'sekolah_id' => $sekolahId,
            'email' => 'admin.carry.' . Str::random(6) . '@example.test',
            'password' => bcrypt('password'),
            'last_sync' => now(),
        ]);

        $userWaka->addRole('waka', $prevTeam);
        $userWaka->addRole('kaprog', $prevTeam);
        $userKeluar->addRole('internal', $prevTeam);
        $newTeam = Team::firstOrCreate(
            ['name' => $semNew->nama],
            ['display_name' => $semNew->nama, 'description' => $semNew->nama]
        );
        $admin->addRole('admin', $newTeam);

        request()->merge(['semester_id' => $semNew->semester_id]);

        // First login in the new semester triggers one-time carry-over
        $logged = app(AuthController::class)->loggedUser($userWaka);

        $this->assertTrue($userWaka->fresh()->hasRole('waka', $semNew->nama));
        $this->assertTrue($userWaka->fresh()->hasRole('kaprog', $semNew->nama));
        $this->assertFalse($userKeluar->fresh()->hasRole('internal', $semNew->nama));
        $this->assertTrue(
            collect($logged['userAbility'])->contains(fn ($a) => ($a['subject'] ?? null) === 'Waka')
        );

        // Admin revokes waka in the new semester
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/setting/update-user', [
                'aksi' => 'hapus-akses',
                'user_id' => $userWaka->user_id,
                'role' => 'waka',
                'periode_aktif' => $semNew->nama,
            ])
            ->assertOk();

        $this->assertFalse($userWaka->fresh()->hasRole('waka', $semNew->nama));

        // Subsequent carry-over / login must NOT re-grant revoked waka
        $reassigned = app(StructuralRoleCarryOverService::class)->carryOverIfNeeded($semNew, $sekolahId);
        $this->assertSame(0, $reassigned);

        request()->merge(['semester_id' => $semNew->semester_id]);
        $loggedAfterRevoke = app(AuthController::class)->loggedUser($userWaka->fresh());
        $this->assertFalse($userWaka->fresh()->hasRole('waka', $semNew->nama));
        $this->assertFalse(
            collect($loggedAfterRevoke['userAbility'])->contains(fn ($a) => ($a['subject'] ?? null) === 'Waka')
        );

        // generate_ptk ("Atur Ulang") must preserve carried-over kaprog role
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/setting/generate-pengguna', [
                'aksi' => 'ptk',
                'sekolah_id' => $sekolahId,
                'semester_id' => $semNew->semester_id,
                'periode_aktif' => $semNew->nama,
            ])
            ->assertOk();

        $this->assertTrue($userWaka->fresh()->hasRole('kaprog', $semNew->nama));
    }
}
