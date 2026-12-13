param(
    [string]$RepoPath = 'C:\eRaporSMK\dataweb',
    [string]$TargetBranch = 'lokal/erapor-sekolah',
    [string]$UpstreamRemote = 'origin',
    [string]$ForkRemote = 'fork_pribadi',
    [switch]$SkipBuild,
    [switch]$SkipPush
)

$ErrorActionPreference = 'Stop'

. (Join-Path $PSScriptRoot 'lib\Common.ps1')

try {
    if (-not (Test-Path $RepoPath)) {
        Write-Host "[ERROR] Repository path not found: $RepoPath"
        exit 1
    }

    if (-not (Test-GitWorkingTreeClean -RepoPath $RepoPath)) {
        Write-Host "[ERROR] Working tree is dirty in $RepoPath. Commit or stash changes before syncing."
        exit 1
    }

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $currentBranch = (& git -C $RepoPath rev-parse --abbrev-ref HEAD 2>&1 | Out-String).Trim()
        $branchExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    if ($branchExit -ne 0 -or $currentBranch -ne $TargetBranch) {
        Write-Host "[ERROR] Active branch is '$currentBranch', expected '$TargetBranch'."
        exit 1
    }

    Invoke-CheckedCommand -FilePath 'git' -ArgumentList @('-C', $RepoPath, 'fetch', $UpstreamRemote)
    Invoke-CheckedCommand -FilePath 'git' -ArgumentList @('-C', $RepoPath, 'fetch', $ForkRemote)

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $preMergeHead = (& git -C $RepoPath rev-parse HEAD 2>&1 | Out-String).Trim()
        $headExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    if ($headExit -ne 0) {
        Write-Host '[ERROR] Failed to resolve current HEAD.'
        exit 1
    }

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        & git -C $RepoPath merge "$UpstreamRemote/main" --no-edit
        $mergeExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    if ($mergeExit -ne 0) {
        $prevEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            $conflicts = @(& git -C $RepoPath diff --name-only --diff-filter=U)
        }
        finally {
            $ErrorActionPreference = $prevEap
        }
        Write-Host '[ERROR] Merge conflict detected. Resolve conflicts manually before continuing.'
        if ($conflicts.Count -gt 0) {
            Write-Host 'Conflicted files:'
            foreach ($file in $conflicts) {
                Write-Host "  $file"
            }
        }
        exit 1
    }

    if (-not (Test-VersionPhpSafe -RepoPath $RepoPath)) {
        Write-Host '[WARNING] Unsafe exec("git pull/stash/clean") detected in app/Console/Commands/Version.php after merge. Aborting before build/push.'
        exit 2
    }

    if (-not $SkipBuild) {
        $prevEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            $changedFiles = @(& git -C $RepoPath diff --name-only $preMergeHead HEAD)
        }
        finally {
            $ErrorActionPreference = $prevEap
        }

        if ((Get-Command composer -ErrorAction SilentlyContinue) -and ($changedFiles -contains 'composer.lock')) {
            Invoke-CheckedCommand -FilePath 'composer' -ArgumentList @('install', '--no-dev', '--optimize-autoloader') -WorkingDirectory $RepoPath
        }

        $frontendChanged = $changedFiles | Where-Object { $_ -eq 'package.json' -or $_ -like 'resources/*' }
        if ((Get-Command npm -ErrorAction SilentlyContinue) -and $frontendChanged) {
            Invoke-CheckedCommand -FilePath 'npm' -ArgumentList @('run', 'build') -WorkingDirectory $RepoPath
        }

        $php = Resolve-PhpBinary
        Write-Host "[INFO] Membuat backup database sebelum app:update..."
        Invoke-CheckedCommand -FilePath $php -ArgumentList @('artisan', 'backup:run', '--only-db', '--disable-notifications') -WorkingDirectory $RepoPath
        Invoke-CheckedCommand -FilePath $php -ArgumentList @('artisan', 'app:update') -WorkingDirectory $RepoPath
    }

    if (-not $SkipPush) {
        Invoke-CheckedCommand -FilePath 'git' -ArgumentList @('-C', $RepoPath, 'push', $ForkRemote, $TargetBranch)
    }

    Write-Host "Successfully synced $TargetBranch with $UpstreamRemote/main."
    exit 0
}
catch {
    Write-Host "[ERROR] $_"
    exit 1
}
