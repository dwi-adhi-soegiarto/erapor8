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
}
