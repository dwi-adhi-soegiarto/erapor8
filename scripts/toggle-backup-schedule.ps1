[CmdletBinding(SupportsShouldProcess = $true, DefaultParameterSetName = "Status")]
param(
    [Parameter(ParameterSetName = "Enable", Mandatory = $true)]
    [switch]$Enable,

    [Parameter(ParameterSetName = "Disable", Mandatory = $true)]
    [switch]$Disable,

    [Parameter(ParameterSetName = "Status")]
    [switch]$Status,

    [Parameter(ParameterSetName = "Enable")]
    [ValidatePattern('^\d{2}:\d{2}$')]
    [string]$Time = "22:00",

    [string]$TaskName = "eRaporSMK-DailyBackup",
    [string]$PhpExe = "C:\eRaporSMK\php\php.exe",
    [string]$AppDir = "C:\eRaporSMK\dataweb"
)

$ErrorActionPreference = "Stop"

if ($PSCmdlet.ParameterSetName -eq "Enable") {
    $artisanPath = Join-Path $AppDir "artisan"
    $taskRun = "`"$PhpExe`" `"$artisanPath`" backup:run --only-db --disable-notifications"
    if ($PSCmdlet.ShouldProcess($TaskName, "Create daily backup schedule at $Time ($taskRun)")) {
        & schtasks.exe /Create /TN $TaskName /SC DAILY /ST $Time /TR $taskRun /F | Out-Null
        if ($LASTEXITCODE -ne 0) {
            throw "Gagal mendaftarkan Task Scheduler '$TaskName' (exit code $LASTEXITCODE)."
        }
        Write-Host "Jadwal backup harian '$TaskName' AKTIF setiap pukul $Time."
    }
    exit 0
}

if ($PSCmdlet.ParameterSetName -eq "Disable") {
    if ($PSCmdlet.ShouldProcess($TaskName, "Delete daily backup schedule")) {
        & schtasks.exe /Delete /TN $TaskName /F 2>$null | Out-Null
        Write-Host "Jadwal backup harian '$TaskName' DINONAKTIFKAN."
    }
    exit 0
}

# Status check
$prevErrorAction = $ErrorActionPreference
$ErrorActionPreference = "Continue"
$queryOut = & schtasks.exe /Query /TN $TaskName 2>&1
$queryExit = $LASTEXITCODE
$ErrorActionPreference = $prevErrorAction

if ($queryExit -eq 0) {
    Write-Host "Status '$TaskName': AKTIF"
    $queryOut | ForEach-Object { Write-Host $_ }
} else {
    Write-Host "Status '$TaskName': TIDAK AKTIF (opsional)"
}
exit 0
