<#
.SYNOPSIS
    Backs up (or restores) the EDU Test data on this computer.

.DESCRIPTION
        backup.ps1                       make a backup now
        backup.ps1 -Daily                only if the newest backup is older than a day (run.ps1 uses this)
        backup.ps1 -List                 show the backups
        backup.ps1 -Restore <file.zip>   put a backup back (asks first; -Force skips the question)

    A backup is one zip: edutest.sql (the whole MySQL database "edutest") plus the uploaded
    files (backend\storage\app). run.ps1 makes one automatically when the newest is older
    than a day, so there is one per day while EDU Test runs. The newest -Keep (14) are kept.

    Where: E:\EDU-Test-zaxira (E: is a separate physical disk here), otherwise
    deploy\this-computer\data\backups. MySQL must be running (start.ps1).
#>
[CmdletBinding()]
param(
    [string] $Restore,
    [switch] $Force,
    [switch] $List,
    [switch] $Daily,
    [string] $Destination,
    [int] $Keep = 14
)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression, System.IO.Compression.FileSystem

$here = $PSScriptRoot
$repo = (Resolve-Path (Join-Path $here '..\..')).Path
$backend = Join-Path $repo 'backend'
$storage = Join-Path $backend 'storage\app'
$runtime = Join-Path $here 'runtime'
$logs = Join-Path $runtime 'logs'
$database = 'edutest'
New-Item -ItemType Directory -Force -Path $logs | Out-Null

if (-not $Destination) {
    $Destination = if (Test-Path 'E:\') { 'E:\EDU-Test-zaxira' } else { Join-Path $here 'data\backups' }
}
New-Item -ItemType Directory -Force -Path $Destination | Out-Null

function Write-BackupLog([string] $message) {
    Add-Content -Path (Join-Path $logs 'backup.log') -Value ('{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $message) -Encoding UTF8
    Write-Host $message
}

function Get-Backups {
    return @(Get-ChildItem -Path $Destination -Filter 'edutest-*.zip' -File | Sort-Object LastWriteTime -Descending)
}

if ($List) {
    Get-Backups | Select-Object Name, @{ n = 'MB'; e = { [math]::Round($_.Length / 1MB, 2) } }, LastWriteTime | Format-Table -AutoSize
    Write-Host "Folder: $Destination"
    return
}

$settings = Get-Content (Join-Path $runtime 'settings.json') -Raw | ConvertFrom-Json
$mysqlBin = Split-Path $settings.Mysqld
$config = "--defaults-file=$($settings.MysqlConfig)"
& $settings.MysqlAdmin $config status 2>&1 | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'MySQL is not running. Start EDU Test first (start.ps1).' }

function New-Backup([string] $label) {
    $stamp = Get-Date -Format 'yyyy-MM-dd_HHmmss'
    $work = Join-Path $runtime "backup-$stamp"
    New-Item -ItemType Directory -Force -Path $work | Out-Null
    $zip = Join-Path $Destination "edutest-$stamp$label.zip"
    $partial = "$zip.partial"
    try {
        $sql = Join-Path $work 'edutest.sql'
        # --single-transaction: a consistent copy without stopping the site.
        & (Join-Path $mysqlBin 'mysqldump.exe') $config --single-transaction --quick --routines --triggers `
            --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 --add-drop-database `
            "--result-file=$sql" --databases $database
        if ($LASTEXITCODE -ne 0) { throw "mysqldump failed ($LASTEXITCODE)" }
        if ((Get-Content $sql -Tail 1) -notmatch 'Dump completed') { throw 'mysqldump output is incomplete' }

        $archive = [IO.Compression.ZipFile]::Open($partial, 'Create')
        try {
            [void] [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $sql, 'edutest.sql', 'Optimal')
            $files = 0
            foreach ($file in Get-ChildItem -Path $storage -Recurse -File | Where-Object Name -ne '.gitignore') {
                $name = 'storage/' + $file.FullName.Substring($storage.Length + 1).Replace('\', '/')
                [void] [IO.Compression.ZipFileExtensions]::CreateEntryFromFile($archive, $file.FullName, $name, 'Optimal')
                $files++
            }
        }
        finally { $archive.Dispose() }

        # Check that the archive opens and holds the complete dump.
        $check = [IO.Compression.ZipFile]::OpenRead($partial)
        try { if (-not ($check.Entries | Where-Object FullName -eq 'edutest.sql')) { throw 'backup check failed' } }
        finally { $check.Dispose() }
        Move-Item $partial $zip

        $size = [math]::Round((Get-Item $zip).Length / 1MB, 2)
        Write-BackupLog "backup ok: $zip ($size MB, $files uploaded files)"
        return $zip
    }
    finally {
        Remove-Item $work -Recurse -Force -ErrorAction SilentlyContinue
        Remove-Item $partial -ErrorAction SilentlyContinue
    }
}

if ($Restore) {
    $source = (Resolve-Path $Restore).Path
    if (-not $Force) {
        $answer = Read-Host "This replaces ALL current EDU Test data with $source. Type 'ha' to continue"
        if ($answer -ne 'ha') { Write-Host 'Cancelled.'; return }
    }
    # A copy of the current state first, so a wrong restore can be undone.
    $before = New-Backup '-before-restore'
    $work = Join-Path $runtime ('restore-' + (Get-Date -Format 'yyyyMMddHHmmss'))
    try {
        [IO.Compression.ZipFile]::ExtractToDirectory($source, $work)
        $sql = Join-Path $work 'edutest.sql'
        if (-not (Test-Path $sql)) { throw "$source is not an EDU Test backup (no edutest.sql)" }
        & (Join-Path $mysqlBin 'mysql.exe') $config --default-character-set=utf8mb4 -e "source $($sql -replace '\\', '/')"
        if ($LASTEXITCODE -ne 0) { throw "Restoring the database failed. The previous data is in $before" }
        $files = Join-Path $work 'storage'
        if (Test-Path $files) { Copy-Item -Path (Join-Path $files '*') -Destination $storage -Recurse -Force }
        Push-Location $backend
        try { & $settings.Php artisan cache:clear --env=production | Out-Null } finally { Pop-Location }
        Write-BackupLog "restored: $source (previous data saved as $before)"
    }
    finally { Remove-Item $work -Recurse -Force -ErrorAction SilentlyContinue }
    return
}

if ($Daily) {
    $newest = Get-Backups | Where-Object Name -notlike '*-before-restore.zip' | Select-Object -First 1
    if ($newest -and $newest.LastWriteTime -gt (Get-Date).AddHours(-24)) { return }
}

New-Backup '' | Out-Null
$old = Get-Backups | Where-Object Name -notlike '*-before-restore.zip' | Select-Object -Skip $Keep
foreach ($file in $old) { Remove-Item $file.FullName; Write-BackupLog "deleted old backup: $($file.Name)" }
