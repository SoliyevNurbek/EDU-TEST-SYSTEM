<#
.SYNOPSIS
    Downloads EDU Test backups from the server to this computer (Windows 10/11).

.DESCRIPTION
    One-time setup (PowerShell, as your normal user):
        powershell -ExecutionPolicy Bypass -File edutest-backup.ps1 -Install -Server 203.0.113.10

    -Install creates an SSH key for this computer, prints the command to run on the
    server, and registers a Task Scheduler task that runs every day at 12:00 and at
    every sign-in (a missed run is made up as soon as the computer is on). Each run
    downloads only new backups over read-only SFTP and deletes local copies older
    than -KeepDays. If no download succeeded for 3 days, a warning window appears.

        edutest-backup.ps1               download now (what the task runs)
        edutest-backup.ps1 -Uninstall    remove the task (downloaded files are kept)
#>
[CmdletBinding()]
param(
    [switch] $Install,
    [switch] $Uninstall,
    [string] $Server,
    [int] $Port = 22,
    [string] $Destination,
    [int] $KeepDays = 90,
    [string] $KeyFile,
    [string] $KnownHostsFile
)

$ErrorActionPreference = 'Stop'
$account = 'edutest-backup'
$taskName = 'EDU Test backup download'
$appDir = Join-Path ([Environment]::GetFolderPath('LocalApplicationData')) 'EduTestBackup'
if (-not [Environment]::GetFolderPath('LocalApplicationData')) { $appDir = Join-Path $HOME '.edutest-backup' }
$configFile = Join-Path $appDir 'config.json'

function Read-Config {
    if (Test-Path $configFile) { return Get-Content $configFile -Raw | ConvertFrom-Json }
    return $null
}

$config = Read-Config
if (-not $Server -and $config) { $Server = $config.Server }
if (-not $PSBoundParameters.ContainsKey('Port') -and $config -and $config.Port) { $Port = [int] $config.Port }
if (-not $Destination) {
    if ($config -and $config.Destination) { $Destination = $config.Destination }
    else { $Destination = Join-Path ([Environment]::GetFolderPath('MyDocuments')) 'EduTest-zaxira' }
}
if (-not $PSBoundParameters.ContainsKey('KeepDays') -and $config -and $config.KeepDays) { $KeepDays = [int] $config.KeepDays }
if (-not $KeyFile) { $KeyFile = Join-Path $appDir 'id_ed25519' }
if (-not $KnownHostsFile) { $KnownHostsFile = Join-Path $appDir 'known_hosts' }

$logFile = Join-Path $Destination 'download.log'
$successFile = Join-Path $appDir 'last-success.txt'

function Write-Log([string] $message) {
    $line = '{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $message
    Write-Host $line
    Add-Content -Path $logFile -Value $line -Encoding UTF8
}

function Invoke-Sftp([string[]] $commands) {
    $batch = [IO.Path]::GetTempFileName()
    try {
        Set-Content -Path $batch -Value $commands -Encoding ASCII
        $arguments = @(
            '-b', $batch, '-P', $Port, '-i', $KeyFile,
            '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new',
            '-o', "UserKnownHostsFile=$KnownHostsFile", '-o', 'ConnectTimeout=20',
            "$account@$Server"
        )
        $output = & sftp @arguments 2>&1
        if ($LASTEXITCODE -ne 0) { throw "sftp failed ($LASTEXITCODE): $($output -join ' ')" }
        return $output
    }
    finally {
        Remove-Item $batch -ErrorAction SilentlyContinue
    }
}

function Show-Warning([string] $message) {
    if ($env:OS -ne 'Windows_NT' -or -not [Environment]::UserInteractive) { return }
    Add-Type -AssemblyName System.Windows.Forms
    [System.Windows.Forms.MessageBox]::Show($message, 'EDU Test zaxira', 'OK', 'Warning') | Out-Null
}

if (-not (Get-Command sftp -ErrorAction SilentlyContinue)) {
    throw 'OpenSSH client not found. Windows: Settings > Apps > Optional features > add "OpenSSH Client".'
}

New-Item -ItemType Directory -Force -Path $appDir, $Destination | Out-Null

if ($Uninstall) {
    Unregister-ScheduledTask -TaskName $taskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host "Task removed. Backups stay in $Destination."
    return
}

if ($Install) {
    if (-not $Server) { throw 'Pass the server address: -Install -Server <ip or domain>' }
    if (-not (Test-Path $KeyFile)) {
        # Windows PowerShell 5.1 passes an empty argument incorrectly, hence '""'.
        $emptyPassphrase = '""'
        if ($PSVersionTable.PSVersion.Major -ge 7) { $emptyPassphrase = '' }
        & ssh-keygen -q -t ed25519 -N $emptyPassphrase -C "edutest-backup@$env:COMPUTERNAME" -f $KeyFile
        if ($LASTEXITCODE -ne 0) { throw 'ssh-keygen failed' }
    }
    @{ Server = $Server; Port = $Port; Destination = $Destination; KeepDays = $KeepDays } |
        ConvertTo-Json | Set-Content -Path $configFile -Encoding UTF8

    $installedScript = Join-Path $appDir 'edutest-backup.ps1'
    if ($PSCommandPath -ne $installedScript) { Copy-Item -Path $PSCommandPath -Destination $installedScript -Force }

    if ($env:OS -eq 'Windows_NT') {
        $action = New-ScheduledTaskAction -Execute 'powershell.exe' `
            -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$installedScript`""
        $triggers = @((New-ScheduledTaskTrigger -Daily -At '12:00'), (New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME))
        $settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
            -RunOnlyIfNetworkAvailable -ExecutionTimeLimit (New-TimeSpan -Hours 2)
        Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $triggers -Settings $settings `
            -Description 'Downloads new EDU Test backups from the server' -Force | Out-Null
    }

    $publicKey = (Get-Content "$KeyFile.pub" -Raw).Trim()
    Write-Host ''
    Write-Host 'Run this ONCE on the server (as root), in /opt/edutest/deploy/small-server:' -ForegroundColor Yellow
    Write-Host ''
    Write-Host "  bash setup-backup-access.sh `"$publicKey`""
    Write-Host ''
    Write-Host "Then test it here:  powershell -ExecutionPolicy Bypass -File `"$installedScript`""
    Write-Host "Backups will be saved to: $Destination"
    return
}

if (-not $Server) { throw 'Not configured yet. Run: edutest-backup.ps1 -Install -Server <ip or domain>' }

try {
    $remote = @{}
    foreach ($line in (Invoke-Sftp @('ls -ln'))) {
        $fields = ("$line".Trim()) -split '\s+'
        if ($fields.Count -ge 9 -and $fields[-1] -match '^edutest-(db|files)-[\d_-]+\.(sql|tar)\.gz$') {
            $remote[$fields[-1]] = [long] $fields[4]
        }
    }

    $missing = @($remote.Keys | Sort-Object | Where-Object {
        $local = Join-Path $Destination $_
        -not (Test-Path $local) -or (Get-Item $local).Length -ne $remote[$_]
    })

    if ($missing.Count -gt 0) {
        $commands = @("lcd `"$Destination`"") + ($missing | ForEach-Object { "get `"$_`"" })
        Invoke-Sftp $commands | Out-Null
        foreach ($name in $missing) {
            if ((Get-Item (Join-Path $Destination $name)).Length -ne $remote[$name]) { throw "Incomplete download: $name" }
        }
    }

    $cutoff = (Get-Date).AddDays(-$KeepDays)
    $removed = 0
    Get-ChildItem -Path $Destination -Filter 'edutest-*.gz' | ForEach-Object {
        if ($_.Name -match '^edutest-(db|files)-(\d{4}-\d{2}-\d{2})_') {
            if ([datetime]::ParseExact($Matches[2], 'yyyy-MM-dd', $null) -lt $cutoff) {
                Remove-Item $_.FullName
                $removed++
            }
        }
    }

    Set-Content -Path $successFile -Value (Get-Date -Format 'o') -Encoding ASCII
    Write-Log ("ok: {0} new file(s), {1} on server, {2} old local file(s) removed" -f $missing.Count, $remote.Count, $removed)
}
catch {
    Write-Log "FAILED: $($_.Exception.Message)"
    $lastSuccess = $null
    if (Test-Path $successFile) { $lastSuccess = [datetime]::Parse((Get-Content $successFile -Raw).Trim()) }
    if (-not $lastSuccess -or $lastSuccess -lt (Get-Date).AddDays(-3)) {
        Show-Warning "EDU Test zaxiralari 3 kundan beri yuklab olinmadi.`n`n$($_.Exception.Message)`n`nJurnal: $logFile"
    }
    exit 1
}
