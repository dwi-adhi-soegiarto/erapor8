<?php

namespace Tests\Feature;

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PklController;
use App\Http\Controllers\RombelController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EraporSecurityAndRegressionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        DB::statement("ATTACH DATABASE ':memory:' AS ref");

        Schema::create('ref.semester', function (Blueprint $table) {
            $table->string('semester_id')->primary();
            $table->string('nama');
            $table->integer('tahun_ajaran_id')->nullable();
            $table->integer('semester')->nullable();
            $table->integer('periode_aktif')->default(1);
            $table->timestamps();
        });

        Schema::create('guru', function (Blueprint $table) {
            $table->string('guru_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama');
            $table->string('email')->nullable();
            $table->string('gelar_depan')->nullable();
            $table->string('gelar_belakang')->nullable();
            $table->string('photo')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('jurusan_sp', function (Blueprint $table) {
            $table->string('jurusan_sp_id')->primary();
            $table->string('nama_jurusan_sp');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ref.kurikulum', function (Blueprint $table) {
            $table->string('kurikulum_id')->primary();
            $table->string('nama_kurikulum');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('rombongan_belajar', function (Blueprint $table) {
            $table->string('rombongan_belajar_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->integer('jenis_rombel')->default(1);
            $table->integer('tingkat')->default(12);
            $table->string('nama');
            $table->string('guru_id')->nullable();
            $table->string('jurusan_sp_id')->nullable();
            $table->string('kurikulum_id')->nullable();
            $table->integer('kunci_nilai')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pembelajaran', function (Blueprint $table) {
            $table->string('pembelajaran_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('mata_pelajaran_id');
            $table->string('guru_id')->nullable();
            $table->string('guru_pengajar_id')->nullable();
            $table->string('induk_pembelajaran_id')->nullable();
            $table->string('nama_mata_pelajaran')->nullable();
            $table->integer('kelompok_id')->nullable();
            $table->integer('no_urut')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pengajar_pkl', function (Blueprint $table) {
            $table->string('pembelajaran_id');
            $table->string('guru_id');
            $table->primary(['pembelajaran_id', 'guru_id']);
        });

        Schema::create('ref.kelompok', function (Blueprint $table) {
            $table->integer('kelompok_id')->primary();
            $table->integer('kurikulum')->default(0);
            $table->string('nama_kelompok')->nullable();
            $table->timestamps();
        });

        Schema::create('ptk_keluar', function (Blueprint $table) {
            $table->string('ptk_keluar_id')->primary();
            $table->string('guru_id');
            $table->string('semester_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('dudi', function (Blueprint $table) {
            $table->string('dudi_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('mou', function (Blueprint $table) {
            $table->string('mou_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('dudi_id')->nullable();
            $table->string('nama_dudi')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('akt_pd', function (Blueprint $table) {
            $table->string('akt_pd_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('mou_id')->nullable();
            $table->string('judul_akt_pd')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('praktik_kerja_lapangan', function (Blueprint $table) {
            $table->string('pkl_id')->primary();
            $table->string('sekolah_id');
            $table->string('guru_id');
            $table->string('rombongan_belajar_id');
            $table->string('akt_pd_id');
            $table->string('semester_id');
            $table->date('tanggal_mulai');
            $table->date('tanggal_selesai');
            $table->string('instruktur')->nullable();
            $table->string('nip')->nullable();
            $table->timestamps();
        });

        Schema::create('pd_pkl', function (Blueprint $table) {
            $table->string('pd_pkl_id')->primary();
            $table->string('pkl_id');
            $table->string('peserta_didik_id');
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('nilai_pkl', function (Blueprint $table) {
            $table->string('nilai_pkl_id')->primary();
            $table->string('pkl_id');
            $table->string('peserta_didik_id');
            $table->string('tp_id');
            $table->integer('nilai')->nullable();
            $table->text('deskripsi')->nullable();
            $table->timestamps();
        });

        Schema::create('peserta_didik', function (Blueprint $table) {
            $table->string('peserta_didik_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('nama')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('anggota_rombel', function (Blueprint $table) {
            $table->string('anggota_rombel_id')->primary();
            $table->string('sekolah_id');
            $table->string('semester_id');
            $table->string('rombongan_belajar_id');
            $table->string('peserta_didik_id');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tp_pkl', function (Blueprint $table) {
            $table->string('tp_pkl_id')->primary();
            $table->string('pkl_id');
            $table->string('tp_id');
            $table->timestamps();
        });

        Schema::create('anggota_akt_pd', function (Blueprint $table) {
            $table->string('anggota_akt_pd_id')->primary();
            $table->string('sekolah_id')->nullable();
            $table->string('akt_pd_id')->nullable();
            $table->string('peserta_didik_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('ref.semester')->insert([
            'semester_id' => '20261',
            'nama' => '2026/2027 Ganjil',
            'periode_aktif' => 1,
        ]);
    }

    private function makeUser(string $sekolahId = 'sek-1', ?string $guruId = null, array $roles = ['admin']): User
    {
        $user = new class extends User {
            public array $fakeRoles = [];
            public $sekolah_id;
            public $guru_id;
            public function hasRole(\BackedEnum|array|string $name, mixed $team = null, bool $requireAll = false): bool
            {
                $allowed = is_array($name) ? $name : [$name];
                return !empty(array_intersect($allowed, $this->fakeRoles));
            }
        };
        $user->sekolah_id = $sekolahId;
        $user->guru_id = $guruId;
        $user->email = 'test@sekolah.sch.id';
        $user->fakeRoles = $roles;
        return $user;
    }

    public function test_pkl_index_search_filters_real_columns_without_500(): void
    {
        DB::table('guru')->insert(['guru_id' => 'g-1', 'sekolah_id' => 'sek-1', 'nama' => 'Guru A']);
        DB::table('rombongan_belajar')->insert([
            ['rombongan_belajar_id' => 'r-1', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'nama' => 'XII RPL 1'],
            ['rombongan_belajar_id' => 'r-2', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'nama' => 'XII TKJ 1'],
        ]);
        DB::table('dudi')->insert([
            ['dudi_id' => 'd-1', 'sekolah_id' => 'sek-1', 'nama' => 'PT Maju Jaya'],
            ['dudi_id' => 'd-2', 'sekolah_id' => 'sek-1', 'nama' => 'CV Karya'],
        ]);
        DB::table('mou')->insert([
            ['mou_id' => 'm-1', 'sekolah_id' => 'sek-1', 'dudi_id' => 'd-1', 'nama_dudi' => 'PT Maju Jaya'],
            ['mou_id' => 'm-2', 'sekolah_id' => 'sek-1', 'dudi_id' => 'd-2', 'nama_dudi' => 'CV Karya'],
        ]);
        DB::table('akt_pd')->insert([
            ['akt_pd_id' => 'a-1', 'sekolah_id' => 'sek-1', 'mou_id' => 'm-1', 'judul_akt_pd' => 'PKL RPL'],
            ['akt_pd_id' => 'a-2', 'sekolah_id' => 'sek-1', 'mou_id' => 'm-2', 'judul_akt_pd' => 'PKL TKJ'],
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            [
                'pkl_id' => 'pkl-1',
                'sekolah_id' => 'sek-1',
                'guru_id' => 'g-1',
                'rombongan_belajar_id' => 'r-1',
                'akt_pd_id' => 'a-1',
                'semester_id' => '20261',
                'tanggal_mulai' => '2026-07-01',
                'tanggal_selesai' => '2026-12-01',
                'instruktur' => 'Budi Santoso',
            ],
            [
                'pkl_id' => 'pkl-2',
                'sekolah_id' => 'sek-1',
                'guru_id' => 'g-1',
                'rombongan_belajar_id' => 'r-2',
                'akt_pd_id' => 'a-2',
                'semester_id' => '20261',
                'tanggal_mulai' => '2026-07-01',
                'tanggal_selesai' => '2026-12-01',
                'instruktur' => 'Siti Aminah',
            ],
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl', 'GET', [
            'guru_id' => 'g-1',
            'semester_id' => '20261',
            'sekolah_id' => 'sek-1',
            'q' => 'budi',
            'sortby' => 'created_at',
            'sortbydesc' => 'desc',
            'per_page' => 10,
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(PklController::class)->index();
        $json = $resp->getData(true);

        $this->assertSame(200, $resp->getStatusCode());
        $this->assertCount(1, $json['data']['data']);
        $this->assertSame('pkl-1', $json['data']['data'][0]['pkl_id']);
    }

    public function test_rombel_index_validates_sortby_and_scopes_search_to_school(): void
    {
        DB::table('rombongan_belajar')->insert([
            ['rombongan_belajar_id' => 'r-1', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'jenis_rombel' => 1, 'nama' => 'XII RPL 1'],
            ['rombongan_belajar_id' => 'r-2', 'sekolah_id' => 'sek-2', 'semester_id' => '20261', 'jenis_rombel' => 1, 'nama' => 'XII RPL 2'],
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar', 'GET', [
            'jenis_rombel' => 1,
            'semester_id' => '20261',
            'sekolah_id' => 'sek-2', // spoofed school
            'sortby' => 'nama; DROP TABLE rombongan_belajar',
            'sortbydesc' => 'SIDEWAYS',
            'q' => 'rpl',
            'per_page' => 10,
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->index();
        $json = $resp->getData(true);

        $this->assertSame(200, $resp->getStatusCode());
        $this->assertCount(1, $json['data']['data']);
        $this->assertSame('sek-1', $json['data']['data'][0]['sekolah_id']);
    }

    public function test_rombel_simpan_pembelajaran_preserves_guru_when_key_omitted(): void
    {
        $gPrimary = '00000000-0000-4000-8000-000000000001';
        $gExtra = '00000000-0000-4000-8000-000000000002';
        DB::table('guru')->insert([
            ['guru_id' => $gPrimary, 'sekolah_id' => 'sek-1', 'nama' => 'Guru Utama'],
            ['guru_id' => $gExtra, 'sekolah_id' => 'sek-1', 'nama' => 'Guru Ekstra'],
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-pkl',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '800001000',
            'guru_id' => $gPrimary,
            'guru_pengajar_id' => $gPrimary,
            'nama_mata_pelajaran' => 'PKL',
            'kelompok_id' => 1,
            'no_urut' => 1,
        ]);
        DB::table('pengajar_pkl')->insert([
            'pembelajaran_id' => 'pb-pkl',
            'guru_id' => $gExtra,
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/simpan-pembelajaran', 'POST', [
            'pembelajaran_id' => ['pb-pkl' => 'pb-pkl'],
            'nama' => ['pb-pkl' => 'PKL Updated'],
            // guru_pengajar_id intentionally omitted for partial update
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->simpan_pembelajaran();
        $this->assertSame(200, $resp->getStatusCode());

        $row = DB::table('pembelajaran')->where('pembelajaran_id', 'pb-pkl')->first();
        $this->assertSame($gPrimary, $row->guru_pengajar_id);
        $this->assertSame(1, DB::table('pengajar_pkl')->where('pembelajaran_id', 'pb-pkl')->where('guru_id', $gExtra)->count());
    }

    public function test_rombel_simpan_pembelajaran_rejects_cross_school_id(): void
    {
        DB::table('pembelajaran')->insert([
            [
                'pembelajaran_id' => 'pb-mine',
                'sekolah_id' => 'sek-1',
                'semester_id' => '20261',
                'rombongan_belajar_id' => 'r-1',
                'mata_pelajaran_id' => '100',
                'nama_mata_pelajaran' => 'IPA',
            ],
            [
                'pembelajaran_id' => 'pb-other',
                'sekolah_id' => 'sek-2',
                'semester_id' => '20261',
                'rombongan_belajar_id' => 'r-2',
                'mata_pelajaran_id' => '100',
                'nama_mata_pelajaran' => 'MTK',
            ],
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/simpan-pembelajaran', 'POST', [
            'pembelajaran_id' => ['pb-mine' => 'pb-mine', 'pb-other' => 'pb-other'],
            'semester_id' => '20261',
            'nama' => ['pb-mine' => 'IPA Hacked', 'pb-other' => 'Hacked'],
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->simpan_pembelajaran();
        $this->assertSame(403, $resp->getStatusCode());
        $this->assertSame('IPA', DB::table('pembelajaran')->where('pembelajaran_id', 'pb-mine')->value('nama_mata_pelajaran'));
        $this->assertSame('MTK', DB::table('pembelajaran')->where('pembelajaran_id', 'pb-other')->value('nama_mata_pelajaran'));
    }

    public function test_rombel_simpan_pembelajaran_rejects_guru_from_other_school(): void
    {
        $gOther = '00000000-0000-4000-8000-000000000099';
        DB::table('guru')->insert(['guru_id' => $gOther, 'sekolah_id' => 'sek-2', 'nama' => 'Guru Sekolah Lain']);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '800001000',
            'nama_mata_pelajaran' => 'PKL',
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/simpan-pembelajaran', 'POST', [
            'pembelajaran_id' => ['pb-1' => 'pb-1'],
            'guru_pengajar_id' => ['pb-1' => [$gOther]],
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RombelController::class)->simpan_pembelajaran();
    }

    public function test_rombel_pembelajaran_returns_404_when_rombel_missing_or_other_school(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/pembelajaran', 'POST', [
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->pembelajaran();
        $this->assertSame(404, $resp->getStatusCode());
    }

    public function test_dashboard_detil_penilaian_returns_404_when_missing(): void
    {
        $user = $this->makeUser('sek-1', 'g-1', ['admin']);
        $req = Request::create('/api/dashboard/detil-penilaian', 'POST', [
            'pembelajaran_id' => 'tidak-ada',
            'rombongan_belajar_id' => 'r-1',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);

        $resp = app(DashboardController::class)->detil_penilaian();
        $this->assertSame(404, $resp->getStatusCode());
    }

    public function test_pkl_resolve_effective_guru_id_filters_by_sekolah_id(): void
    {
        DB::table('guru')->insert([
            ['guru_id' => 'g-dapodik-other', 'sekolah_id' => 'sek-2', 'nama' => 'Guru Lain'],
            ['guru_id' => 'g-extra', 'sekolah_id' => 'sek-1', 'nama' => 'Guru Extra'],
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-1',
            'mata_pelajaran_id' => '800001000',
            'guru_id' => 'g-dapodik-other',
            'guru_pengajar_id' => 'g-extra',
        ]);

        $req = Request::create('/api/pkl/simpan', 'POST', ['sekolah_id' => 'sek-1']);
        $this->app->instance('request', $req);

        $controller = app(PklController::class);
        $method = new \ReflectionMethod($controller, 'resolveEffectivePklGuruId');
        $method->setAccessible(true);

        $this->assertSame('g-extra', $method->invoke($controller, 'g-extra', '20261', 'r-1'));
    }

    public function test_pkl_simpan_rejects_cross_school_rombel(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl/simpan', 'POST', [
            'tingkat' => 12,
            'rombongan_belajar_id' => 'r-other',
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-1',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Budi',
            'semester_id' => '20261',
            'sekolah_id' => 'sek-2',
            'guru_id' => 'g-1',
            'tp_id' => ['tp-1'],
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(PklController::class)->simpan();
        $this->assertSame(404, $resp->getStatusCode());
        $this->assertSame(0, DB::table('praktik_kerja_lapangan')->count());
    }

    public function test_pkl_save_rejects_cross_school_pkl_id(): void
    {
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-other',
            'sekolah_id' => 'sek-2',
            'guru_id' => 'g-other',
            'rombongan_belajar_id' => 'r-2',
            'akt_pd_id' => 'a-2',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Lain',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl/save', 'POST', [
            'aksi' => 'hapus-pd',
            'pkl_id' => 'pkl-other',
            'peserta_didik_id' => 'pd-1',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(PklController::class)->save();
        $this->assertSame(404, $resp->getStatusCode());
    }

    public function test_rombel_hapus_anggota_rombel_prakerin_requires_authorized_role_and_school(): void
    {
        DB::table('anggota_akt_pd')->insert([
            'anggota_akt_pd_id' => 'aa-1',
            'sekolah_id' => 'sek-2',
            'akt_pd_id' => 'a-1',
            'peserta_didik_id' => 'pd-1',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru']);
        $req = Request::create('/api/referensi/rombongan-belajar/hapus-anggota-rombel', 'POST', [
            'data' => 'prakerin',
            'anggota_rombel_id' => 'aa-1',
            'semester_id' => '20261',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->hapus_anggota_rombel();
        $this->assertSame(403, $resp->getStatusCode());
        $this->assertNull(DB::table('anggota_akt_pd')->where('anggota_akt_pd_id', 'aa-1')->value('deleted_at'));
    }

    public function test_dashboard_endpoints_reject_cross_school_ids(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
        ]);
        DB::table('pembelajaran')->insert([
            'pembelajaran_id' => 'pb-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'rombongan_belajar_id' => 'r-other',
            'mata_pelajaran_id' => '800001000',
            'nama_mata_pelajaran' => 'PKL',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['admin']);
        $req = Request::create('/api/dashboard/test', 'POST', [
            'pembelajaran_id' => 'pb-other',
            'rombongan_belajar_id' => 'r-other',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $controller = app(DashboardController::class);
        $this->assertSame(404, $controller->detil_penilaian()->getStatusCode());
        $this->assertSame(404, $controller->generate_nilai()->getStatusCode());
        $this->assertSame(404, $controller->generate_nilai_pkl_bulk()->getStatusCode());
    }

    public function test_pkl_save_rejects_cross_school_hapus_and_edit_and_add(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-other',
            'sekolah_id' => 'sek-2',
            'guru_id' => 'g-other',
            'rombongan_belajar_id' => 'r-other',
            'akt_pd_id' => 'a-other',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Lain',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);

        foreach (['hapus', 'edit'] as $aksi) {
            $req = Request::create('/api/pkl/save', 'POST', [
                'aksi' => $aksi,
                'pkl_id' => 'pkl-other',
                'tingkat' => 12,
                'rombongan_belajar_id' => 'r-other',
                'dudi_id' => 'd-1',
                'akt_pd_id' => 'a-other',
                'tanggal_mulai' => '2026-07-01',
                'tanggal_selesai' => '2026-12-01',
                'instruktur' => 'Hacked',
                'semester_id' => '20261',
                'tp_id' => ['tp-1'],
            ]);
            $req->setUserResolver(fn () => $user);
            $this->app->instance('request', $req);
            $this->actingAs($user);

            $resp = app(PklController::class)->save();
            $this->assertSame(404, $resp->getStatusCode(), "Expected 404 for aksi={$aksi}");
        }

        $this->assertSame(1, DB::table('praktik_kerja_lapangan')->where('pkl_id', 'pkl-other')->count());
        $this->assertSame('Pak Lain', DB::table('praktik_kerja_lapangan')->where('pkl_id', 'pkl-other')->value('instruktur'));

        $reqAdd = Request::create('/api/pkl/save', 'POST', [
            'aksi' => 'add',
            'tingkat' => 12,
            'rombongan_belajar_id' => 'r-other',
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-other',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Hacked',
            'semester_id' => '20261',
            'sekolah_id' => 'sek-2',
            'guru_id' => 'g-1',
            'tp_id' => ['tp-1'],
        ]);
        $reqAdd->setUserResolver(fn () => $user);
        $this->app->instance('request', $reqAdd);
        $this->actingAs($user);

        $respAdd = app(PklController::class)->save();
        $this->assertSame(404, $respAdd->getStatusCode());
    }

    public function test_rombel_anggota_rombel_rejects_cross_school_rombel(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
        ]);

        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/anggota-rombel', 'POST', [
            'rombongan_belajar_id' => 'r-other',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->anggota_rombel();
        $this->assertSame(404, $resp->getStatusCode());
    }

    public function test_pkl_get_siswa_and_get_detil_reject_cross_school_pkl_id(): void
    {
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-other',
            'sekolah_id' => 'sek-2',
            'guru_id' => 'g-other',
            'rombongan_belajar_id' => 'r-other',
            'akt_pd_id' => 'a-other',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Lain',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl/get-siswa', 'POST', [
            'pkl_id' => 'pkl-other',
            'rombongan_belajar_id' => 'r-other',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $controller = app(PklController::class);
        $this->assertSame(404, $controller->get_siswa()->getStatusCode());
        $this->assertNull($controller->get_detil());
    }

    public function test_pkl_save_edit_rejects_cross_school_rombel_and_handles_missing_tp_id(): void
    {
        DB::table('rombongan_belajar')->insert([
            ['rombongan_belajar_id' => 'r-1', 'sekolah_id' => 'sek-1', 'semester_id' => '20261', 'nama' => 'XII RPL 1'],
            ['rombongan_belajar_id' => 'r-other', 'sekolah_id' => 'sek-2', 'semester_id' => '20261', 'nama' => 'XII Lain'],
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-1',
            'sekolah_id' => 'sek-1',
            'guru_id' => 'g-1',
            'rombongan_belajar_id' => 'r-1',
            'akt_pd_id' => 'a-1',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Awal',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $reqCross = Request::create('/api/pkl/save', 'POST', [
            'aksi' => 'edit',
            'pkl_id' => 'pkl-1',
            'tingkat' => 12,
            'rombongan_belajar_id' => 'r-other',
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-1',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Baru',
            'semester_id' => '20261',
        ]);
        $reqCross->setUserResolver(fn () => $user);
        $this->app->instance('request', $reqCross);
        $this->actingAs($user);

        $this->assertSame(404, app(PklController::class)->save()->getStatusCode());
        $this->assertSame('r-1', DB::table('praktik_kerja_lapangan')->where('pkl_id', 'pkl-1')->value('rombongan_belajar_id'));
    }

    public function test_pkl_save_edit_preserves_tp_pkl_when_tp_id_key_omitted(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'nama' => 'XII RPL 1',
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-1',
            'sekolah_id' => 'sek-1',
            'guru_id' => 'g-1',
            'rombongan_belajar_id' => 'r-1',
            'akt_pd_id' => 'a-1',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Awal',
        ]);
        DB::table('tp_pkl')->insert([
            'tp_pkl_id' => 'tpp-1',
            'pkl_id' => 'pkl-1',
            'tp_id' => 'tp-existing',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl/save', 'POST', [
            'aksi' => 'edit',
            'pkl_id' => 'pkl-1',
            'tingkat' => 12,
            'rombongan_belajar_id' => 'r-1',
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-1',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Baru',
            'semester_id' => '20261',
            // tp_id intentionally omitted
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        app(PklController::class)->save();
        $this->assertSame(1, DB::table('tp_pkl')->where('pkl_id', 'pkl-1')->where('tp_id', 'tp-existing')->count());
    }

    public function test_pkl_and_rombel_endpoints_fail_closed_403_when_user_lacks_sekolah_id(): void
    {
        $userNoSchool = $this->makeUser('', 'g-1', ['admin', 'guru', 'pembimbing']);
        $req = Request::create('/api/test', 'POST', [
            'sekolah_id' => 'sek-1',
            'pkl_id' => 'pkl-1',
            'rombongan_belajar_id' => 'r-1',
            'tingkat' => 12,
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-1',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Budi',
            'semester_id' => '20261',
            'aksi' => 'hapus',
            'tp_id' => ['tp-1'],
        ]);
        $req->setUserResolver(fn () => $userNoSchool);
        $this->app->instance('request', $req);
        $this->actingAs($userNoSchool);

        $pkl = app(PklController::class);
        $this->assertSame(403, $pkl->simpan()->getStatusCode());
        $this->assertSame(403, $pkl->save()->getStatusCode());
        $this->assertSame(403, $pkl->get_detil()->getStatusCode());
        $this->assertSame(403, $pkl->get_pkl()->getStatusCode());
        $this->assertSame(403, $pkl->get_siswa()->getStatusCode());

        $rombel = app(RombelController::class);
        $this->assertSame(403, $rombel->index()->getStatusCode());
        $this->assertSame(403, $rombel->pembelajaran()->getStatusCode());
        $this->assertSame(403, $rombel->anggota_rombel()->getStatusCode());
    }

    public function test_rombel_simpan_pembelajaran_returns_422_when_ids_empty(): void
    {
        $user = $this->makeUser('sek-1', null, ['admin']);
        $req = Request::create('/api/referensi/rombongan-belajar/simpan-pembelajaran', 'POST', [
            'pembelajaran_id' => [],
            'semester_id' => '20261',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        $resp = app(RombelController::class)->simpan_pembelajaran();
        $this->assertSame(422, $resp->getStatusCode());
    }

    public function test_dashboard_status_penilaian_requires_admin_and_own_school(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-other',
            'sekolah_id' => 'sek-2',
            'semester_id' => '20261',
            'nama' => 'XII Lain',
            'kunci_nilai' => 0,
        ]);

        $guru = $this->makeUser('sek-1', 'g-1', ['guru']);
        $reqGuru = Request::create('/api/dashboard/status-penilaian', 'POST', [
            'rombongan_belajar_id' => 'r-other',
            'semester_id' => '20261',
            'status' => 0,
        ]);
        $reqGuru->setUserResolver(fn () => $guru);
        $this->app->instance('request', $reqGuru);
        $this->actingAs($guru);

        $this->assertSame(403, app(DashboardController::class)->status_penilaian()->getStatusCode());
        $this->assertSame(0, (int) DB::table('rombongan_belajar')->where('rombongan_belajar_id', 'r-other')->value('kunci_nilai'));

        $admin = $this->makeUser('sek-1', null, ['admin']);
        $reqCross = Request::create('/api/dashboard/status-penilaian', 'POST', [
            'rombongan_belajar_id' => 'r-other',
            'semester_id' => '20261',
            'status' => 0,
        ]);
        $reqCross->setUserResolver(fn () => $admin);
        $this->app->instance('request', $reqCross);
        $this->actingAs($admin);

        $this->assertSame(404, app(DashboardController::class)->status_penilaian()->getStatusCode());
        $this->assertSame(0, (int) DB::table('rombongan_belajar')->where('rombongan_belajar_id', 'r-other')->value('kunci_nilai'));
    }

    public function test_pkl_save_edit_does_not_wipe_pd_pkl_when_anggota_akt_pd_empty(): void
    {
        DB::table('rombongan_belajar')->insert([
            'rombongan_belajar_id' => 'r-1',
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'nama' => 'XII RPL 1',
        ]);
        DB::table('praktik_kerja_lapangan')->insert([
            'pkl_id' => 'pkl-1',
            'sekolah_id' => 'sek-1',
            'guru_id' => 'g-1',
            'rombongan_belajar_id' => 'r-1',
            'akt_pd_id' => 'a-empty',
            'semester_id' => '20261',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Awal',
        ]);
        DB::table('pd_pkl')->insert([
            'pd_pkl_id' => 'pdp-1',
            'pkl_id' => 'pkl-1',
            'peserta_didik_id' => 'pd-keep',
        ]);

        $user = $this->makeUser('sek-1', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl/save', 'POST', [
            'aksi' => 'edit',
            'pkl_id' => 'pkl-1',
            'tingkat' => 12,
            'rombongan_belajar_id' => 'r-1',
            'dudi_id' => 'd-1',
            'akt_pd_id' => 'a-empty',
            'tanggal_mulai' => '2026-07-01',
            'tanggal_selesai' => '2026-12-01',
            'instruktur' => 'Pak Baru',
            'semester_id' => '20261',
        ]);
        $req->setUserResolver(fn () => $user);
        $this->app->instance('request', $req);
        $this->actingAs($user);

        app(PklController::class)->save();
        $this->assertSame(1, DB::table('pd_pkl')->where('pkl_id', 'pkl-1')->where('peserta_didik_id', 'pd-keep')->count());
    }

    public function test_pkl_index_fails_closed_403_when_user_lacks_sekolah_id(): void
    {
        $userNoSchool = $this->makeUser('', 'g-1', ['guru', 'pembimbing']);
        $req = Request::create('/api/pkl', 'GET', [
            'sekolah_id' => 'sek-1',
            'semester_id' => '20261',
            'guru_id' => 'g-1',
        ]);
        $req->setUserResolver(fn () => $userNoSchool);
        $this->app->instance('request', $req);
        $this->actingAs($userNoSchool);

        $this->assertSame(403, app(PklController::class)->index()->getStatusCode());
    }
}
