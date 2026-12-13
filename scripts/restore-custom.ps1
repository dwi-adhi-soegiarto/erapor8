param(
    [string]$RepoPath = 'C:\eRaporSMK\dataweb',
    [string]$ForkUrl = 'https://github.com/dwi-adhi-soegiarto/erapor8.git',
    [string]$OriginUrl = 'https://github.com/eraporsmk/erapor8.git',
    [string]$TargetBranch = 'lokal/erapor-sekolah',
    [string]$PatchZip = '',
    [switch]$OfflinePatchOnly,
    [string]$BackupRoot = 'C:\eRaporSMK\custom-tools',
    [switch]$SkipBuild,
    [switch]$SkipArtisan
)

$ErrorActionPreference = 'Stop'

. (Join-Path $PSScriptRoot 'lib\Common.ps1')

function Invoke-GitCapture {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Repo,
        [Parameter(Mandatory = $true)]
        [string[]]$GitArgs,
        [switch]$AllowFailure
    )

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & git -C $Repo @GitArgs 2>&1
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    if (-not $AllowFailure -and $code -ne 0) {
        $details = ($output | Out-String).Trim()
        throw "git -C $Repo $($GitArgs -join ' ') failed with exit code ${code}: $details"
    }

    return [pscustomobject]@{
        ExitCode = $code
        Output   = $output
    }
}

function Ensure-GitRemote {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Repo,
        [Parameter(Mandatory = $true)]
        [string]$Name,
        [Parameter(Mandatory = $true)]
        [string]$Url
    )

    $res = Invoke-GitCapture -Repo $Repo -GitArgs @('remote', 'get-url', $Name) -AllowFailure
    if ($res.ExitCode -eq 0) {
        $currentUrl = ($res.Output | Out-String).Trim()
        if ($currentUrl -ne $Url) {
            Invoke-GitCapture -Repo $Repo -GitArgs @('remote', 'set-url', $Name, $Url) | Out-Null
        }
    }
    else {
        Invoke-GitCapture -Repo $Repo -GitArgs @('remote', 'add', $Name, $Url) | Out-Null
    }
}

function Ensure-SafeDirectory {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Repo
    )

    $normalized = $Repo -replace '\\', '/'
    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $existing = & git config --global --get-all safe.directory 2>$null
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    $alreadyPresent = $false
    if ($code -eq 0 -and $existing) {
        foreach ($item in $existing) {
            if ($item.ToString().Trim() -eq $normalized) {
                $alreadyPresent = $true
                break
            }
        }
    }

    if (-not $alreadyPresent) {
        $prevEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            & git config --global --add safe.directory $normalized 2>&1 | Out-Null
        }
        finally {
            $ErrorActionPreference = $prevEap
        }
    }
}

try {
    if (-not (Test-Path $RepoPath)) {
        New-Item -ItemType Directory -Path $RepoPath -Force | Out-Null
    }

    $timestamp = Get-Date -Format 'yyyyMMdd_HHmmss_fff'
    $backupDir = Join-Path $BackupRoot ("backup_$timestamp")

    # Always back up .env first if present
    $envPath = Join-Path $RepoPath '.env'
    if (Test-Path -LiteralPath $envPath) {
        if (-not (Test-Path -LiteralPath $backupDir)) {
            New-Item -ItemType Directory -Path $backupDir -Force | Out-Null
        }
        Copy-Item -LiteralPath $envPath -Destination (Join-Path $backupDir '.env.bak') -Force
        Write-Host "[INFO] Backed up .env to $(Join-Path $backupDir '.env.bak')"
    }

    if ($OfflinePatchOnly) {
        if ([string]::IsNullOrWhiteSpace($PatchZip) -or -not (Test-Path -LiteralPath $PatchZip)) {
            Write-Host "[ERROR] -OfflinePatchOnly requires a valid -PatchZip path. Got: '$PatchZip'"
            exit 1
        }

        Write-Host "[INFO] Extracting offline patch from $PatchZip to $RepoPath..."
        $prevEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            & tar -xf $PatchZip -C $RepoPath --exclude='.env*' --exclude='storage/*' --exclude='*.sqlite' --exclude='.git*'
            $tarCode = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $prevEap
        }

        if ($tarCode -ne 0) {
            Write-Host "[ERROR] tar extraction failed with exit code $tarCode"
            exit 1
        }
    }
    else {
        # Git Mode
        Ensure-SafeDirectory -Repo $RepoPath

        $gitDir = Join-Path $RepoPath '.git'
        if (-not (Test-Path -LiteralPath $gitDir)) {
            Write-Host "[INFO] Initializing Git repository in $RepoPath..."
            Invoke-GitCapture -Repo $RepoPath -GitArgs @('init') | Out-Null
        }

        Ensure-GitRemote -Repo $RepoPath -Name 'fork_pribadi' -Url $ForkUrl
        if (-not [string]::IsNullOrWhiteSpace($OriginUrl)) {
            Ensure-GitRemote -Repo $RepoPath -Name 'origin' -Url $OriginUrl
        }

        Write-Host "[INFO] Fetching fork_pribadi..."
        Invoke-GitCapture -Repo $RepoPath -GitArgs @('fetch', 'fork_pribadi') | Out-Null

        if (-not [string]::IsNullOrWhiteSpace($OriginUrl)) {
            Write-Host "[INFO] Fetching origin..."
            $originFetch = Invoke-GitCapture -Repo $RepoPath -GitArgs @('fetch', 'origin') -AllowFailure
            if ($originFetch.ExitCode -ne 0) {
                Write-Host "[WARNING] Failed to fetch origin (continuing with fork_pribadi): $(($originFetch.Output | Out-String).Trim())"
            }
        }

        $remoteRef = "fork_pribadi/$TargetBranch"
        $treeOutput = (Invoke-GitCapture -Repo $RepoPath -GitArgs @('ls-tree', '-r', '--name-only', $remoteRef)).Output
        $trackedOutput = (Invoke-GitCapture -Repo $RepoPath -GitArgs @('ls-files')).Output

        $trackedSet = New-Object System.Collections.Generic.HashSet[string]([System.StringComparer]::OrdinalIgnoreCase)
        foreach ($line in $trackedOutput) {
            $rel = $line.ToString().Trim().Replace('\', '/')
            if (-not [string]::IsNullOrEmpty($rel)) {
                [void]$trackedSet.Add($rel)
            }
        }

        foreach ($line in $treeOutput) {
            $rel = $line.ToString().Trim().Replace('\', '/')
            if ([string]::IsNullOrEmpty($rel)) {
                continue
            }
            if ($rel -match '^\.env' -or $rel -match '^storage/' -or $rel -match '\.sqlite$') {
                continue
            }
            if ($trackedSet.Contains($rel)) {
                continue
            }

            $diskPath = Join-Path $RepoPath ($rel.Replace('/', '\'))
            if (Test-Path -LiteralPath $diskPath -PathType Leaf) {
                $backupTarget = Join-Path $backupDir ($rel.Replace('/', '\'))
                $backupTargetDir = Split-Path -Parent $backupTarget
                if (-not (Test-Path -LiteralPath $backupTargetDir)) {
                    New-Item -ItemType Directory -Path $backupTargetDir -Force | Out-Null
                }
                Move-Item -LiteralPath $diskPath -Destination $backupTarget -Force
                Write-Host "[INFO] Backed up conflicting untracked file: $rel -> $backupTarget"
            }
        }

        Write-Host "[INFO] Checking out $TargetBranch from $remoteRef..."
        Invoke-GitCapture -Repo $RepoPath -GitArgs @('checkout', '-B', $TargetBranch, $remoteRef) | Out-Null

        if (-not $SkipBuild) {
            $npmCmd = Get-Command npm -ErrorAction SilentlyContinue
            if ($npmCmd) {
                $composerCmd = Get-Command composer -ErrorAction SilentlyContinue
                if ($composerCmd) {
                    Write-Host '[INFO] Running composer install --no-dev --optimize-autoloader...'
                    Invoke-CheckedCommand -FilePath 'composer' -ArgumentList @('install', '--no-dev', '--optimize-autoloader') -WorkingDirectory $RepoPath
                }
                Write-Host '[INFO] Running npm run build...'
                Invoke-CheckedCommand -FilePath 'npm' -ArgumentList @('run', 'build') -WorkingDirectory $RepoPath
            }
            elseif (-not [string]::IsNullOrWhiteSpace($PatchZip) -and (Test-Path -LiteralPath $PatchZip)) {
                Write-Host "[INFO] npm not found; extracting public/build from $PatchZip..."
                $prevEap = $ErrorActionPreference
                $ErrorActionPreference = 'Continue'
                try {
                    & tar -xf $PatchZip -C $RepoPath 'public/build'
                    $tarBuildCode = $LASTEXITCODE
                }
                finally {
                    $ErrorActionPreference = $prevEap
                }
                if ($tarBuildCode -ne 0) {
                    Write-Host "[WARNING] Failed to extract public/build from $PatchZip (exit code $tarBuildCode)."
                }
            }
            else {
                Write-Host '[WARNING] npm not found and -PatchZip not provided; skipping frontend build. Provide -PatchZip or run "npm run build" manually.'
            }
        }
    }

    if (-not $SkipArtisan) {
        $phpBin = Resolve-PhpBinary
        Write-Host '[INFO] Running artisan app:update...'
        Invoke-CheckedCommand -FilePath $phpBin -ArgumentList @('artisan', 'app:update') -WorkingDirectory $RepoPath
    }

    Write-Host '[INFO] Restore completed successfully.'
    exit 0
}
catch {
    Write-Host "[ERROR] $($_.Exception.Message)"
    exit 1
}
