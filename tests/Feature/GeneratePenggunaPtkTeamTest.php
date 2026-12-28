<?php

namespace Tests\Feature;

use App\Models\Ptk;
use App\Models\Role;
use App\Models\Sekolah;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class GeneratePenggunaPtkTeamTest extends TestCase
{
    use DatabaseTransactions;

    public function test_generate_ptk_creates_missing_team_so_users_list_is_not_empty(): void
    {
        $sekolahId = (string) Str::uuid();
        Sekolah::create([
            'sekolah_id' => $sekolahId,
            'npsn' => '99999999',
            'nama' => 'SMK Uji Coba Team',
            'status_sekolah' => 1,
            'last_sync' => now(),
        ]);

        $guruId = (string) Str::uuid();
        Ptk::create([
            'guru_id' => $guruId,
            'sekolah_id' => $sekolahId,
            'nama' => 'Guru Uji Team',
            'jenis_ptk_id' => 4,
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '1990-01-01',
            'agama_id' => 1,
            'status_kepegawaian_id' => 1,
            'kode_wilayah' => '000000',
            'last_sync' => now(),
            'email' => 'guru.uji.' . Str::random(6) . '@example.test',
        ]);

        Role::firstOrCreate(['name' => 'guru'], ['display_name' => 'Guru']);
        Role::firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin']);

        $periode = '2099/2100 Genap';
        Team::where('name', $periode)->delete();

        $admin = User::create([
            'name' => 'Admin Uji Team',
            'sekolah_id' => $sekolahId,
            'email' => 'admin.uji.' . Str::random(6) . '@example.test',
            'password' => bcrypt('password'),
            'last_sync' => now(),
        ]);
        $activeSemester = \App\Models\Semester::where('periode_aktif', 1)->first();
        $activeTeam = Team::firstOrCreate(['name' => $activeSemester->nama], ['display_name' => $activeSemester->nama]);
        $admin->addRole('admin', $activeTeam);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/setting/generate-pengguna', [
                'aksi' => 'ptk',
                'sekolah_id' => $sekolahId,
                'semester_id' => '20992',
                'periode_aktif' => $periode,
            ])
            ->assertOk();

        $this->assertDatabaseHas('teams', ['name' => $periode]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/setting/users?' . http_build_query([
                'jenis' => 'ptk',
                'sekolah_id' => $sekolahId,
                'semester_id' => '20992',
                'periode_aktif' => $periode,
                'per_page' => 25,
            ]))
            ->assertOk();

        $this->assertGreaterThan(0, $response->json('data.total'));
    }
}
