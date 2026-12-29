<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SignedDownloadUrlTest extends TestCase
{
    public function test_unsigned_sensitive_download_and_print_routes_return_403(): void
    {
        $dummy = '00000000-0000-0000-0000-000000000000';

        $urls = [
            "/downloads/pengguna/ptk/{$dummy}/20252",
            "/downloads/leger-nilai-kurmer/{$dummy}/{$dummy}/20252",
            "/downloads/leger-nilai-bulk/{$dummy}/20252",
            "/downloads/leger-nilai-akhir/{$dummy}/{$dummy}/20252",
            "/downloads/leger-nilai-akhir-bulk/{$dummy}/20252",
            "/downloads/rekap-pdss/{$dummy}",
            "/downloads/audit-anomali/{$dummy}/20261",
            "/cetak/sertifikat/{$dummy}/{$dummy}",
            "/cetak/rapor-semester/{$dummy}/{$dummy}/20252",
            "/cetak/rapor-nilai-akhir/{$dummy}/{$dummy}/20252",
            "/cetak/rapor-p5/{$dummy}/20252",
            "/cetak/rapor-pkl/{$dummy}/{$dummy}/{$dummy}/20252",
            "/cetak/rapor-akademik/{$dummy}/{$dummy}/20252",
            "/cetak/rapor-cover/{$dummy}/{$dummy}/20252",
            "/cetak/rapor-pelengkap/{$dummy}/{$dummy}/20252",
            "/cetak/bulk-rapor/download/test-job-id",
        ];

        foreach ($urls as $url) {
            $response = $this->get($url);
            $response->assertStatus(403, "Expected 403 for unsigned URL: {$url}");
        }
    }

    public function test_expired_signed_url_returns_403(): void
    {
        $dummy = '00000000-0000-0000-0000-000000000000';
        $expiredUrl = URL::temporarySignedRoute(
            'unduh-pengguna',
            now()->subMinute(),
            ['data' => 'ptk', 'sekolah_id' => $dummy, 'semester_id' => '20252']
        );

        $this->get($expiredUrl)->assertStatus(403);
    }

    public function test_signed_url_endpoint_requires_authentication(): void
    {
        $this->postJson('/api/signed-url', [
            'name' => 'unduh-pengguna',
            'params' => [
                'data' => 'ptk',
                'sekolah_id' => '00000000-0000-0000-0000-000000000000',
                'semester_id' => '20252',
            ],
        ])->assertStatus(401);
    }

    public function test_signed_url_endpoint_rejects_unknown_route_name(): void
    {
        $user = User::first();
        if (!$user) {
            $this->markTestSkipped('No user available in database.');
        }

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'route-tidak-diizinkan',
                'params' => [],
            ])
            ->assertStatus(422);
    }

    public function test_signed_url_endpoint_rejects_non_admin_for_unduh_pengguna(): void
    {
        $nonAdmin = User::whereHas('roles', function ($q) {
            $q->where('name', '!=', 'admin');
        })->whereDoesntHave('roles', function ($q) {
            $q->where('name', 'admin');
        })->first();

        if (!$nonAdmin) {
            $this->markTestSkipped('No non-admin user available in database.');
        }

        $this->actingAs($nonAdmin, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'unduh-pengguna',
                'params' => [
                    'data' => 'ptk',
                    'sekolah_id' => $nonAdmin->sekolah_id,
                    'semester_id' => '20252',
                ],
            ])
            ->assertStatus(403);
    }

    public function test_signed_url_endpoint_generates_valid_temporary_url_for_admin(): void
    {
        $admin = User::whereHas('roles', function ($q) {
            $q->where('name', 'admin');
        })->first();

        if (!$admin) {
            $this->markTestSkipped('No admin user available in database.');
        }

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'unduh-pengguna',
                'params' => [
                    'data' => 'ptk',
                    'sekolah_id' => $admin->sekolah_id,
                    'semester_id' => '20252',
                ],
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['url', 'expires_in']);

        $url = $response->json('url');
        $this->assertStringContainsString('signature=', $url);
        $this->assertStringContainsString('expires=', $url);

        // Round-trip: following the returned relative signed URL must pass signature middleware.
        $follow = $this->get($url);
        $this->assertNotSame(403, $follow->getStatusCode(), 'Relative signed URL returned 403 Invalid signature');
    }

    public function test_no_frontend_file_links_directly_to_signed_cetak_or_download_routes(): void
    {
        $signedPrefixes = [
            '/cetak/sertifikat/',
            '/cetak/rapor-cover/',
            '/cetak/rapor-semester/',
            '/cetak/rapor-nilai-akhir/',
            '/cetak/rapor-p5/',
            '/cetak/rapor-pkl/',
            '/cetak/rapor-akademik/',
            '/cetak/rapor-pelengkap/',
            '/cetak/sepuluh-besar/',
            '/downloads/leger-nilai-kurmer/',
            '/downloads/leger-nilai-bulk/',
            '/downloads/leger-nilai-akhir/',
            '/downloads/leger-nilai-akhir-bulk/',
            '/downloads/rekap-eligible/',
            '/downloads/rekap-pdss/',
            '/downloads/audit-anomali/',
            '/downloads/sepuluh-besar/',
            '/downloads/pengguna/',
        ];

        $violations = [];
        $dir = new \RecursiveDirectoryIterator(resource_path('js'), \FilesystemIterator::SKIP_DOTS);
        foreach (new \RecursiveIteratorIterator($dir) as $file) {
            if (! in_array($file->getExtension(), ['vue', 'js'], true)) {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            foreach ($signedPrefixes as $prefix) {
                if (str_contains($content, $prefix)) {
                    $violations[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . " => {$prefix}";
                }
            }
        }

        $this->assertSame([], $violations, "Found raw unsigned links to signed routes:\n" . implode("\n", $violations));
    }

    public function test_signed_url_endpoint_allows_wali_role_for_rapor_akademik(): void
    {
        $wali = User::whereHas('roles', function ($q) {
            $q->where('name', 'wali');
        })->whereDoesntHave('roles', function ($q) {
            $q->whereIn('name', ['admin', 'waka']);
        })->first();

        if (!$wali) {
            $this->markTestSkipped('No wali-only user available in database.');
        }

        $activeSemesterId = \App\Models\Semester::where('periode_aktif', 1)->value('semester_id') ?? '20261';
        $rombel = \App\Models\RombonganBelajar::where('sekolah_id', $wali->sekolah_id)
            ->where('guru_id', $wali->guru_id)
            ->where('semester_id', $activeSemesterId)
            ->first();
        if (!$rombel) {
            $this->markTestSkipped('No rombel available for wali in active semester.');
        }

        $pd = \App\Models\PesertaDidik::where('sekolah_id', $wali->sekolah_id)
            ->whereHas('anggota_rombel', function ($q) use ($rombel) {
                $q->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            })->first();
        if (!$pd) {
            $this->markTestSkipped('No peserta didik available in wali rombel.');
        }

        $response = $this->actingAs($wali, 'sanctum')
            ->postJson('/api/signed-url', [
                'name' => 'rapor-akademik',
                'params' => [
                    'peserta_didik_id' => $pd->peserta_didik_id,
                    'sekolah_id' => $wali->sekolah_id,
                    'semester_id' => $activeSemesterId,
                ],
            ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['url', 'expires_in']);
    }

    public function test_signed_url_controller_uses_real_wali_role_name_not_walas(): void
    {
        $content = file_get_contents(app_path('Http/Controllers/SignedUrlController.php'));
        $this->assertStringNotContainsString("'walas'", $content, "SignedUrlController must use 'wali' (real roles.name), not 'walas'.");
    }
}
