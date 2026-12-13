$ErrorActionPreference = 'Stop'

$RepoRoot = Split-Path -Parent (Split-Path -Parent $PSScriptRoot)
$SyncScript = Join-Path $RepoRoot 'scripts\sync-upstream.ps1'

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

function New-TestEnvironment {
    param(
        [Parameter(Mandatory = $true)]
        [string]$BaseDir
    )

    $bareOrigin = Join-Path $BaseDir 'origin.git'
    $bareFork = Join-Path $BaseDir 'fork_pribadi.git'
    $seedRepo = Join-Path $BaseDir 'seed'
    $workRepo = Join-Path $BaseDir 'work'

    New-Item -ItemType Directory -Path $BaseDir -Force | Out-Null
    Invoke-Git @('init', '--bare', $bareOrigin) | Out-Null
    Invoke-Git @('--git-dir', $bareOrigin, 'symbolic-ref', 'HEAD', 'refs/heads/main') | Out-Null
    Invoke-Git @('init', '--bare', $bareFork) | Out-Null
    Invoke-Git @('--git-dir', $bareFork, 'symbolic-ref', 'HEAD', 'refs/heads/main') | Out-Null

    Invoke-Git @('clone', $bareOrigin, $seedRepo) | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.name', 'Test User') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'config', 'user.email', 'test@example.com') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'checkout', '-b', 'main') | Out-Null

    $versionDir = Join-Path $seedRepo 'app\Console\Commands'
    New-Item -ItemType Directory -Path $versionDir -Force | Out-Null
    @'
<?php
namespace App\Console\Commands;
class Version {
    private function prosesUpdate() {
        return 1;
    }
}
'@ | Set-Content -Path (Join-Path $versionDir 'Version.php') -Encoding UTF8

    'initial' | Set-Content -Path (Join-Path $seedRepo 'conflict.txt') -Encoding UTF8
    Invoke-Git @('-C', $seedRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'commit', '-m', 'chore: initial upstream') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'push', '-u', 'origin', 'main') | Out-Null
    Invoke-Git @('-C', $seedRepo, 'remote', 'add', 'fork_pribadi', $bareFork) | Out-Null
    Invoke-Git @('-C', $seedRepo, 'push', 'fork_pribadi', 'main') | Out-Null

    Invoke-Git @('clone', $bareOrigin, $workRepo) | Out-Null
    Invoke-Git @('-C', $workRepo, 'config', 'user.name', 'Test User') | Out-Null
    Invoke-Git @('-C', $workRepo, 'config', 'user.email', 'test@example.com') | Out-Null
    Invoke-Git @('-C', $workRepo, 'remote', 'add', 'fork_pribadi', $bareFork) | Out-Null
    Invoke-Git @('-C', $workRepo, 'checkout', '-b', 'lokal/erapor-sekolah') | Out-Null

    $customDir = Join-Path $workRepo 'app\Custom'
    New-Item -ItemType Directory -Path $customDir -Force | Out-Null
    '<?php // custom feature' | Set-Content -Path (Join-Path $customDir 'Feature.php') -Encoding UTF8
    Invoke-Git @('-C', $workRepo, 'add', '-A') | Out-Null
    Invoke-Git @('-C', $workRepo, 'commit', '-m', 'feat: add custom feature') | Out-Null
    Invoke-Git @('-C', $workRepo, 'push', '-u', 'fork_pribadi', 'lokal/erapor-sekolah') | Out-Null

    return @{
        BareOrigin = $bareOrigin
        BareFork   = $bareFork
        SeedRepo   = $seedRepo
        WorkRepo   = $workRepo
    }
}

function Invoke-SyncScript {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoPath
    )
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $raw = & powershell -NoProfile -ExecutionPolicy Bypass -File $SyncScript -RepoPath $RepoPath -SkipBuild 2>&1
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    return @{
        ExitCode = $code
        Output   = ($raw | Out-String)
    }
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

$tempRoot = Join-Path $env:TEMP ('erapor_test_sync_' + [guid]::NewGuid().ToString('N'))

try {
    if (-not (Test-Path $SyncScript)) {
        throw "Script not found: $SyncScript"
    }

    # (a) Dirty working tree causes sync-upstream.ps1 to exit non-zero without merging
    $envA = New-TestEnvironment -BaseDir (Join-Path $tempRoot 'case_a')
    'upstream a' | Set-Content -Path (Join-Path $envA.SeedRepo 'upstream-a.txt') -Encoding UTF8
    Invoke-Git @('-C', $envA.SeedRepo, 'add', 'upstream-a.txt') | Out-Null
    Invoke-Git @('-C', $envA.SeedRepo, 'commit', '-m', 'feat: upstream a') | Out-Null
    Invoke-Git @('-C', $envA.SeedRepo, 'push', 'origin', 'main') | Out-Null

    'dirty' | Set-Content -Path (Join-Path $envA.WorkRepo 'dirty.txt') -Encoding UTF8
    $resA = Invoke-SyncScript -RepoPath $envA.WorkRepo
    Assert-True ($resA.ExitCode -ne 0) "Test (a): expected non-zero exit code for dirty working tree, got $($resA.ExitCode)"
    Assert-True (-not (Test-Path (Join-Path $envA.WorkRepo 'upstream-a.txt'))) 'Test (a): upstream-a.txt should not be merged when working tree is dirty'
    Write-Host 'PASS (a): Dirty working tree blocked merge'

    # (b) Clean lokal/erapor-sekolah merges new origin/main commit and pushes to fork_pribadi while keeping custom commits intact
    $envB = New-TestEnvironment -BaseDir (Join-Path $tempRoot 'case_b')
    'upstream b' | Set-Content -Path (Join-Path $envB.SeedRepo 'upstream-b.txt') -Encoding UTF8
    Invoke-Git @('-C', $envB.SeedRepo, 'add', 'upstream-b.txt') | Out-Null
    Invoke-Git @('-C', $envB.SeedRepo, 'commit', '-m', 'feat: upstream b') | Out-Null
    Invoke-Git @('-C', $envB.SeedRepo, 'push', 'origin', 'main') | Out-Null

    $resB = Invoke-SyncScript -RepoPath $envB.WorkRepo
    Assert-True ($resB.ExitCode -eq 0) "Test (b): expected exit code 0, got $($resB.ExitCode). Output: $($resB.Output)"
    Assert-True (Test-Path (Join-Path $envB.WorkRepo 'upstream-b.txt')) 'Test (b): upstream-b.txt missing after merge'
    Assert-True (Test-Path (Join-Path $envB.WorkRepo 'app\Custom\Feature.php')) 'Test (b): custom Feature.php missing after merge'
    $workHeadB = Invoke-Git @('-C', $envB.WorkRepo, 'rev-parse', 'HEAD')
    $forkHeadB = Invoke-Git @('--git-dir', $envB.BareFork, 'rev-parse', 'refs/heads/lokal/erapor-sekolah')
    Assert-True ($workHeadB -eq $forkHeadB) "Test (b): fork_pribadi HEAD ($forkHeadB) does not match work HEAD ($workHeadB)"
    Write-Host 'PASS (b): Clean merge and push preserved custom commit'

    # (c) origin/main introduces active exec("git pull origin main"); in Version.php -> exit 2 with [WARNING] before pushing
    $envC = New-TestEnvironment -BaseDir (Join-Path $tempRoot 'case_c')
    $forkHeadCBefore = Invoke-Git @('--git-dir', $envC.BareFork, 'rev-parse', 'refs/heads/lokal/erapor-sekolah')
    @'
<?php
namespace App\Console\Commands;
class Version {
    private function prosesUpdate() {
        exec("git pull origin main");
    }
}
'@ | Set-Content -Path (Join-Path $envC.SeedRepo 'app\Console\Commands\Version.php') -Encoding UTF8
    Invoke-Git @('-C', $envC.SeedRepo, 'add', 'app/Console/Commands/Version.php') | Out-Null
    Invoke-Git @('-C', $envC.SeedRepo, 'commit', '-m', 'chore: upstream reintroduces git pull') | Out-Null
    Invoke-Git @('-C', $envC.SeedRepo, 'push', 'origin', 'main') | Out-Null

    $resC = Invoke-SyncScript -RepoPath $envC.WorkRepo
    Assert-True ($resC.ExitCode -eq 2) "Test (c): expected exit code 2, got $($resC.ExitCode). Output: $($resC.Output)"
    Assert-True ($resC.Output -match '\[WARNING\]') "Test (c): expected [WARNING] in output, got: $($resC.Output)"
    $forkHeadCAfter = Invoke-Git @('--git-dir', $envC.BareFork, 'rev-parse', 'refs/heads/lokal/erapor-sekolah')
    Assert-True ($forkHeadCAfter -eq $forkHeadCBefore) 'Test (c): fork_pribadi should not be pushed when Version.php guard triggers'
    Write-Host 'PASS (c): Version.php post-merge guard exited 2 with warning before push'

    # (d) Merge conflict stops cleanly with exit code 1 without pushing
    $envD = New-TestEnvironment -BaseDir (Join-Path $tempRoot 'case_d')
    'custom conflict line' | Set-Content -Path (Join-Path $envD.WorkRepo 'conflict.txt') -Encoding UTF8
    Invoke-Git @('-C', $envD.WorkRepo, 'add', 'conflict.txt') | Out-Null
    Invoke-Git @('-C', $envD.WorkRepo, 'commit', '-m', 'feat: custom conflict change') | Out-Null
    Invoke-Git @('-C', $envD.WorkRepo, 'push', 'fork_pribadi', 'lokal/erapor-sekolah') | Out-Null
    $forkHeadDBefore = Invoke-Git @('--git-dir', $envD.BareFork, 'rev-parse', 'refs/heads/lokal/erapor-sekolah')

    'upstream conflict line' | Set-Content -Path (Join-Path $envD.SeedRepo 'conflict.txt') -Encoding UTF8
    Invoke-Git @('-C', $envD.SeedRepo, 'add', 'conflict.txt') | Out-Null
    Invoke-Git @('-C', $envD.SeedRepo, 'commit', '-m', 'feat: upstream conflict change') | Out-Null
    Invoke-Git @('-C', $envD.SeedRepo, 'push', 'origin', 'main') | Out-Null

    $resD = Invoke-SyncScript -RepoPath $envD.WorkRepo
    Assert-True ($resD.ExitCode -eq 1) "Test (d): expected exit code 1 on merge conflict, got $($resD.ExitCode). Output: $($resD.Output)"
    Assert-True ($resD.Output -match 'conflict\.txt') "Test (d): expected conflicted file conflict.txt in output, got: $($resD.Output)"
    $forkHeadDAfter = Invoke-Git @('--git-dir', $envD.BareFork, 'rev-parse', 'refs/heads/lokal/erapor-sekolah')
    Assert-True ($forkHeadDAfter -eq $forkHeadDBefore) 'Test (d): fork_pribadi should not be pushed on merge conflict'
    Write-Host 'PASS (d): Merge conflict stopped cleanly with exit code 1 without pushing'

    Write-Host 'PASS: All sync-upstream tests passed.'
    exit 0
}
finally {
    if (Test-Path $tempRoot) {
        Remove-Item -Path $tempRoot -Recurse -Force -ErrorAction SilentlyContinue
    }
}
