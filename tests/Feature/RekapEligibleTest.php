<?php

namespace Tests\Feature;

use Tests\TestCase;

class RekapEligibleTest extends TestCase
{
    public function test_rekap_eligible_api_requires_authentication(): void
    {
        $this->getJson('/api/rekap-eligible')->assertStatus(401);
        $this->getJson('/api/rekap-eligible/data')->assertStatus(401);
        $this->getJson('/api/rekap-eligible/detail')->assertStatus(401);
        $this->postJson('/api/rekap-eligible/keputusan')->assertStatus(401);
    }

    public function test_rekap_eligible_excel_requires_signed_url(): void
    {
        $response = $this->get('/downloads/rekap-eligible/00000000-0000-0000-0000-000000000001');
        $response->assertStatus(403);
    }
}
