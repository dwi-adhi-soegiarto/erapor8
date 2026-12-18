param(
    [string]$RepoPath = 'C:\eRaporSMK\dataweb',
    [string]$OutputZip = 'C:\eRaporSMK\custom-tools\erapor-custom-patch.zip',
    [string]$CarryOverZip = 'C:\eRaporSMK\custom-tools\erapor-custom-carryover.zip',
    [string]$UpstreamRef = 'origin/main',
    [switch]$SkipBuild,
    [switch]$SkipVendor,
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
$carryStagingDir = $null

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

    if (-not [string]::IsNullOrWhiteSpace($CarryOverZip)) {
        $carryStagingDir = Join-Path $env:TEMP ('erapor_carryover_' + [guid]::NewGuid().ToString('N'))
        $carryLibDir = Join-Path $carryStagingDir 'lib'
        New-Item -ItemType Directory -Path $carryLibDir -Force | Out-Null

        $requiredLauncher = Join-Path $PSScriptRoot 'apply-custom.bat'
        $requiredRestore = Join-Path $PSScriptRoot 'restore-custom.ps1'
        $requiredCommon = Join-Path $PSScriptRoot 'lib\Common.ps1'

        foreach ($req in @($requiredLauncher, $requiredRestore, $requiredCommon)) {
            if (-not (Test-Path -LiteralPath $req)) {
                throw "Required carry-over component not found: $req"
            }
        }

        Copy-Item -LiteralPath $requiredLauncher -Destination (Join-Path $carryStagingDir 'apply-custom.bat') -Force
        Copy-Item -LiteralPath $requiredRestore -Destination (Join-Path $carryStagingDir 'restore-custom.ps1') -Force
        Copy-Item -LiteralPath $requiredCommon -Destination (Join-Path $carryLibDir 'Common.ps1') -Force
        Copy-Item -LiteralPath $OutputZip -Destination (Join-Path $carryStagingDir 'erapor-custom-patch.zip') -Force

        $carryItems = New-Object System.Collections.Generic.List[string]
        $carryItems.Add('apply-custom.bat')
        $carryItems.Add('restore-custom.ps1')
        $carryItems.Add('lib/Common.ps1')
        $carryItems.Add('erapor-custom-patch.zip')

        $vendorDir = Join-Path $RepoPath 'vendor'
        if (-not $SkipVendor -and (Test-Path -LiteralPath $vendorDir)) {
            $stagedVendorZip = Join-Path $carryStagingDir 'vendor.zip'
            Write-Host "[INFO] Packaging vendor/ into vendor.zip..."
            $prevEap = $ErrorActionPreference
            $ErrorActionPreference = 'Continue'
            try {
                $vendorTarOut = & tar -a -c -f $stagedVendorZip -C $RepoPath 'vendor' 2>&1
                $vendorTarExit = $LASTEXITCODE
            }
            finally {
                $ErrorActionPreference = $prevEap
            }
            if ($vendorTarExit -ne 0) {
                $details = ($vendorTarOut | Out-String).Trim()
                throw "vendor.zip packaging failed with exit code ${vendorTarExit}: $details"
            }
            $carryItems.Add('vendor.zip')
        }

        $carryOutDir = Split-Path -Parent $CarryOverZip
        if ($carryOutDir -and -not (Test-Path -LiteralPath $carryOutDir)) {
            New-Item -ItemType Directory -Path $carryOutDir -Force | Out-Null
        }
        if (Test-Path -LiteralPath $CarryOverZip) {
            Remove-Item -LiteralPath $CarryOverZip -Force
        }

        Write-Host "[INFO] Building portable carry-over bundle at $CarryOverZip..."
        $prevEap = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        try {
            $carryTarOut = & tar -a -c -f $CarryOverZip -C $carryStagingDir @($carryItems.ToArray()) 2>&1
            $carryTarExit = $LASTEXITCODE
        }
        finally {
            $ErrorActionPreference = $prevEap
        }
        if ($carryTarExit -ne 0) {
            $details = ($carryTarOut | Out-String).Trim()
            throw "Carry-over bundle packaging failed with exit code ${carryTarExit}: $details"
        }

        Write-Host "[OK] Exported portable carry-over bundle to $CarryOverZip ($($carryItems.Count) entries)."
    }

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
    if ($carryStagingDir -and (Test-Path $carryStagingDir)) {
        Remove-Item -Path $carryStagingDir -Recurse -Force -ErrorAction SilentlyContinue
    }
}
