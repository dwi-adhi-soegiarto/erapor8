<?php

namespace Tests\Feature;

use Tests\TestCase;

class VersionCommandGuardTest extends TestCase
{
    public function test_version_command_does_not_execute_raw_git_pull_stash_or_clean(): void
    {
        $path = app_path('Console/Commands/Version.php');
        $this->assertFileExists($path);

        $contents = file_get_contents($path);
        $this->assertNotFalse($contents);

        // Strip block comments and single-line // comments before checking
        $uncommented = preg_replace('/\/\*[\s\S]*?\*\//', '', $contents);
        $lines = preg_split('/\R/', $uncommented) ?: [];

        foreach ($lines as $index => $line) {
            $trimmed = ltrim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '//')) {
                continue;
            }

            $codeOnly = preg_replace('/\/\/.*$/', '', $trimmed);
            $this->assertDoesNotMatchRegularExpression(
                '/exec\s*\(\s*["\']git\s+(pull|stash|clean)\b/i',
                $codeOnly,
                sprintf('Uncommented line %d in Version.php must not call raw git pull/stash/clean.', $index + 1)
            );
        }
    }
}
