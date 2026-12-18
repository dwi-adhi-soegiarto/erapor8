$ErrorActionPreference = 'Stop'

$RepoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$RestoreScript = Join-Path $RepoRoot 'scripts\restore-custom.ps1'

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

$tempRoot = Join-Path $env:TEMP ('erapor_test_restore_' + [guid]::NewGuid().ToString('N'))

try {
    New-Item -ItemType Directory -Path $tempRoot -Force | Out-Null

    Assert-True (Test-Path $RestoreScript) "restore-custom.ps1 not found at $RestoreScript"

    # =========================================================================
    # (a) Git Mode (simulated .exe reinstall)
    # =========================================================================
    $bareOrigin = Join-Path $tempRoot 'origin.git'
    $bareFork = Join-Path $tempRoot 'fork_pribadi.git'
    $seedRepo = Join-Path $tempRoot 'seed'
    $targetGit = Join-Path $tempRoot 'target_git'
    $backupGit = Join-Path $tempRoot 'backup_git'

    Invoke-Git @('init', '--bare', $bareOrigin) | Out-Null
    Invoke-Git @('--git-dir', $bareOrigin, 'symbolic-ref', 'HEAD', 'refs/heads/main') | Out-Null

    Invoke-Git @('init', '--bare', $bareFork) | Out-Null
    Invoke-Git @('--git-dir', $bareFork, 'symbolic-ref', 'HEAD', 'refs/heads/lokal/erapor-sekolah') | Out-Null

    Invoke-Git @('clone', $bareOrigin, $seedRepo) | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.name', 'Test User') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.email', 'test@example.com') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'checkout', '-b', 'main') | Out-Null

    'upstream base' | Set-Content -Path (Join-Path $seedRepo 'README.md') -Encoding UTF8
    Invoke-Git @('-C', $seedRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'commit', '-m', 'chore: initial upstream') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'push', '-u', 'origin', 'main') | Out-Null

    Invoke-Git @('-C', $seedRepo, 'checkout', '-b', 'lokal/erapor-sekolah') | Out-Null
    $seedCustomDir = Join-Path $seedRepo 'app\Custom'
    New-Item -ItemType Directory -Path $seedCustomDir -Force | Out-Null
    'fork-custom-version' | Set-Content -Path (Join-Path $seedCustomDir 'Feature.php') -Encoding UTF8
    Invoke-Git @('-C', $seedRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'commit', '-m', 'feat: custom feature on fork') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'remote', 'add', 'fork_pribadi', $bareFork) | Out-Null
    Invoke-Git @('-C', $seedRepo, 'push', '-u', 'fork_pribadi', 'lokal/erapor-sekolah') | Out-Null

    # Prepare target folder with NO .git, .env, and conflicting untracked file
    New-Item -ItemType Directory -Path (Join-Path $targetGit 'app\Custom') -Force | Out-Null
    'APP_KEY=local-secret' | Set-Content -Path (Join-Path $targetGit '.env') -Encoding UTF8
    'installer-version' | Set-Content -Path (Join-Path $targetGit 'app\Custom\Feature.php') -Encoding UTF8

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $gitOut = & powershell -NoProfile -ExecutionPolicy Bypass -File $RestoreScript `
            -RepoPath $targetGit `
            -ForkUrl $bareFork `
            -OriginUrl $bareOrigin `
            -BackupRoot $backupGit `
            -SkipArtisan `
            -SkipBuild 2>&1
        $gitExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    Assert-True ($gitExit -eq 0) "Git mode restore-custom.ps1 exited with $gitExit. Output:`n$($gitOut | Out-String)"

    $envContentGit = (Get-Content -Path (Join-Path $targetGit '.env') -Raw).Trim()
    Assert-True ($envContentGit -eq 'APP_KEY=local-secret') "Git mode: .env was altered! Got: '$envContentGit'"

    $restoredFeature = (Get-Content -Path (Join-Path $targetGit 'app\Custom\Feature.php') -Raw).Trim()
    Assert-True ($restoredFeature -eq 'fork-custom-version') "Git mode: app/Custom/Feature.php did not match lokal/erapor-sekolah. Got: '$restoredFeature'"

    $backupFolders = @(Get-ChildItem -Path $backupGit -Directory -Filter 'backup_*')
    Assert-True ($backupFolders.Count -ge 1) "Git mode: expected backup_* directory under $backupGit"
    $backedUpFeature = Join-Path $backupFolders[0].FullName 'app\Custom\Feature.php'
    Assert-True (Test-Path $backedUpFeature) "Git mode: expected conflicting file backed up at $backedUpFeature"
    $backedUpContent = (Get-Content -Path $backedUpFeature -Raw).Trim()
    Assert-True ($backedUpContent -eq 'installer-version') "Git mode: backed up Feature.php content mismatch. Got: '$backedUpContent'"

    # =========================================================================
    # (b) Offline -PatchZip + -VendorZip + DeletedFiles Mode
    # =========================================================================
    $patchSrc = Join-Path $tempRoot 'patch_src'
    $zipPath = Join-Path $tempRoot 'erapor-custom-patch.zip'
    $vendorSrc = Join-Path $tempRoot 'vendor_src'
    $vendorZipPath = Join-Path $tempRoot 'vendor.zip'
    $targetOffline = Join-Path $tempRoot 'target_offline'
    $backupOffline = Join-Path $tempRoot 'backup_offline'

    New-Item -ItemType Directory -Path (Join-Path $patchSrc 'app\Custom') -Force | Out-Null
    New-Item -ItemType Directory -Path (Join-Path $patchSrc 'public\build') -Force | Out-Null
    'offline-patch-feature' | Set-Content -Path (Join-Path $patchSrc 'app\Custom\Feature.php') -Encoding UTF8
    '{"offline":true}' | Set-Content -Path (Join-Path $patchSrc 'public\build\manifest.json') -Encoding UTF8
    'APP_KEY=should-not-overwrite' | Set-Content -Path (Join-Path $patchSrc '.env') -Encoding UTF8
    @(
        'Commit: deadbeef',
        'Timestamp: 2026-12-18T09:00:00+07:00',
        'UpstreamRef: origin/main',
        'DeletedFiles (1):',
        '  app/Obsolete.php'
    ) | Set-Content -Path (Join-Path $patchSrc 'custom-patch-info.txt') -Encoding UTF8

    New-Item -ItemType Directory -Path (Join-Path $vendorSrc 'vendor\laravel\socialite') -Force | Out-Null
    '<?php // socialite' | Set-Content -Path (Join-Path $vendorSrc 'vendor\laravel\socialite\Socialite.php') -Encoding UTF8

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $tarOut = & tar -a -c -f $zipPath -C $patchSrc 'app/Custom/Feature.php' 'public/build/manifest.json' '.env' 'custom-patch-info.txt' 2>&1
        $tarExit = $LASTEXITCODE
        $vendorTarOut = & tar -a -c -f $vendorZipPath -C $vendorSrc 'vendor' 2>&1
        $vendorTarExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    Assert-True ($tarExit -eq 0) "Failed to create test patch zip: $($tarOut | Out-String)"
    Assert-True ($vendorTarExit -eq 0) "Failed to create test vendor zip: $($vendorTarOut | Out-String)"

    New-Item -ItemType Directory -Path (Join-Path $targetOffline 'app') -Force | Out-Null
    'APP_KEY=local-secret' | Set-Content -Path (Join-Path $targetOffline '.env') -Encoding UTF8
    '<?php // obsolete' | Set-Content -Path (Join-Path $targetOffline 'app\Obsolete.php') -Encoding UTF8

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $offlineOut = & powershell -NoProfile -ExecutionPolicy Bypass -File $RestoreScript `
            -RepoPath $targetOffline `
            -PatchZip $zipPath `
            -VendorZip $vendorZipPath `
            -OfflinePatchOnly `
            -BackupRoot $backupOffline `
            -SkipArtisan 2>&1
        $offlineExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    Assert-True ($offlineExit -eq 0) "Offline mode restore-custom.ps1 exited with $offlineExit. Output:`n$($offlineOut | Out-String)"

    $envContentOffline = (Get-Content -Path (Join-Path $targetOffline '.env') -Raw).Trim()
    Assert-True ($envContentOffline -eq 'APP_KEY=local-secret') "Offline mode: .env was altered! Got: '$envContentOffline'"

    $offlineFeaturePath = Join-Path $targetOffline 'app\Custom\Feature.php'
    Assert-True (Test-Path $offlineFeaturePath) "Offline mode: app/Custom/Feature.php not restored"
    $offlineFeature = (Get-Content -Path $offlineFeaturePath -Raw).Trim()
    Assert-True ($offlineFeature -eq 'offline-patch-feature') "Offline mode: app/Custom/Feature.php content mismatch. Got: '$offlineFeature'"

    $offlineManifestPath = Join-Path $targetOffline 'public\build\manifest.json'
    Assert-True (Test-Path $offlineManifestPath) "Offline mode: public/build/manifest.json not restored"
    $offlineManifest = (Get-Content -Path $offlineManifestPath -Raw).Trim()
    Assert-True ($offlineManifest -eq '{"offline":true}') "Offline mode: public/build/manifest.json content mismatch. Got: '$offlineManifest'"

    $obsoletePath = Join-Path $targetOffline 'app\Obsolete.php'
    Assert-True (-not (Test-Path $obsoletePath)) "Offline mode: DeletedFiles entry app/Obsolete.php should have been removed"

    $vendorSocialitePath = Join-Path $targetOffline 'vendor\laravel\socialite\Socialite.php'
    Assert-True (Test-Path $vendorSocialitePath) "Offline mode: vendor/laravel/socialite/Socialite.php was not extracted from VendorZip"

    Write-Host 'PASS: All restore-custom tests passed.'
    exit 0
}
finally {
    if (Test-Path $tempRoot) {
        Remove-Item -Path $tempRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
}
