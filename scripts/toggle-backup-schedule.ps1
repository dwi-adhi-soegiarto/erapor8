[CmdletBinding(SupportsShouldProcess = $true, DefaultParameterSetName = "Status")]
param(
    [Parameter(ParameterSetName = "Enable", Mandatory = $true)]
    [switch]$Enable,

    [Parameter(ParameterSetName = "Disable", Mandatory = $true)]
    [switch]$Disable,

    [Parameter(ParameterSetName = "Status")]
    [switch]$Status,

    [Parameter(ParameterSetName = "Status")]
    [switch]$Json,

    [Parameter(ParameterSetName = "Enable")]
    [ValidatePattern('^([01]\d|2[0-3]):[0-5]\d$')]
    [string]$Time = "22:00",

    [Parameter(ParameterSetName = "Enable")]
    [ValidateRange(1, 365)]
    [int]$Keep = 7,

    [string]$TaskName = "eRaporSMK-DailyBackup",
    [string]$PhpExe = "C:\eRaporSMK\php\php.exe",
    [string]$AppDir = "C:\eRaporSMK\dataweb"
)

$ErrorActionPreference = "Stop"

if ($PSCmdlet.ParameterSetName -eq "Enable") {
    $artisanPath = Join-Path $AppDir "artisan"
    $taskArgs = "`"$artisanPath`" app:backup-daily --keep=$Keep"
    if ($PSCmdlet.ShouldProcess($TaskName, "Register daily backup schedule at $Time (keep $Keep): $PhpExe $taskArgs")) {
        $action = New-ScheduledTaskAction -Execute $PhpExe -Argument $taskArgs -WorkingDirectory $AppDir
        $trigger = New-ScheduledTaskTrigger -Daily -At $Time
        $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
        Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Force | Out-Null
        Write-Host "Jadwal backup harian '$TaskName' AKTIF setiap pukul $Time (simpan $Keep terbaru, StartWhenAvailable aktif)."
    }
    exit 0
}

if ($PSCmdlet.ParameterSetName -eq "Disable") {
    if ($PSCmdlet.ShouldProcess($TaskName, "Delete daily backup schedule")) {
        $existing = Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
        if ($existing) {
            Unregister-ScheduledTask -TaskName $TaskName -Confirm:$false
        }
        Write-Host "Jadwal backup harian '$TaskName' DINONAKTIFKAN."
    }
    exit 0
}

# Status check
$task = Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue
$enabled = $false
$parsedTime = "22:00"
$parsedKeep = 7
$nextRunTime = $null
$lastRunTime = $null

if ($task) {
    $enabled = ($task.State -ne "Disabled")
    $trigger = $task.Triggers | Select-Object -First 1
    if ($trigger -and $trigger.StartBoundary) {
        try {
            $parsedTime = ([datetime]$trigger.StartBoundary).ToString("HH:mm")
        } catch {
            $parsedTime = "22:00"
        }
    }
    $action = $task.Actions | Select-Object -First 1
    if ($action -and $action.Arguments -match '--keep=(\d+)') {
        $parsedKeep = [int]$Matches[1]
    }
    $info = Get-ScheduledTaskInfo -TaskName $TaskName -ErrorAction SilentlyContinue
    if ($info) {
        if ($info.NextRunTime -and $info.NextRunTime.Year -gt 2000) {
            $nextRunTime = $info.NextRunTime.ToString("yyyy-MM-dd HH:mm:ss")
        }
        if ($info.LastRunTime -and $info.LastRunTime.Year -gt 2000) {
            $lastRunTime = $info.LastRunTime.ToString("yyyy-MM-dd HH:mm:ss")
        }
    }
}

if ($Json) {
    @{
        enabled     = $enabled
        time        = $parsedTime
        keep        = $parsedKeep
        nextRunTime = $nextRunTime
        lastRunTime = $lastRunTime
    } | ConvertTo-Json -Compress
    exit 0
}

if ($task) {
    Write-Host "Status '$TaskName': AKTIF (pukul $parsedTime, simpan $parsedKeep terbaru)"
    if ($nextRunTime) { Write-Host "Jadwal berikutnya: $nextRunTime" }
    if ($lastRunTime) { Write-Host "Terakhir berjalan: $lastRunTime" }
} else {
    Write-Host "Status '$TaskName': TIDAK AKTIF (opsional)"
}
exit 0
