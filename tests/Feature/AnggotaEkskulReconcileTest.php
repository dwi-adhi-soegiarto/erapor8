<?php

namespace Tests\Feature;

use App\Models\AnggotaRombel;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\Setting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class AnggotaEkskulReconcileTest extends TestCase
{
    use DatabaseTransactions;

    private function createFixture(): array
    {
        $sekolah = Sekolah::first();
        $this->assertNotNull($sekolah, 'Harus ada sekolah di database untuk fixture test');
        $semester = Semester::where('periode_aktif', 1)->first() ?? Semester::first();
        $this->assertNotNull($semester, 'Harus ada semester di database untuk fixture test');
        $existingRombel = RombonganBelajar::where('sekolah_id', $sekolah->sekolah_id)->first();
        $this->assertNotNull($existingRombel, 'Harus ada rombongan_belajar referensi di database');

        $rombelEkskul = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => 'Pramuka Test Reconcile',
            'guru_id' => $existingRombel->guru_id,
            'tingkat' => 10,
            'jenis_rombel' => 51,
            'last_sync' => now(),
        ]);

        $rombelReguler = RombonganBelajar::create([
            'rombongan_belajar_id' => (string) Str::uuid(),
            'rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'jurusan_id' => $existingRombel->jurusan_id,
            'jurusan_sp_id' => $existingRombel->jurusan_sp_id,
            'kurikulum_id' => $existingRombel->kurikulum_id,
            'nama' => 'X Reguler Test Reconcile',
            'guru_id' => $existingRombel->guru_id,
            'tingkat' => 10,
            'jenis_rombel' => 1,
            'last_sync' => now(),
        ]);

        $makePd = function (string $suffix) use ($sekolah) {
            return PesertaDidik::create([
                'peserta_didik_id' => (string) Str::uuid(),
                'peserta_didik_id_dapodik' => (string) Str::uuid(),
                'sekolah_id' => $sekolah->sekolah_id,
                'no_induk' => 'EKS' . $suffix,
                'nama' => 'Siswa Ekskul ' . $suffix,
                'nisn' => '0099' . str_pad($suffix, 6, '0', STR_PAD_LEFT),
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
        };

        $pdActive = $makePd('101');
        $pdRemoved = $makePd('102');

        $arActive = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'rombongan_belajar_id' => $rombelEkskul->rombongan_belajar_id,
            'peserta_didik_id' => $pdActive->peserta_didik_id,
            'semester_id' => $semester->semester_id,
            'last_sync' => now(),
        ]);

        $arRemoved = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'rombongan_belajar_id' => $rombelEkskul->rombongan_belajar_id,
            'peserta_didik_id' => $pdRemoved->peserta_didik_id,
            'semester_id' => $semester->semester_id,
            'last_sync' => now(),
        ]);

        $arReguler = AnggotaRombel::create([
            'anggota_rombel_id' => (string) Str::uuid(),
            'anggota_rombel_id_dapodik' => (string) Str::uuid(),
            'sekolah_id' => $sekolah->sekolah_id,
            'rombongan_belajar_id' => $rombelReguler->rombongan_belajar_id,
            'peserta_didik_id' => $pdRemoved->peserta_didik_id,
            'semester_id' => $semester->semester_id,
            'last_sync' => now(),
        ]);

        $syncToken = 'test-sync-token-' . Str::random(16);
        Setting::updateOrCreate(
            ['key' => 'synchronizer_api_token_hash', 'sekolah_id' => $sekolah->sekolah_id],
            ['value' => hash('sha256', $syncToken)],
        );

        return [$sekolah, $semester, $arActive, $arRemoved, $arReguler, $syncToken];
    }

    public function test_reconcile_anggota_ekskul_soft_deletes_removed_members_without_touching_regular_rombel(): void
    {
        [$sekolah, $semester, $arActive, $arRemoved, $arReguler, $syncToken] = $this->createFixture();

        $payload = [
            [
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semester->semester_id,
                'active_ids' => [$arActive->anggota_rombel_id],
                'allow_empty' => true,
            ],
        ];

        $response = $this->withHeaders([
            'x-api-key' => $sekolah->sekolah_id,
            'x-api-npsn' => $sekolah->npsn,
            'X-Sync-Token' => $syncToken,
        ])->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'reconcile_anggota_ekskul',
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'json' => prepare_send(json_encode($payload)),
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'processed' => 1,
                'errors' => [],
            ]);

        $this->assertNull(AnggotaRombel::find($arActive->anggota_rombel_id)?->deleted_at);
        $this->assertNotNull(AnggotaRombel::withTrashed()->find($arRemoved->anggota_rombel_id)?->deleted_at);
        $this->assertNull(AnggotaRombel::find($arReguler->anggota_rombel_id)?->deleted_at);
    }

    public function test_reconcile_anggota_ekskul_handles_empty_active_ids_when_allow_empty_is_true_and_guards_when_false(): void
    {
        [$sekolah, $semester, $arActive, $arRemoved, $arReguler, $syncToken] = $this->createFixture();

        // Without allow_empty, empty active_ids must not delete anything
        $guardPayload = [
            [
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semester->semester_id,
                'active_ids' => [],
            ],
        ];

        $this->withHeaders([
            'x-api-key' => $sekolah->sekolah_id,
            'x-api-npsn' => $sekolah->npsn,
            'X-Sync-Token' => $syncToken,
        ])->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'reconcile_anggota_ekskul',
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'json' => prepare_send(json_encode($guardPayload)),
        ])->assertStatus(200)->assertJson(['errors' => []]);

        $this->assertNotNull(AnggotaRombel::find($arActive->anggota_rombel_id));
        $this->assertNotNull(AnggotaRombel::find($arRemoved->anggota_rombel_id));

        // With allow_empty = true, empty active_ids soft-deletes all ekskul members in that school+semester
        $emptyPayload = [
            [
                'sekolah_id' => $sekolah->sekolah_id,
                'semester_id' => $semester->semester_id,
                'active_ids' => [],
                'allow_empty' => true,
            ],
        ];

        $this->withHeaders([
            'x-api-key' => $sekolah->sekolah_id,
            'x-api-npsn' => $sekolah->npsn,
            'X-Sync-Token' => $syncToken,
        ])->postJson('/api/sinkronisasi/synchronizer', [
            'table' => 'reconcile_anggota_ekskul',
            'sekolah_id' => $sekolah->sekolah_id,
            'semester_id' => $semester->semester_id,
            'json' => prepare_send(json_encode($emptyPayload)),
        ])->assertStatus(200)->assertJson(['processed' => 1, 'errors' => []]);

        $this->assertNotNull(AnggotaRombel::withTrashed()->find($arActive->anggota_rombel_id)?->deleted_at);
        $this->assertNotNull(AnggotaRombel::withTrashed()->find($arRemoved->anggota_rombel_id)?->deleted_at);
        $this->assertNull(AnggotaRombel::find($arReguler->anggota_rombel_id)?->deleted_at);
    }
}
