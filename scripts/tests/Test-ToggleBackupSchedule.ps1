$ErrorActionPreference = "Stop"

$scriptPath = Join-Path (Split-Path -Parent $PSScriptRoot) "toggle-backup-schedule.ps1"
if (-not (Test-Path -LiteralPath $scriptPath)) {
    throw "Missing script: $scriptPath"
}

$tokens = $null
$errors = $null
[System.Management.Automation.Language.Parser]::ParseFile($scriptPath, [ref]$tokens, [ref]$errors) | Out-Null
if ($errors -and $errors.Count -gt 0) {
    throw "PowerShell syntax errors in toggle-backup-schedule.ps1: $($errors[0].Message)"
}

$statusOutput = & $scriptPath -Status
if ($LASTEXITCODE -ne 0) {
    throw "toggle-backup-schedule.ps1 -Status exited with $LASTEXITCODE"
}

$whatIfEnable = & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $scriptPath -Enable -WhatIf 2>&1 | Out-String
if ($whatIfEnable -notmatch "eRaporSMK-DailyBackup") {
    throw "Expected WhatIf output to reference eRaporSMK-DailyBackup, got: $whatIfEnable"
}

Write-Host "Test-ToggleBackupSchedule.ps1 PASSED"
