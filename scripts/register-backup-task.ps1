<#
.SYNOPSIS
    Daftarkan jadwal backup harian Reda Printing ke Windows Task Scheduler (default setiap hari pukul 18:00).
.EXAMPLE
    .\scripts\register-backup-task.ps1
    .\scripts\register-backup-task.ps1 -Time "17:30" -BackupDir "D:\Backup-RedaPrinting"
#>
[CmdletBinding()]
param(
    [string]$TaskName = "RedaPrintingDailyBackup",
    [string]$Time = "18:00",
    [string]$BackupDir = "",
    [int]$KeepDays = 30
)

$ErrorActionPreference = "Stop"
$scriptPath = (Resolve-Path (Join-Path $PSScriptRoot "backup-reda-printing.ps1")).Path

$argList = "-NoProfile -ExecutionPolicy Bypass -File `"$scriptPath`" -KeepDays $KeepDays"
if (-not [string]::IsNullOrWhiteSpace($BackupDir)) {
    $argList += " -BackupDir `"$BackupDir`""
}

$action = New-ScheduledTaskAction -Execute "powershell.exe" -Argument $argList
$trigger = New-ScheduledTaskTrigger -Daily -At $Time
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries

Register-ScheduledTask -TaskName $TaskName -Action $action -Trigger $trigger -Settings $settings -Description "Backup harian MySQL + bukti file Reda Printing" -Force | Out-Null

Write-Host "Task Scheduler '$TaskName' berhasil terdaftar (harian pukul $Time)."
Write-Host "Cek status: Get-ScheduledTask -TaskName '$TaskName'"
