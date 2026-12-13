param(
    [string]$RepoPath = 'C:\eRaporSMK\dataweb',
    [string]$OutputZip = 'C:\eRaporSMK\custom-tools\erapor-custom-patch.zip',
    [string]$UpstreamRef = 'origin/main',
    [switch]$SkipBuild,
    [switch]$AllowDirty
)

$ErrorActionPreference = 'Stop'

. (Join-Path $PSScriptRoot 'lib\Common.ps1')

function Invoke-GitCapture {
    param(
        [Parameter(Mandatory = $true)]
        [string]$Repo,
        [Parameter(Mandatory = $true)]
        [string[]]$GitArgs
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
    if ($code -ne 0) {
        $details = ($output | Out-String).Trim()
        throw "git -C $Repo $($GitArgs -join ' ') failed with exit code ${code}: $details"
    }
    return $output
}

$infoFilePath = $null
$filesFromPath = $null

try {
    if (-not (Test-Path $RepoPath)) {
        Write-Host "[ERROR] Repository path not found: $RepoPath"
        exit 1
    }

    if (-not $AllowDirty) {
        if (-not (Test-GitWorkingTreeClean -RepoPath $RepoPath)) {
            Write-Host "[ERROR] Working tree is dirty in $RepoPath. Commit changes or pass -AllowDirty."
            exit 1
        }
    }

    if (-not $SkipBuild) {
        $npmCmd = Get-Command npm -ErrorAction SilentlyContinue
        if ($npmCmd) {
            Write-Host '[INFO] Running npm run build...'
            Invoke-CheckedCommand -FilePath 'npm' -ArgumentList @('run', 'build') -WorkingDirectory $RepoPath
        }
        else {
            Write-Host '[WARN] npm not found in PATH; skipping frontend build.'
        }
    }

    $commitHash = ((Invoke-GitCapture -Repo $RepoPath -GitArgs @('rev-parse', 'HEAD')) | Out-String).Trim()
    $changedRaw = Invoke-GitCapture -Repo $RepoPath -GitArgs @('diff', '--name-only', '--diff-filter=ACMR', "$UpstreamRef...HEAD")
    $deletedRaw = Invoke-GitCapture -Repo $RepoPath -GitArgs @('diff', '--name-only', '--diff-filter=D', "$UpstreamRef...HEAD")

    $excludePatterns = @(
        '^\.env',
        '^storage/',
        '\.sqlite$',
        '^docs/',
        '^\.git'
    )

    $filesToPackage = New-Object System.Collections.Generic.List[string]
    foreach ($line in $changedRaw) {
        $rel = $line.ToString().Trim().Replace('\', '/')
        if ([string]::IsNullOrEmpty($rel)) {
            continue
        }

        $isExcluded = $false
        foreach ($pattern in $excludePatterns) {
            if ($rel -match $pattern) {
                $isExcluded = $true
                break
            }
        }
        if ($isExcluded) {
            continue
        }

        if ($rel -match '^public/build/') {
            continue
        }

        $fullPath = Join-Path $RepoPath ($rel.Replace('/', '\'))
        if (Test-Path $fullPath) {
            $filesToPackage.Add($rel)
        }
    }

    $deletedFiles = New-Object System.Collections.Generic.List[string]
    foreach ($line in $deletedRaw) {
        $rel = $line.ToString().Trim().Replace('\', '/')
        if (-not [string]::IsNullOrEmpty($rel)) {
            $deletedFiles.Add($rel)
        }
    }

    $buildDir = Join-Path $RepoPath 'public\build'
    if (Test-Path $buildDir) {
        $filesToPackage.Add('public/build')
    }

    # Generate temporary custom-patch-info.txt
    $infoFileName = 'custom-patch-info.txt'
    $infoFilePath = Join-Path $RepoPath $infoFileName
    $timestamp = (Get-Date).ToString('yyyy-MM-ddTHH:mm:ssK')

    $infoLines = New-Object System.Collections.Generic.List[string]
    $infoLines.Add("Commit: $commitHash")
    $infoLines.Add("Timestamp: $timestamp")
    $infoLines.Add("UpstreamRef: $UpstreamRef")
    $infoLines.Add("DeletedFiles ($($deletedFiles.Count)):")
    if ($deletedFiles.Count -eq 0) {
        $infoLines.Add('  (none)')
    }
    else {
        foreach ($del in $deletedFiles) {
            $infoLines.Add("  $del")
        }
    }

    $utf8NoBom = New-Object System.Text.UTF8Encoding($false)
    [System.IO.File]::WriteAllLines($infoFilePath, $infoLines, $utf8NoBom)
    $filesToPackage.Add($infoFileName)

    $outputDir = Split-Path -Parent $OutputZip
    if ($outputDir -and -not (Test-Path $outputDir)) {
        New-Item -ItemType Directory -Path $outputDir -Force | Out-Null
    }
    if (Test-Path $OutputZip) {
        Remove-Item -Path $OutputZip -Force
    }

    $filesFromPath = Join-Path $env:TEMP ('erapor_export_files_' + [guid]::NewGuid().ToString('N') + '.txt')
    [System.IO.File]::WriteAllLines($filesFromPath, $filesToPackage, $utf8NoBom)

    $prevEap = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        $tarOut = & tar -a -c -f $OutputZip -C $RepoPath -T $filesFromPath 2>&1
        $tarExit = $LASTEXITCODE
    }
    finally {
        $ErrorActionPreference = $prevEap
    }

    if ($tarExit -ne 0) {
        $details = ($tarOut | Out-String).Trim()
        throw "tar packaging failed with exit code ${tarExit}: $details"
    }

    Write-Host "[OK] Exported custom patch bundle to $OutputZip ($($filesToPackage.Count) entries)."
    exit 0
}
catch {
    Write-Host "[ERROR] $($_.Exception.Message)"
    exit 1
}
finally {
    if ($infoFilePath -and (Test-Path $infoFilePath)) {
        Remove-Item -Path $infoFilePath -Force -ErrorAction SilentlyContinue
    }
    if ($filesFromPath -and (Test-Path $filesFromPath)) {
        Remove-Item -Path $filesFromPath -Force -ErrorAction SilentlyContinue
    }
}
