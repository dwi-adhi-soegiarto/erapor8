<?php

namespace Tests\Unit;

use App\Services\DeskripsiKompetensi;
use PHPUnit\Framework\TestCase;

class DeskripsiKompetensiTest extends TestCase
{
    public function test_gabung_merges_duplicate_kompeten_prefixes(): void
    {
        $result = DeskripsiKompetensi::gabung([
            'Menunjukkan penguasaan yang baik dalam konfigurasi LAN.',
            'Menunjukkan penguasaan dalam konfigurasi DNS.',
        ], 'kompeten');

        $this->assertNotNull($result);
        $this->assertSame(1, substr_count(mb_strtolower($result), 'menunjukkan penguasaan'));
        $this->assertStringContainsString('LAN', $result);
        $this->assertStringContainsString('DNS', $result);
    }

    public function test_gabung_cleans_filler_phrases_and_empty_inputs(): void
    {
        $result = DeskripsiKompetensi::gabung([
            null,
            '   ',
            'Perlu ditingkatkan dalam peserta didik mampu memahami NAT.',
        ], 'inkompeten');

        $this->assertNotNull($result);
        $this->assertStringContainsString('Perlu ditingkatkan dalam', $result);
        $this->assertStringNotContainsString('peserta didik mampu', mb_strtolower($result));
        $this->assertStringContainsString('NAT', $result);
    }

    public function test_gabung_returns_null_when_all_inputs_empty(): void
    {
        $this->assertNull(DeskripsiKompetensi::gabung([null, '', '  '], 'kompeten'));
    }
}
