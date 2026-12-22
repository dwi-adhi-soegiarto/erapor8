<?php

namespace Tests\Feature;

use Tests\TestCase;

class SepuluhBesarTest extends TestCase
{
    public function test_sepuluh_besar_api_requires_authentication(): void
    {
        $this->getJson('/api/sepuluh-besar')->assertStatus(401);
        $this->getJson('/api/sepuluh-besar/data')->assertStatus(401);
    }

    public function test_sepuluh_besar_excel_and_pdf_require_signed_url(): void
    {
        $id = '00000000-0000-0000-0000-000000000001';
        $this->get("/downloads/sepuluh-besar/{$id}")->assertStatus(403);
        $this->get("/cetak/sepuluh-besar/{$id}")->assertStatus(403);
    }
}
