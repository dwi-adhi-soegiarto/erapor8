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

$statusJson = & $scriptPath -Status -Json | ConvertFrom-Json
if ($null -eq $statusJson.enabled -or -not $statusJson.time -or -not $statusJson.keep) {
    throw "Expected JSON status fields (enabled, time, keep)"
}

$whatIfEnable = & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $scriptPath -Enable -Time "08:30" -Keep 10 -WhatIf 2>&1 | Out-String
if ($whatIfEnable -notmatch "eRaporSMK-DailyBackup" -or $whatIfEnable -notmatch "keep 10" -or $whatIfEnable -notmatch "08:30") {
    throw "Expected WhatIf output to reference eRaporSMK-DailyBackup, 08:30, and keep 10, got: $whatIfEnable"
}

$scriptContent = Get-Content -LiteralPath $scriptPath -Raw
if ($scriptContent -notmatch "StartWhenAvailable") {
    throw "Expected toggle-backup-schedule.ps1 to enable -StartWhenAvailable for missed schedules"
}

Write-Host "Test-ToggleBackupSchedule.ps1 PASSED"
