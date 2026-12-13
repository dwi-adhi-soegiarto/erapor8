<?php

namespace Tests\Feature;

use Tests\TestCase;

class UpdatePekerjaanSeederSafetyTest extends TestCase
{
    public function test_pekerjaan_seeder_does_not_call_truncate(): void
    {
        $source = file_get_contents(database_path('seeders/PekerjaanSeeder.php'));
        $this->assertNotFalse($source);

        $lines = preg_split('/\R/', $source);
        $activeTruncateCalls = [];

        foreach ($lines as $index => $line) {
            $trimmed = ltrim($line);
            if (str_starts_with($trimmed, '//') || str_starts_with($trimmed, '*') || str_starts_with($trimmed, '/*')) {
                continue;
            }
            if (preg_match('/->\s*truncate\s*\(/i', $trimmed)) {
                $activeTruncateCalls[] = ($index + 1) . ': ' . $trimmed;
            }
        }

        $this->assertSame([], $activeTruncateCalls, 'PekerjaanSeeder must not call truncate() because PostgreSQL TRUNCATE CASCADE wipes peserta_didik and users.');
    }
}
