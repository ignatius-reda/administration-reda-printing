<#
.SYNOPSIS
    Backup harian database MySQL Reda Printing + storage publik dan bukti privat menjadi satu arsip ZIP.
.EXAMPLE
    .\scripts\backup-reda-printing.ps1
    .\scripts\backup-reda-printing.ps1 -BackupDir "D:\Backup-RedaPrinting" -KeepDays 60
#>
[CmdletBinding()]
param(
    [string]$ProjectRoot = "",
    [string]$BackupDir = "",
    [int]$KeepDays = 30,
    [string]$MysqldumpPath = "C:\xampp\mysql\bin\mysqldump.exe"
)

$ErrorActionPreference = "Stop"

if ([string]::IsNullOrWhiteSpace($ProjectRoot)) {
    $ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..")).Path
}

if ([string]::IsNullOrWhiteSpace($BackupDir)) {
    $BackupDir = Join-Path $ProjectRoot "storage\backups"
}

if (-not (Test-Path $BackupDir)) {
    New-Item -ItemType Directory -Path $BackupDir -Force | Out-Null
}

$logFile = Join-Path $BackupDir "backup.log"
function Write-Log([string]$Message) {
    $line = "[$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss')] $Message"
    Write-Host $line
    Add-Content -Path $logFile -Value $line
}

# 1. Baca konfigurasi DB dari .env
$envFile = Join-Path $ProjectRoot ".env"
if (-not (Test-Path $envFile)) {
    throw "File .env tidak ditemukan di $envFile"
}

$envMap = @{}
Get-Content $envFile | ForEach-Object {
    $trim = $_.Trim()
    if ($trim -eq "" -or $trim.StartsWith("#")) { return }
    $idx = $trim.IndexOf("=")
    if ($idx -gt 0) {
        $k = $trim.Substring(0, $idx).Trim()
        $v = $trim.Substring($idx + 1).Trim().Trim('"').Trim("'")
        $envMap[$k] = $v
    }
}

$dbHost = if ($envMap["DB_HOST"]) { $envMap["DB_HOST"] } else { "127.0.0.1" }
$dbPort = if ($envMap["DB_PORT"]) { $envMap["DB_PORT"] } else { "3306" }
$dbName = if ($envMap["DB_DATABASE"]) { $envMap["DB_DATABASE"] } else { "reda_printing" }
if ($envMap["BACKUP_DB_USERNAME"]) {
    $dbUser = $envMap["BACKUP_DB_USERNAME"]
    $dbPass = $envMap["BACKUP_DB_PASSWORD"]
} else {
    $dbUser = if ($envMap["DB_USERNAME"]) { $envMap["DB_USERNAME"] } else { "root" }
    $dbPass = $envMap["DB_PASSWORD"]
}

# 2. Cari mysqldump.exe
if (-not (Test-Path $MysqldumpPath)) {
    $cmd = Get-Command mysqldump -ErrorAction SilentlyContinue
    if ($cmd) {
        $MysqldumpPath = $cmd.Source
    } else {
        throw "mysqldump.exe tidak ditemukan di $MysqldumpPath maupun PATH."
    }
}

$stamp = Get-Date -Format "yyyy-MM-dd_HHmmss"
$stagingDir = Join-Path $BackupDir "_staging_$stamp"
New-Item -ItemType Directory -Path $stagingDir -Force | Out-Null

try {
    $sqlFile = Join-Path $stagingDir "$dbName.sql"
    Write-Log "Memulai backup database '$dbName' ($dbHost`:$dbPort)..."

    $dumpArgs = @(
        "--host=$dbHost",
        "--port=$dbPort",
        "--user=$dbUser",
        "--single-transaction",
        "--routines",
        "--triggers",
        "--default-character-set=utf8mb4",
        "--result-file=$sqlFile",
        $dbName
    )

    if (-not [string]::IsNullOrEmpty($dbPass)) {
        $env:MYSQL_PWD = $dbPass
    } else {
        Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue
    }

    $proc = Start-Process -FilePath $MysqldumpPath -ArgumentList $dumpArgs -NoNewWindow -Wait -PassThru
    Remove-Item Env:MYSQL_PWD -ErrorAction SilentlyContinue

    if ($proc.ExitCode -ne 0 -or -not (Test-Path $sqlFile) -or (Get-Item $sqlFile).Length -eq 0) {
        throw "mysqldump gagal dengan exit code $($proc.ExitCode)."
    }

    # 3. Salin bukti pembayaran / file upload (storage/app/public)
    $publicStorage = Join-Path $ProjectRoot "storage\app\public"
    if (Test-Path $publicStorage) {
        $destFiles = Join-Path $stagingDir "storage_public"
        Copy-Item -Path $publicStorage -Destination $destFiles -Recurse -Force
    }

    $privateEvidence = Join-Path $ProjectRoot "storage\app\private\finance-evidence"
    if (Test-Path $privateEvidence) {
        Copy-Item -LiteralPath $privateEvidence -Destination (Join-Path $stagingDir "finance_evidence_private") -Recurse -Force
    }

    # 4. Kompres menjadi satu arsip ZIP
    $zipPath = Join-Path $BackupDir "reda-printing-backup-$stamp.zip"
    Compress-Archive -Path (Join-Path $stagingDir "*") -DestinationPath $zipPath -CompressionLevel Optimal -Force

    $sizeKb = [math]::Round((Get-Item $zipPath).Length / 1KB, 1)
    Write-Log "Backup selesai: $zipPath ($sizeKb KB)"

    # 5. Retensi otomatis: hapus arsip lebih lama dari $KeepDays hari
    if ($KeepDays -gt 0) {
        $cutoff = (Get-Date).AddDays(-$KeepDays)
        Get-ChildItem -Path $BackupDir -Filter "reda-printing-backup-*.zip" |
            Where-Object { $_.LastWriteTime -lt $cutoff } |
            ForEach-Object {
                Remove-Item $_.FullName -Force
                Write-Log "Hapus backup lama: $($_.Name)"
            }
    }
} finally {
    if (Test-Path $stagingDir) {
        Remove-Item -Path $stagingDir -Recurse -Force -ErrorAction SilentlyContinue
    }
}
