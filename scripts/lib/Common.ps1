function Resolve-PhpBinary {
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd -and $cmd.Source) {
        return $cmd.Source
    }

    $fallback = 'C:\eRaporSMK\php\php.exe'
    if (Test-Path $fallback) {
        return $fallback
    }

    throw 'PHP binary not found in PATH or C:\eRaporSMK\php\php.exe.'
}

function Test-GitWorkingTreeClean {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoPath
    )

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $output = & git -C $RepoPath status --porcelain 2>&1
        $code = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }
    if ($code -ne 0) {
        $details = ($output | Out-String).Trim()
        throw "git status failed in ${RepoPath}: $details"
    }

    $text = ($output | Out-String).Trim()
    return [string]::IsNullOrEmpty($text)
}

function Test-VersionPhpSafe {
    param(
        [Parameter(Mandatory = $true)]
        [string]$RepoPath
    )

    $versionPath = Join-Path $RepoPath 'app\Console\Commands\Version.php'
    if (-not (Test-Path $versionPath)) {
        return $true
    }

    $lines = Get-Content -Path $versionPath -ErrorAction Stop
    foreach ($line in $lines) {
        $trimmed = $line.TrimStart()
        if ($trimmed.StartsWith('//') -or $trimmed.StartsWith('*') -or $trimmed.StartsWith('/*') -or $trimmed.StartsWith('#')) {
            continue
        }
        if ($trimmed -imatch 'exec\s*\(\s*[''"]git\s+(pull|stash|clean)\b') {
            return $false
        }
    }

    return $true
}

function Invoke-CheckedCommand {
    param(
        [Parameter(Mandatory = $true)]
        [string]$FilePath,
        [string[]]$ArgumentList = @(),
        [string]$WorkingDirectory = ''
    )

    $null = Get-Command $FilePath -ErrorAction Stop

    if ($WorkingDirectory) {
        Push-Location $WorkingDirectory
    }

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        & $FilePath @ArgumentList
        if ($LASTEXITCODE -ne 0) {
            throw "Command '$FilePath $($ArgumentList -join ' ')' failed with exit code $LASTEXITCODE."
        }
    }
    finally {
        $ErrorActionPreference = $prevEap
        if ($WorkingDirectory) {
            Pop-Location
        }
    }
}
