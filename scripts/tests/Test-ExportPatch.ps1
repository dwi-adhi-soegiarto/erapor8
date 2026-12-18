$ErrorActionPreference = 'Stop'

$RepoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$ExportScript = Join-Path $RepoRoot 'scripts\export-patch.ps1'

function Invoke-Git {
    param(
        [Parameter(Mandatory = $true)]
        [string[]]$Args
    )
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & git @Args 2>&1
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    if ($code -ne 0) {
        $joined = ($output | Out-String).Trim()
        throw "git $($Args -join ' ') failed with exit code ${code}: $joined"
    }
    return ($output | Out-String).Trim()
}

function Assert-True {
    param(
        [bool]$Condition,
        [string]$Message
    )
    if (-not $Condition) {
        throw "ASSERTION FAILED: $Message"
    }
}

$tempRoot = Join-Path $env:TEMP ('erapor_test_export_' + [guid]::NewGuid().ToString('N'))

try {
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null
    $bareOrigin = Join-Path $tempRoot 'origin.git'
    $seedRepo = Join-Path $tempRoot 'seed'
    $workRepo = Join-Path $tempRoot 'work'
    $outputZip = Join-Path $tempRoot 'out\erapor-custom-patch.zip'

    Invoke-Git @('init', '--bare', $bareOrigin) | Out-Null
    Invoke-Git @('--git-dir', $bareOrigin, 'symbolic-ref', 'HEAD', 'refs/heads/main') | Out-Null

    Invoke-Git @('clone', $bareOrigin, $seedRepo) | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.name', 'Test User') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.email', 'test@example.com') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'checkout', '-b', 'main') | Out-Null

    'upstream base' | Set-Content -Path (Join-Path $seedRepo 'README.md') -Encoding UTF8
    Invoke-Git @('-C', $seedRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'commit', '-m', 'chore: initial upstream') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'push', '-u', 'origin', 'main') | Out-Null

    Invoke-Git @('clone', $bareOrigin, $workRepo) | Out-Null
    Invoke-Git @('-C', $workRepo, 'config', 'user.name', 'Test User') | Out-Null
    Invoke-Git @('-C', $workRepo, 'config', 'user.email', 'test@example.com') | Out-Null
    Invoke-Git @('-C', $workRepo, 'checkout', '-b', 'lokal/erapor-sekolah') | Out-Null

    # Custom feature files
    $customDir = Join-Path $workRepo 'app\Custom'
    New-Item -ItemType Directory -Path $customDir -Force | Out-Null
    '<?php // custom feature' | Set-Content -Path (Join-Path $customDir 'Feature.php') -Encoding UTF8

    $jsDir = Join-Path $workRepo 'resources\js'
    New-Item -ItemType Directory -Path $jsDir -Force | Out-Null
    'console.log("custom");' | Set-Content -Path (Join-Path $jsDir 'custom.js') -Encoding UTF8

    # Files that MUST be excluded even if tracked/changed
    'APP_KEY=secret' | Set-Content -Path (Join-Path $workRepo '.env') -Encoding UTF8

    $logDir = Join-Path $workRepo 'storage\logs'
    New-Item -ItemType Directory -Path $logDir -Force | Out-Null
    'log line' | Set-Content -Path (Join-Path $logDir 'laravel.log') -Encoding UTF8

    $dbDir = Join-Path $workRepo 'database'
    New-Item -ItemType Directory -Path $dbDir -Force | Out-Null
    'sqlite-dummy' | Set-Content -Path (Join-Path $dbDir 'test.sqlite') -Encoding UTF8

    $docsDir = Join-Path $workRepo 'docs\plans'
    New-Item -ItemType Directory -Path $docsDir -Force | Out-Null
    '# plan' | Set-Content -Path (Join-Path $docsDir 'test.md') -Encoding UTF8

    Invoke-Git @('-C', $workRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $workRepo, 'commit', '-m', 'feat: add custom files and excluded test files') | Out-Null

    # Untracked dummy built assets (public/build/manifest.json)
    $buildDir = Join-Path $workRepo 'public\build'
    New-Item -ItemType Directory -Path $buildDir -Force | Out-Null
    '{"resources/js/custom.js":{"file":"assets/custom.js"}}' | Set-Content -Path (Join-Path $buildDir 'manifest.json') -Encoding UTF8

    # Untracked dummy vendor package (vendor/laravel/socialite/Socialite.php)
    $vendorDir = Join-Path $workRepo 'vendor\laravel\socialite'
    New-Item -ItemType Directory -Path $vendorDir -Force | Out-Null
    '<?php // socialite' | Set-Content -Path (Join-Path $vendorDir 'Socialite.php') -Encoding UTF8

    # Ensure working tree is clean for the git-tracked files, or ignore untracked public/build and vendor via .gitignore
    @('public/build/', 'vendor/') | Set-Content -Path (Join-Path $workRepo '.gitignore') -Encoding UTF8
    Invoke-Git @('-C', $workRepo, 'add', '.gitignore') | Out-Null
    Invoke-Git @('-C', $workRepo, 'commit', '-m', 'chore: ignore public/build and vendor') | Out-Null

    Assert-True (Test-Path $ExportScript) "export-patch.ps1 not found at $ExportScript"

    $carryOverZip = Join-Path $tempRoot 'out\erapor-custom-carryover.zip'

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $scriptOut = & powershell -NoProfile -ExecutionPolicy Bypass -File $ExportScript -RepoPath $workRepo -OutputZip $outputZip -CarryOverZip $carryOverZip -UpstreamRef 'origin/main' -SkipBuild 2>&1
        $scriptExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    Assert-True ($scriptExit -eq 0) "export-patch.ps1 exited with $scriptExit. Output:`n$($scriptOut | Out-String)"
    Assert-True (Test-Path $outputZip) "Expected output zip at $outputZip"

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $tarEntriesRaw = & tar -tf $outputZip 2>&1
        $tarExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    Assert-True ($tarExit -eq 0) "tar -tf failed with exit code $tarExit"

    $entries = @($tarEntriesRaw | ForEach-Object { $_.ToString().Trim().Replace('\', '/').TrimEnd('/') } | Where-Object { $_ })

    # (a) Expected files with full paths
    $expected = @(
        'app/Custom/Feature.php',
        'resources/js/custom.js',
        'public/build/manifest.json',
        'custom-patch-info.txt'
    )
    foreach ($item in $expected) {
        Assert-True ($entries -contains $item) "Expected '$item' in archive. Actual entries: $($entries -join ', ')"
    }

    # (b) Excluded files must NOT be in archive
    $excluded = @(
        '.env',
        'storage/logs/laravel.log',
        'database/test.sqlite',
        'docs/plans/test.md'
    )
    foreach ($item in $excluded) {
        Assert-True (-not ($entries -contains $item)) "Did NOT expect '$item' in archive, but found it."
    }

    # Verify temporary custom-patch-info.txt was cleaned up from repo
    Assert-True (-not (Test-Path (Join-Path $workRepo 'custom-patch-info.txt'))) 'Temporary custom-patch-info.txt should be removed from repo.'

    # (c) Carry-over bundle verification
    Assert-True (Test-Path $carryOverZip) "Expected carry-over zip at $carryOverZip"
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $carryEntriesRaw = & tar -tf $carryOverZip 2>&1
        $carryTarExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    Assert-True ($carryTarExit -eq 0) "tar -tf carryOverZip failed with exit code $carryTarExit"
    $carryEntries = @($carryEntriesRaw | ForEach-Object { $_.ToString().Trim().Replace('\', '/').TrimEnd('/') } | Where-Object { $_ })
    $expectedCarry = @(
        'apply-custom.bat',
        'restore-custom.ps1',
        'lib/Common.ps1',
        'erapor-custom-patch.zip',
        'vendor.zip'
    )
    foreach ($item in $expectedCarry) {
        Assert-True ($carryEntries -contains $item) "Expected '$item' in carry-over bundle. Actual entries: $($carryEntries -join ', ')"
    }

    Write-Host '[PASS] Test-ExportPatch.ps1 passed all assertions.'
    exit 0
}
finally {
    if (Test-Path $tempRoot) {
        Remove-Item -Path $tempRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
}
