[CmdletBinding()]
param(
    [string]$TargetDir = "C:\eRaporSMK\custom-tools"
)

$ErrorActionPreference = "Stop"

$scriptRoot = $PSScriptRoot
$libTarget = Join-Path $TargetDir "lib"

if (-not (Test-Path -LiteralPath $TargetDir)) {
    New-Item -ItemType Directory -Path $TargetDir -Force | Out-Null
}
if (-not (Test-Path -LiteralPath $libTarget)) {
    New-Item -ItemType Directory -Path $libTarget -Force | Out-Null
}

$topScripts = @(
    "sync-upstream.ps1",
    "export-patch.ps1",
    "restore-custom.ps1",
    "apply-custom.bat",
    "toggle-backup-schedule.ps1",
    "install-tools.ps1"
)

foreach ($name in $topScripts) {
    $src = Join-Path $scriptRoot $name
    if (-not (Test-Path -LiteralPath $src)) {
        throw "Source script not found: $src"
    }
    Copy-Item -LiteralPath $src -Destination (Join-Path $TargetDir $name) -Force
}

$commonSrc = Join-Path (Join-Path $scriptRoot "lib") "Common.ps1"
if (-not (Test-Path -LiteralPath $commonSrc)) {
    throw "Source helper not found: $commonSrc"
}
Copy-Item -LiteralPath $commonSrc -Destination (Join-Path $libTarget "Common.ps1") -Force

Write-Host "Installed custom-tools to $TargetDir"
