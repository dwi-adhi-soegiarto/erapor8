<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\RombonganBelajar;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\User;
use App\Services\LegerAkhirService;
use App\Services\LegerService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminLihatLegerTest extends TestCase
{
    use DatabaseTransactions;

    private function createUserWithRole(string $roleName, Sekolah $sekolah, Semester $semester): User
    {
        $suffix = Str::lower(Str::random(8));
        $user = User::create([
            'name' => ucfirst($roleName) . ' Test ' . $suffix,
            'email' => $roleName . '_' . $suffix . '@example.test',
            'password' => Hash::make('secret123'),
            'default_password' => 'secret123',
            'sekolah_id' => $sekolah->sekolah_id,
            'last_sync' => now(),
        ]);

        $role = Role::where('name', $roleName)->firstOrFail();
        $user->addRole($role, $semester->nama);

        return $user;
    }

    private function createRombel(Sekolah $sekolah, Semester $semester, int $tingkat = 10, string $nama = 'X TKJ 1'): RombonganBelajar
    {
        $kurikulumId = \Illuminate\Support\Facades\DB::table('ref.kurikulum')->value('kurikulum_id') ?? 1;
        $guruId = \Illuminate\Support\Facades\DB::table('guru')->value('guru_id') ?? (string) Str::uuid();

        return RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'kurikulum_id' => $kurikulumId,
            'guru_id' => $guruId,
            'tingkat' => $tingkat,
            'jenis_rombel' => 1,
            'nama' => $nama,
            'last_sync' => now(),
        ]);
    }

    public function test_non_admin_cannot_access_lihat_leger_endpoints(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $guru = $this->createUserWithRole('guru', $sekolah, $semester);

        Sanctum::actingAs($guru);

        $this->postJson('/api/admin/lihat-leger/rombel', [
            'tingkat' => 10,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
        ])->assertStatus(403)
            ->assertJsonPath('status', 'error');

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(403)
            ->assertJsonPath('status', 'error');
    }

    public function test_validation_returns_422_with_clear_message(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/rombel', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);

        $this->postJson('/api/admin/lihat-leger/data', [])
            ->assertStatus(422)
            ->assertJsonStructure(['message', 'errors']);
    }

    public function test_non_existent_rombel_returns_404_with_clear_message(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(404)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message']);
    }

    public function test_admin_can_fetch_semester_leger_in_fork_and_breakdown_modes(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);
        $rombel = $this->createRombel($sekolah, $semester, 10, 'X PPLG Test');

        $mockPayload = [
            'data_siswa' => [
                [
                    'peserta_didik_id' => 'pd-1',
                    'nama' => 'Budi Santoso',
                    'nisn' => '0012345678',
                    'anggota_rombel' => [
                        'anggota_rombel_id' => 'ar-1',
                        'absensi' => ['sakit' => 1, 'izin' => 0, 'alpa' => 0],
                    ],
                    'anggota_pilihan' => null,
                    'all_anggota_pilihan' => [
                        [
                            'anggota_rombel_id' => 'ar-pil-1',
                            'rombongan_belajar_id' => 'rb-pil-1',
                        ],
                    ],
                ],
            ],
            'pembelajaran' => [
                [
                    'pembelajaran_id' => 'pb-1',
                    'mata_pelajaran_id' => 'mp-1',
                    'nama_mata_pelajaran' => 'Matematika',
                    'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [
                        ['anggota_rombel_id' => 'ar-1', 'nilai' => 85],
                    ],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-2',
                    'mata_pelajaran_id' => 'mp-2',
                    'nama_mata_pelajaran' => 'Mapel Pilihan',
                    'rombongan_belajar_id' => 'rb-pil-1',
                    'rombongan_belajar' => ['jenis_rombel' => 16],
                    'all_nilai_akhir_kurmer' => [
                        ['anggota_rombel_id' => 'ar-pil-1', 'nilai' => 91],
                    ],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
            ],
            'mapel_terlewati' => [],
            'merdeka' => true,
            'rapor_pts' => false,
            'is_ppa' => true,
            'is_new_ppa' => true,
        ];

        $this->mock(LegerService::class, function ($mock) use ($mockPayload) {
            $mock->shouldReceive('getLeggerSemester')
                ->twice()
                ->andReturn($mockPayload);
        });

        Sanctum::actingAs($admin);

        // Mode 1: Format Fork
        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'fork')
            ->assertJsonPath('jenis', 'semester')
            ->assertJsonPath('data.data_siswa.0.nama', 'Budi Santoso');

        // Mode 2: Breakdown per Mapel
        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'semester',
            'mode' => 'breakdown',
        ])->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('mode', 'breakdown')
            ->assertJsonPath('jenis', 'semester')
            ->assertJsonPath('data.mapel_breakdown.0.nama_mata_pelajaran', 'Matematika')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.nama', 'Budi Santoso')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.nilai', 85)
            ->assertJsonPath('data.mapel_breakdown.1.nama_mata_pelajaran', 'Mapel Pilihan')
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.nilai', 91);
    }

    public function test_admin_can_fetch_akhir_leger_in_fork_and_breakdown_modes(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);
        $rombel = $this->createRombel($sekolah, $semester, 12, 'XII PPLG Test');

        $mockAkhir = [
            'mapel_list' => [
                ['mata_pelajaran_id' => 'mp-1', 'nama_mata_pelajaran' => 'Bahasa Indonesia'],
            ],
            'max_semester_count' => 6,
            'siswa_list' => [
                [
                    'peserta_didik_id' => 'pd-2',
                    'nama' => 'Siti Aminah',
                    'nisn' => '0098765432',
                    'semester_count' => 6,
                    'is_incomplete' => false,
                    'nilai_pkl' => 88.5,
                    'nilai_ukk' => 90.0,
                    'rata_rata_total' => 87.25,
                    'nilai_per_mapel' => [
                        'mp-1' => ['rata_rata' => 86.0],
                    ],
                ],
            ],
        ];

        $this->mock(LegerAkhirService::class, function ($mock) use ($mockAkhir) {
            $mock->shouldReceive('getLeggerAkhir')
                ->twice()
                ->andReturn($mockAkhir);
        });

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'akhir',
            'mode' => 'fork',
        ])->assertStatus(200)
            ->assertJsonPath('data.siswa_list.0.nama', 'Siti Aminah');

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'akhir',
            'mode' => 'breakdown',
        ])->assertStatus(200)
            ->assertJsonPath('data.mapel_breakdown.0.nama_mata_pelajaran', 'Bahasa Indonesia')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.nama', 'Siti Aminah')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.nilai', 86);
    }

    public function test_service_exception_returns_structured_500_json_error(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);
        $rombel = $this->createRombel($sekolah, $semester, 11, 'XI TKJ Test');

        $this->mock(LegerService::class, function ($mock) {
            $mock->shouldReceive('getLeggerSemester')
                ->once()
                ->andThrow(new \RuntimeException('Koneksi terputus'));
        });

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(500)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['status', 'message']);
    }

    public function test_semester_leger_detects_previous_semester_trends_and_separates_mapel_pilihan(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semesters = Semester::orderBy('semester_id')->get();
        if ($semesters->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 semester di database.');
        }

        $prevSem = $semesters[$semesters->count() - 2];
        $currSem = $semesters[$semesters->count() - 1];
        $activeSem = Semester::where('periode_aktif', 1)->first() ?? $currSem;
        $admin = $this->createUserWithRole('admin', $sekolah, $activeSem);

        $kurikulumId = \Illuminate\Support\Facades\DB::table('ref.kurikulum')->value('kurikulum_id') ?? 1;
        $guruId = \Illuminate\Support\Facades\DB::table('guru')->value('guru_id');
        $mapelIds = \Illuminate\Support\Facades\DB::table('ref.mata_pelajaran')->limit(4)->pluck('mata_pelajaran_id')->values();
        $this->assertGreaterThanOrEqual(4, $mapelIds->count());

        $pdId = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdId,
            'sekolah_id' => $sekolah->sekolah_id,
            'nama' => 'Siswa Tren Test',
            'no_induk' => '999901',
            'nisn' => '0099990001',
            'nik' => '1234567890123456',
            'jenis_kelamin' => 'L',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '2008-01-01',
            'agama_id' => 1,
            'anak_ke' => 1,
            'status' => '1',
            'alamat' => 'Jl. Test',
            'desa_kelurahan' => 'Test',
            'kecamatan' => 'Test',
            'kode_wilayah' => '000000',
            'nama_ayah' => 'Ayah',
            'nama_ibu' => 'Ibu',
            'kerja_ayah' => 1,
            'kerja_ibu' => 1,
            'active' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $prevRegRombel = $this->createRombel($sekolah, $prevSem, 10, 'X Prev');
        $currRegRombel = $this->createRombel($sekolah, $currSem, 10, 'X Curr');

        $prevPilRombel = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $prevSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'guru_id' => $guruId,
            'tingkat' => 10,
            'jenis_rombel' => 16,
            'nama' => 'Pilihan Prev',
            'last_sync' => now(),
        ]);

        $currPilRombel = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'guru_id' => $guruId,
            'tingkat' => 10,
            'jenis_rombel' => 16,
            'nama' => 'Pilihan Curr',
            'last_sync' => now(),
        ]);

        $prevArReg = (string) Str::uuid();
        $prevArPil = (string) Str::uuid();
        $currArReg = (string) Str::uuid();
        $currArPil = (string) Str::uuid();

        foreach ([
            [$prevArReg, $prevSem->semester_id, $prevRegRombel->rombongan_belajar_id],
            [$prevArPil, $prevSem->semester_id, $prevPilRombel->rombongan_belajar_id],
            [$currArReg, $currSem->semester_id, $currRegRombel->rombongan_belajar_id],
            [$currArPil, $currSem->semester_id, $currPilRombel->rombongan_belajar_id],
        ] as [$arId, $semId, $rbId]) {
            \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
                'anggota_rombel_id' => $arId,
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semId,
                'rombongan_belajar_id' => $rbId,
                'peserta_didik_id' => $pdId,
                'anggota_rombel_id_dapodik' => (string) Str::uuid(),
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $insertPbAndNilai = function (string $semId, string $rbId, string $arId, $mapelId, string $namaMapel, int $noUrut, ?int $nilai) use ($sekolah, $guruId) {
            $pbId = (string) Str::uuid();
            \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
                'pembelajaran_id' => $pbId,
                'pembelajaran_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semId,
                'rombongan_belajar_id' => $rbId,
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $mapelId,
                'nama_mata_pelajaran' => $namaMapel,
                'kelompok_id' => 1,
                'no_urut' => $noUrut,
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($nilai !== null) {
                \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
                    'nilai_akhir_id' => (string) Str::uuid(),
                    'sekolah_id' => $sekolah->sekolah_id,
                    'anggota_rombel_id' => $arId,
                    'pembelajaran_id' => $pbId,
                    'kompetensi_id' => 4,
                    'nilai' => $nilai,
                    'last_sync' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $pbId;
        };

        // Previous semester scores
        $insertPbAndNilai($prevSem->semester_id, $prevRegRombel->rombongan_belajar_id, $prevArReg, $mapelIds[0], 'Agama', 1, 70);
        $insertPbAndNilai($prevSem->semester_id, $prevRegRombel->rombongan_belajar_id, $prevArReg, $mapelIds[1], 'Pancasila', 2, 75);
        $insertPbAndNilai($prevSem->semester_id, $prevRegRombel->rombongan_belajar_id, $prevArReg, $mapelIds[2], 'Matematika', 3, 80);
        $insertPbAndNilai($prevSem->semester_id, $prevRegRombel->rombongan_belajar_id, $prevArReg, $mapelIds[3], 'Informatika', 4, 85);
        // Pilihan sharing same mata_pelajaran_id as Informatika!
        $insertPbAndNilai($prevSem->semester_id, $prevPilRombel->rombongan_belajar_id, $prevArPil, $mapelIds[3], 'Aplikasi Pengolah Angka', 5, 78);

        // Current semester payload mocked from LegerService (so we isolate LegerViewController trend logic cleanly)
        $mockPayload = [
            'data_siswa' => [
                [
                    'peserta_didik_id' => $pdId,
                    'nama' => 'Siswa Tren Test',
                    'nisn' => '0099990001',
                    'anggota_rombel' => ['anggota_rombel_id' => $currArReg],
                    'anggota_pilihan' => null,
                    'all_anggota_pilihan' => [
                        ['anggota_rombel_id' => $currArPil, 'rombongan_belajar_id' => $currPilRombel->rombongan_belajar_id],
                    ],
                ],
            ],
            'pembelajaran' => [
                [
                    'pembelajaran_id' => 'pb-c-1',
                    'mata_pelajaran_id' => $mapelIds[0],
                    'nama_mata_pelajaran' => 'Agama',
                    'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $currArReg, 'nilai' => 60]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-c-2',
                    'mata_pelajaran_id' => $mapelIds[1],
                    'nama_mata_pelajaran' => 'Pancasila',
                    'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $currArReg, 'nilai' => 82]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-c-3',
                    'mata_pelajaran_id' => $mapelIds[2],
                    'nama_mata_pelajaran' => 'Matematika',
                    'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $currArReg, 'nilai' => 80]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-c-4',
                    'mata_pelajaran_id' => $mapelIds[3],
                    'nama_mata_pelajaran' => 'Informatika',
                    'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [], // Nilai kosong
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-c-5',
                    'mata_pelajaran_id' => $mapelIds[3],
                    'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka',
                    'rombongan_belajar_id' => $currPilRombel->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 16],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $currArPil, 'nilai' => 72]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
            ],
            'merdeka' => true,
            'is_ppa' => true,
        ];

        $this->mock(LegerService::class, function ($mock) use ($mockPayload) {
            $mock->shouldReceive('getLeggerSemester')->twice()->andReturn($mockPayload);
        });

        Sanctum::actingAs($admin);

        // Breakdown mode assertions
        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'jenis' => 'semester',
            'mode' => 'breakdown',
        ])->assertStatus(200)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.trend', 'down')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.prev_nilai', 70)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.delta', -10)
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.trend', 'up')
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.delta', 7)
            ->assertJsonPath('data.mapel_breakdown.2.siswa.0.trend', 'same')
            ->assertJsonPath('data.mapel_breakdown.3.siswa.0.nilai', null)
            ->assertJsonPath('data.mapel_breakdown.3.siswa.0.trend', 'none')
            // Mapel Pilihan must compare against 78 (Aplikasi Pengolah Angka), NOT 85 (Informatika)
            ->assertJsonPath('data.mapel_breakdown.4.siswa.0.prev_nilai', 78)
            ->assertJsonPath('data.mapel_breakdown.4.siswa.0.trend', 'down')
            ->assertJsonPath('data.mapel_breakdown.4.siswa.0.delta', -6);

        // Fork mode must include quality_meta.prev_scores_by_pd
        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $currRegRombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(200)
            ->assertJsonPath("data.quality_meta.prev_scores_by_pd.{$pdId}.pb-c-1", 70)
            ->assertJsonPath("data.quality_meta.prev_scores_by_pd.{$pdId}.pb-c-5", 78);
    }

    public function test_akhir_leger_breakdown_detects_sequential_drops(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $admin = $this->createUserWithRole('admin', $sekolah, $semester);
        $rombel = $this->createRombel($sekolah, $semester, 12, 'XII Akhir Tren');

        $mockAkhir = [
            'semesters' => [
                ['semester_id' => '20231', 'label' => 'Sem 1', 'nama' => '2023/2024 Ganjil'],
                ['semester_id' => '20232', 'label' => 'Sem 2', 'nama' => '2023/2024 Genap'],
                ['semester_id' => '20241', 'label' => 'Sem 3', 'nama' => '2024/2025 Ganjil'],
            ],
            'mapel_list' => [
                ['mata_pelajaran_id' => 'mp-agama', 'nama_mata_pelajaran' => 'Agama'],
                ['mata_pelajaran_id' => 'mp-pkn', 'nama_mata_pelajaran' => 'Pancasila'],
            ],
            'max_semester_count' => 3,
            'siswa_list' => [
                [
                    'peserta_didik_id' => 'pd-akhir-1',
                    'nama' => 'Dewi Lestari',
                    'nisn' => '0011223344',
                    'semester_count' => 3,
                    'is_incomplete' => false,
                    'nilai_per_mapel' => [
                        'mp-agama' => [
                            'rata_rata' => 79.0,
                            'per_semester' => ['20231' => 80, '20232' => 75, '20241' => 82],
                        ],
                        'mp-pkn' => [
                            'rata_rata' => 75.0,
                            'per_semester' => ['20231' => 70, '20232' => 75, '20241' => 80],
                        ],
                    ],
                ],
            ],
        ];

        $this->mock(LegerAkhirService::class, function ($mock) use ($mockAkhir) {
            $mock->shouldReceive('getLeggerAkhir')->once()->andReturn($mockAkhir);
        });

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jenis' => 'akhir',
            'mode' => 'breakdown',
        ])->assertStatus(200)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.has_drop', true)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.down_transitions.0.from_nilai', 80)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.down_transitions.0.to_nilai', 75)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.down_transitions.0.delta', -5)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.latest_trend', 'up')
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.has_drop', false)
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.latest_trend', 'up');
    }

    public function test_semester_leger_falls_back_to_earlier_semester_when_immediate_previous_semester_is_pkl(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semesters = Semester::orderBy('semester_id')->get();
        if ($semesters->count() < 3) {
            $this->markTestSkipped('Butuh minimal 3 semester di database.');
        }

        $sem4 = $semesters[$semesters->count() - 3];
        $sem5Pkl = $semesters[$semesters->count() - 2];
        $sem6Curr = $semesters[$semesters->count() - 1];
        $activeSem = Semester::where('periode_aktif', 1)->first() ?? $sem6Curr;
        $admin = $this->createUserWithRole('admin', $sekolah, $activeSem);

        $guruId = \Illuminate\Support\Facades\DB::table('guru')->value('guru_id');
        $mapelIds = \Illuminate\Support\Facades\DB::table('ref.mata_pelajaran')->limit(2)->pluck('mata_pelajaran_id')->values();
        $this->assertGreaterThanOrEqual(2, $mapelIds->count());

        $pdId = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('peserta_didik')->insert([
            'peserta_didik_id' => $pdId,
            'sekolah_id' => $sekolah->sekolah_id,
            'nama' => 'Siswa PKL Sem 5',
            'no_induk' => '999902',
            'nisn' => '0099990002',
            'nik' => '1234567890123457',
            'jenis_kelamin' => 'P',
            'tempat_lahir' => 'Jakarta',
            'tanggal_lahir' => '2007-05-01',
            'agama_id' => 1,
            'anak_ke' => 1,
            'status' => '1',
            'alamat' => 'Jl. PKL',
            'desa_kelurahan' => 'Test',
            'kecamatan' => 'Test',
            'kode_wilayah' => '000000',
            'nama_ayah' => 'Ayah',
            'nama_ibu' => 'Ibu',
            'kerja_ayah' => 1,
            'kerja_ibu' => 1,
            'active' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rb4 = $this->createRombel($sekolah, $sem4, 11, 'XI Sem 4');
        $rb5 = $this->createRombel($sekolah, $sem5Pkl, 12, 'XII Sem 5 PKL');
        $rb6 = $this->createRombel($sekolah, $sem6Curr, 12, 'XII Sem 6');

        $ar4 = (string) Str::uuid();
        $ar5 = (string) Str::uuid();
        $ar6 = (string) Str::uuid();

        foreach ([
            [$ar4, $sem4->semester_id, $rb4->rombongan_belajar_id],
            [$ar5, $sem5Pkl->semester_id, $rb5->rombongan_belajar_id],
            [$ar6, $sem6Curr->semester_id, $rb6->rombongan_belajar_id],
        ] as [$arId, $semId, $rbId]) {
            \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
                'anggota_rombel_id' => $arId,
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semId,
                'rombongan_belajar_id' => $rbId,
                'peserta_didik_id' => $pdId,
                'anggota_rombel_id_dapodik' => (string) Str::uuid(),
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Sem 4 scores (Sem 5 has NO regular scores because it is PKL semester)
        foreach ([
            [$mapelIds[0], 'Agama', 1, 82],
            [$mapelIds[1], 'Pancasila', 2, 75],
        ] as [$mId, $mNama, $noUrut, $nilai]) {
            $pbId = (string) Str::uuid();
            \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
                'pembelajaran_id' => $pbId,
                'pembelajaran_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $sem4->semester_id,
                'rombongan_belajar_id' => $rb4->rombongan_belajar_id,
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $mId,
                'nama_mata_pelajaran' => $mNama,
                'kelompok_id' => 1,
                'no_urut' => $noUrut,
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
                'nilai_akhir_id' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'anggota_rombel_id' => $ar4,
                'pembelajaran_id' => $pbId,
                'kompetensi_id' => 4,
                'nilai' => $nilai,
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $mockPayload = [
            'data_siswa' => [
                [
                    'peserta_didik_id' => $pdId,
                    'nama' => 'Siswa PKL Sem 5',
                    'nisn' => '0099990002',
                    'anggota_rombel' => ['anggota_rombel_id' => $ar6],
                    'anggota_pilihan' => null,
                    'all_anggota_pilihan' => [],
                ],
            ],
            'pembelajaran' => [
                [
                    'pembelajaran_id' => 'pb-s6-1',
                    'mata_pelajaran_id' => $mapelIds[0],
                    'nama_mata_pelajaran' => 'Agama',
                    'rombongan_belajar_id' => $rb6->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $ar6, 'nilai' => 76]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
                [
                    'pembelajaran_id' => 'pb-s6-2',
                    'mata_pelajaran_id' => $mapelIds[1],
                    'nama_mata_pelajaran' => 'Pancasila',
                    'rombongan_belajar_id' => $rb6->rombongan_belajar_id,
                    'rombongan_belajar' => ['jenis_rombel' => 1],
                    'all_nilai_akhir_kurmer' => [['anggota_rombel_id' => $ar6, 'nilai' => 80]],
                    'all_nilai_akhir_pengetahuan' => [],
                    'all_nilai_akhir_keterampilan' => [],
                ],
            ],
            'merdeka' => true,
            'is_ppa' => true,
        ];

        $this->mock(LegerService::class, function ($mock) use ($mockPayload) {
            $mock->shouldReceive('getLeggerSemester')->twice()->andReturn($mockPayload);
        });

        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rb6->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $sem6Curr->semester_id,
            'jenis' => 'semester',
            'mode' => 'breakdown',
        ])->assertStatus(200)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.trend', 'down')
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.prev_nilai', 82)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.delta', -6)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.prev_semester_id', (string) $sem4->semester_id)
            ->assertJsonPath('data.mapel_breakdown.0.siswa.0.skipped_semesters', true)
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.trend', 'up')
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.prev_nilai', 75)
            ->assertJsonPath('data.mapel_breakdown.1.siswa.0.delta', 5);

        $this->postJson('/api/admin/lihat-leger/data', [
            'rombongan_belajar_id' => $rb6->rombongan_belajar_id,
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $sem6Curr->semester_id,
            'jenis' => 'semester',
            'mode' => 'fork',
        ])->assertStatus(200)
            ->assertJsonPath("data.quality_meta.prev_scores_by_pd.{$pdId}.pb-s6-1", 82)
            ->assertJsonPath("data.quality_meta.prev_meta_by_pd.{$pdId}.pb-s6-1.skipped_semesters", true);
    }

    public function test_non_admin_cannot_access_lihat_leger_summary(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $guru = $this->createUserWithRole('guru', $sekolah, $semester);

        Sanctum::actingAs($guru);

        $this->postJson('/api/admin/lihat-leger/summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
        ])->assertStatus(403);
    }

    public function test_summary_aggregates_missing_drop_and_below_kkm_across_rombels_and_filters_by_tingkat(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semesters = Semester::orderBy('semester_id')->get();
        if ($semesters->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 semester di database.');
        }

        $prevSem = $semesters[$semesters->count() - 2];
        $currSem = $semesters[$semesters->count() - 1];
        $activeSem = Semester::where('periode_aktif', 1)->first() ?? $currSem;
        $admin = $this->createUserWithRole('admin', $sekolah, $activeSem);

        $guruId = \Illuminate\Support\Facades\DB::table('guru')->value('guru_id');
        $mapelIds = \Illuminate\Support\Facades\DB::table('ref.mata_pelajaran')->limit(2)->pluck('mata_pelajaran_id')->values();
        $this->assertGreaterThanOrEqual(2, $mapelIds->count());

        $pd1 = (string) Str::uuid();
        $pd2 = (string) Str::uuid();
        foreach ([['id' => $pd1, 'nama' => 'Siswa Summary 1', 'induk' => '888801', 'nisn' => '0088880001'], ['id' => $pd2, 'nama' => 'Siswa Summary 2', 'induk' => '888802', 'nisn' => '0088880002']] as $s) {
            \Illuminate\Support\Facades\DB::table('peserta_didik')->insert([
                'peserta_didik_id' => $s['id'],
                'sekolah_id' => $sekolah->sekolah_id,
                'nama' => $s['nama'],
                'no_induk' => $s['induk'],
                'nisn' => $s['nisn'],
                'nik' => '1234567890123499',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Jakarta',
                'tanggal_lahir' => '2008-01-01',
                'agama_id' => 1,
                'anak_ke' => 1,
                'status' => '1',
                'alamat' => 'Jl. Summary',
                'desa_kelurahan' => 'Test',
                'kecamatan' => 'Test',
                'kode_wilayah' => '000000',
                'nama_ayah' => 'Ayah',
                'nama_ibu' => 'Ibu',
                'kerja_ayah' => 1,
                'kerja_ibu' => 1,
                'active' => 1,
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Previous semester for pd1 (mapel 0 = 85, mapel 1 = 70)
        $rbPrev = $this->createRombel($sekolah, $prevSem, 10, 'X Prev Summary');
        $arPrev = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $arPrev,
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $prevSem->semester_id,
            'rombongan_belajar_id' => $rbPrev->rombongan_belajar_id,
            'peserta_didik_id' => $pd1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pbPrev0 = (string) Str::uuid();
        $pbPrev1 = (string) Str::uuid();
        foreach ([['id' => $pbPrev0, 'mp' => $mapelIds[0], 'nama' => 'Mapel A', 'urut' => 1, 'nilai' => 85], ['id' => $pbPrev1, 'mp' => $mapelIds[1], 'nama' => 'Mapel B', 'urut' => 2, 'nilai' => 70]] as $p) {
            \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
                'pembelajaran_id' => $p['id'],
                'pembelajaran_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $prevSem->semester_id,
                'rombongan_belajar_id' => $rbPrev->rombongan_belajar_id,
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $p['mp'],
                'nama_mata_pelajaran' => $p['nama'],
                'kelompok_id' => 1,
                'no_urut' => $p['urut'],
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
                'nilai_akhir_id' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'pembelajaran_id' => $p['id'],
                'anggota_rombel_id' => $arPrev,
                'kompetensi_id' => 4,
                'nilai' => $p['nilai'],
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $merdekaKurikulumId = \Illuminate\Support\Facades\DB::table('ref.kurikulum')
            ->where('nama_kurikulum', 'ILIKE', '%Merdeka%')
            ->value('kurikulum_id');

        // Current semester: rb10 (pd1: Mapel A = 72 [drop from 85, < KKM 75], Mapel B = null [missing])
        $rb10 = $this->createRombel($sekolah, $currSem, 10, 'X Curr Summary');
        if ($merdekaKurikulumId) {
            $rb10->update(['kurikulum_id' => $merdekaKurikulumId]);
        }
        $ar10 = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $ar10,
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rb10->rombongan_belajar_id,
            'peserta_didik_id' => $pd1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pb10_0 = (string) Str::uuid();
        $pb10_1 = (string) Str::uuid();
        foreach ([['id' => $pb10_0, 'mp' => $mapelIds[0], 'nama' => 'Mapel A', 'urut' => 1], ['id' => $pb10_1, 'mp' => $mapelIds[1], 'nama' => 'Mapel B', 'urut' => 2]] as $p) {
            \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
                'pembelajaran_id' => $p['id'],
                'pembelajaran_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $currSem->semester_id,
                'rombongan_belajar_id' => $rb10->rombongan_belajar_id,
                'guru_id' => $guruId,
                'mata_pelajaran_id' => $p['mp'],
                'nama_mata_pelajaran' => $p['nama'],
                'kelompok_id' => 1,
                'no_urut' => $p['urut'],
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'pembelajaran_id' => $pb10_0,
            'anggota_rombel_id' => $ar10,
            'kompetensi_id' => 4,
            'nilai' => 72,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Current semester: rb11 (pd2: Mapel A = 78 [>= KKM 75, < per-mapel KKM 80])
        $rb11 = $this->createRombel($sekolah, $currSem, 11, 'XI Curr Summary');
        if ($merdekaKurikulumId) {
            $rb11->update(['kurikulum_id' => $merdekaKurikulumId]);
        }
        $ar11 = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
            'anggota_rombel_id' => $ar11,
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rb11->rombongan_belajar_id,
            'peserta_didik_id' => $pd2,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $pb11_0 = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pb11_0,
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rb11->rombongan_belajar_id,
            'guru_id' => $guruId,
            'mata_pelajaran_id' => $mapelIds[0],
            'nama_mata_pelajaran' => 'Mapel A',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'pembelajaran_id' => $pb11_0,
            'anggota_rombel_id' => $ar11,
            'kompetensi_id' => 4,
            'nilai' => 78,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        // 1. All tingkat with KKM global 75 and per-mapel override for Mapel A = 80
        $resAll = $this->postJson('/api/admin/lihat-leger/summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kkm_global' => 75,
            'kkm_per_mapel' => [
                (string) $mapelIds[0] => 80,
            ],
        ])->assertStatus(200);

        $items = collect($resAll->json('data.items'))->keyBy('rombongan_belajar_id');
        $this->assertTrue($items->has($rb10->rombongan_belajar_id));
        $this->assertTrue($items->has($rb11->rombongan_belajar_id));

        $item10 = $items->get($rb10->rombongan_belajar_id);
        $this->assertSame(1, $item10['total_siswa']);
        $this->assertSame(2, $item10['total_mapel']);
        $this->assertSame(1, $item10['missing_count']);
        $this->assertSame(1, $item10['drop_count']);
        $this->assertSame(1, $item10['below_kkm_count']);

        $item11 = $items->get($rb11->rombongan_belajar_id);
        $this->assertSame(1, $item11['total_siswa']);
        $this->assertSame(1, $item11['total_mapel']);
        $this->assertSame(0, $item11['missing_count']);
        $this->assertSame(0, $item11['drop_count']);
        $this->assertSame(1, $item11['below_kkm_count']); // 78 < 80 (per-mapel KKM)

        // 2. Filter by tingkat = 10 excludes rb11
        $res10 = $this->postJson('/api/admin/lihat-leger/summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'tingkat' => 10,
            'kkm_global' => 75,
        ])->assertStatus(200);

        $items10 = collect($res10->json('data.items'))->keyBy('rombongan_belajar_id');
        $this->assertTrue($items10->has($rb10->rombongan_belajar_id));
        $this->assertFalse($items10->has($rb11->rombongan_belajar_id));
    }

    public function test_non_admin_cannot_access_lihat_leger_mapel_summary(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::firstOrFail();
        $guru = $this->createUserWithRole('guru', $sekolah, $semester);

        Sanctum::actingAs($guru);

        $this->postJson('/api/admin/lihat-leger/mapel-summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
        ])->assertStatus(403);
    }

    public function test_mapel_summary_aggregates_across_rombels_separates_pilihan_and_includes_teacher_breakdown(): void
    {
        $sekolah = Sekolah::firstOrFail();
        $semesters = Semester::orderBy('semester_id')->get();
        if ($semesters->count() < 2) {
            $this->markTestSkipped('Butuh minimal 2 semester di database.');
        }

        $prevSem = $semesters[$semesters->count() - 2];
        $currSem = $semesters[$semesters->count() - 1];
        $activeSem = Semester::where('periode_aktif', 1)->first() ?? $currSem;
        $admin = $this->createUserWithRole('admin', $sekolah, $activeSem);

        $guruRows = \Illuminate\Support\Facades\DB::table('guru')->whereNull('deleted_at')->limit(2)->get(['guru_id', 'nama']);
        $this->assertGreaterThanOrEqual(1, $guruRows->count());
        $guru1 = $guruRows[0];
        $guru2 = $guruRows->count() > 1 ? $guruRows[1] : $guruRows[0];

        $mapelId = \Illuminate\Support\Facades\DB::table('ref.mata_pelajaran')->value('mata_pelajaran_id');
        $this->assertNotNull($mapelId);

        $kurikulumId = \Illuminate\Support\Facades\DB::table('ref.kurikulum')
            ->where('nama_kurikulum', 'ilike', '%Merdeka%')
            ->value('kurikulum_id')
            ?? \Illuminate\Support\Facades\DB::table('ref.kurikulum')->value('kurikulum_id');

        $pd1 = (string) Str::uuid();
        $pd2 = (string) Str::uuid();
        foreach ([['id' => $pd1, 'nama' => 'Siswa Mapel 1', 'induk' => '999901', 'nisn' => '0099990001'], ['id' => $pd2, 'nama' => 'Siswa Mapel 2', 'induk' => '999902', 'nisn' => '0099990002']] as $s) {
            \Illuminate\Support\Facades\DB::table('peserta_didik')->insert([
                'peserta_didik_id' => $s['id'],
                'sekolah_id' => $sekolah->sekolah_id,
                'nama' => $s['nama'],
                'no_induk' => $s['induk'],
                'nisn' => $s['nisn'],
                'nik' => '1234567890123488',
                'jenis_kelamin' => 'L',
                'tempat_lahir' => 'Jakarta',
                'tanggal_lahir' => '2008-01-01',
                'agama_id' => 1,
                'anak_ke' => 1,
                'status' => '1',
                'alamat' => 'Jl. Mapel',
                'desa_kelurahan' => 'Test',
                'kecamatan' => 'Test',
                'kode_wilayah' => '000000',
                'nama_ayah' => 'Ayah',
                'nama_ibu' => 'Ibu',
                'kerja_ayah' => 1,
                'kerja_ibu' => 1,
                'active' => 1,
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $rbPrev = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $prevSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'nama' => 'X Mapel Prev',
            'tingkat' => 10,
            'guru_id' => $guru1->guru_id,
            'jenis_rombel' => 1,
            'rombel_id_dapodik' => (string) Str::uuid(),
            'last_sync' => now(),
        ]);
        $rb10 = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'nama' => 'X Mapel Test',
            'tingkat' => 10,
            'guru_id' => $guru1->guru_id,
            'jenis_rombel' => 1,
            'rombel_id_dapodik' => (string) Str::uuid(),
            'last_sync' => now(),
        ]);
        $rb11 = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'nama' => 'XI Mapel Test',
            'tingkat' => 11,
            'guru_id' => $guru2->guru_id,
            'jenis_rombel' => 1,
            'rombel_id_dapodik' => (string) Str::uuid(),
            'last_sync' => now(),
        ]);
        $rbPilihan = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kurikulum_id' => $kurikulumId,
            'nama' => 'Mapil Pengolah Angka',
            'tingkat' => 11,
            'guru_id' => $guru2->guru_id,
            'jenis_rombel' => 16,
            'rombel_id_dapodik' => (string) Str::uuid(),
            'last_sync' => now(),
        ]);

        $arPrev = (string) Str::uuid();
        $ar10 = (string) Str::uuid();
        $ar11 = (string) Str::uuid();
        $arPil = (string) Str::uuid();
        foreach ([
            [$arPrev, $rbPrev->rombongan_belajar_id, $pd1, $prevSem->semester_id],
            [$ar10, $rb10->rombongan_belajar_id, $pd1, $currSem->semester_id],
            [$ar11, $rb11->rombongan_belajar_id, $pd2, $currSem->semester_id],
            [$arPil, $rbPilihan->rombongan_belajar_id, $pd2, $currSem->semester_id],
        ] as [$arId, $rbId, $pdId, $semId]) {
            \Illuminate\Support\Facades\DB::table('anggota_rombel')->insert([
                'anggota_rombel_id' => $arId,
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semId,
                'rombongan_belajar_id' => $rbId,
                'peserta_didik_id' => $pdId,
                'anggota_rombel_id_dapodik' => (string) Str::uuid(),
                'last_sync' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Prev sem: pd1 got 85 on regular mapel
        $pbPrev = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbPrev,
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $prevSem->semester_id,
            'rombongan_belajar_id' => $rbPrev->rombongan_belajar_id,
            'guru_id' => $guru1->guru_id,
            'mata_pelajaran_id' => $mapelId,
            'nama_mata_pelajaran' => 'Mapel Uji Reguler',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'pembelajaran_id' => $pbPrev,
            'anggota_rombel_id' => $arPrev,
            'kompetensi_id' => 4,
            'nilai' => 85,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Curr sem rb10: pd1 got 70 (drop from 85, below KKM 75)
        $pb10 = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pb10,
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rb10->rombongan_belajar_id,
            'guru_id' => $guru1->guru_id,
            'mata_pelajaran_id' => $mapelId,
            'nama_mata_pelajaran' => 'Mapel Uji Reguler',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'pembelajaran_id' => $pb10,
            'anggota_rombel_id' => $ar10,
            'kompetensi_id' => 4,
            'nilai' => 70,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Curr sem rb11: pd2 has missing score on same regular mapel (using guru_pengajar_id)
        $pb11 = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pb11,
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rb11->rombongan_belajar_id,
            'guru_id' => $guru1->guru_id,
            'guru_pengajar_id' => $guru2->guru_id,
            'mata_pelajaran_id' => $mapelId,
            'nama_mata_pelajaran' => 'Mapel Uji Reguler',
            'kelompok_id' => 1,
            'no_urut' => 1,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Curr sem rbPilihan: same mata_pelajaran_id as regular, but jenis_rombel = 16 -> separated
        $pbPil = (string) Str::uuid();
        \Illuminate\Support\Facades\DB::table('pembelajaran')->insert([
            'pembelajaran_id' => $pbPil,
            'pembelajaran_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'rombongan_belajar_id' => $rbPilihan->rombongan_belajar_id,
            'guru_id' => $guru2->guru_id,
            'mata_pelajaran_id' => $mapelId,
            'nama_mata_pelajaran' => 'Aplikasi Pengolah Angka Test',
            'kelompok_id' => 1,
            'no_urut' => 2,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('nilai_akhir')->insert([
            'nilai_akhir_id' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'pembelajaran_id' => $pbPil,
            'anggota_rombel_id' => $arPil,
            'kompetensi_id' => 4,
            'nilai' => 88,
            'last_sync' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/admin/lihat-leger/mapel-summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'kkm_global' => 75,
        ])->assertStatus(200);

        $items = collect($res->json('data.items'))->keyBy('mapel_key');
        $regKey = 'reguler:' . $mapelId;
        $pilKey = 'pilihan:aplikasi pengolah angka test';

        $this->assertTrue($items->has($regKey));
        $this->assertTrue($items->has($pilKey));

        $regItem = $items->get($regKey);
        $this->assertFalse($regItem['is_pilihan']);
        $this->assertSame(2, $regItem['total_rombel']);
        $this->assertSame(2, $regItem['total_siswa']);
        $this->assertSame(1, $regItem['missing_count']);
        $this->assertSame(1, $regItem['drop_count']);
        $this->assertSame(1, $regItem['below_kkm_count']);
        $this->assertCount(2, $regItem['rombels']);

        $rombelsById = collect($regItem['rombels'])->keyBy('rombongan_belajar_id');
        $this->assertSame($guru1->nama, $rombelsById->get($rb10->rombongan_belajar_id)['guru_nama']);
        $this->assertSame($guru2->nama, $rombelsById->get($rb11->rombongan_belajar_id)['guru_nama']);

        $pilItem = $items->get($pilKey);
        $this->assertTrue($pilItem['is_pilihan']);
        $this->assertSame(1, $pilItem['total_rombel']);
        $this->assertSame(0, $pilItem['issue_total']);

        // Filter tingkat = 10 excludes rb11 & rbPilihan
        $res10 = $this->postJson('/api/admin/lihat-leger/mapel-summary', [
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $currSem->semester_id,
            'tingkat' => 10,
            'kkm_global' => 75,
        ])->assertStatus(200);

        $items10 = collect($res10->json('data.items'))->keyBy('mapel_key');
        $this->assertTrue($items10->has($regKey));
        $this->assertFalse($items10->has($pilKey));
        $this->assertSame(1, $items10->get($regKey)['total_rombel']);
        $this->assertSame(1, $items10->get($regKey)['drop_count']);
        $this->assertSame(0, $items10->get($regKey)['missing_count']);
    }
}
