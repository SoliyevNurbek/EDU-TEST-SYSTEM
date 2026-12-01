<#
.SYNOPSIS
    Runs the full EDU Test on this computer and prints a public https link.

.DESCRIPTION
        start.ps1               start (first run also sets everything up) and show the link
        start.ps1 -Install      also start automatically at every Windows sign-in
        start.ps1 -Uninstall    remove the automatic start
        start.ps1 -Rebuild      rebuild the website after code changes, then restart
        stop.ps1                stop

    Data lives in backend\database\production.sqlite (separate from development).
    The link (https://<words>.trycloudflare.com) changes whenever the tunnel restarts,
    e.g. after a reboot. It works only while this computer is on and awake.
#>
[CmdletBinding()]
param(
    [switch] $Install,
    [switch] $Uninstall,
    [switch] $Rebuild,
    [int] $Workers = 4,
    [int] $Port = 8090
)
$ErrorActionPreference = 'Stop'

$here = $PSScriptRoot
$repo = (Resolve-Path (Join-Path $here '..\..')).Path
$backend = Join-Path $repo 'backend'
$frontend = Join-Path $repo 'frontend'
$runtime = Join-Path $here 'runtime'
$www = Join-Path $here 'www'
$envFile = Join-Path $backend '.env.production'
$database = Join-Path $backend 'database\production.sqlite'
$taskName = 'EDU Test (this computer)'
New-Item -ItemType Directory -Force -Path $runtime | Out-Null

function Find-Tool([string] $name, [string[]] $candidates) {
    $command = Get-Command $name -ErrorAction SilentlyContinue
    if ($command) { return $command.Source }
    foreach ($candidate in $candidates) { if (Test-Path $candidate) { return $candidate } }
    throw "$name not found. Expected it in PATH or: $($candidates -join ', ')"
}

function Invoke-Checked([string] $file, [string[]] $arguments, [string] $directory) {
    Push-Location $directory
    try {
        & $file @arguments
        if ($LASTEXITCODE -ne 0) { throw "$file $($arguments -join ' ') failed ($LASTEXITCODE)" }
    }
    finally { Pop-Location }
}

function Get-RunningSupervisor {
    $pidFile = Join-Path $runtime 'pids.json'
    if (-not (Test-Path $pidFile)) { return $null }
    $id = (Get-Content $pidFile -Raw | ConvertFrom-Json).run
    return Get-Process -Id $id -ErrorAction SilentlyContinue
}

if ($Uninstall) {
    Unregister-ScheduledTask -TaskName $taskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host 'Automatic start removed.'
    return
}

$php = Find-Tool 'php' @()
$settings = @{
    Php = $php
    Caddy = Find-Tool 'caddy' @('D:\Tools\caddy\caddy.exe', (Join-Path $here 'bin\caddy.exe'))
    Cloudflared = Find-Tool 'cloudflared' @('D:\Tools\cloudflared\cloudflared.exe', (Join-Path $here 'bin\cloudflared.exe'))
    Workers = $Workers
    Port = $Port
}
$settings | ConvertTo-Json | Set-Content -Path (Join-Path $runtime 'settings.json') -Encoding ASCII

# --- First run: separate production settings and database --------------------------
if (-not (Test-Path $envFile)) {
    Write-Host '==> First run: creating backend\.env.production'
    Push-Location $backend
    try { $appKey = (& $php artisan key:generate --show).Trim() } finally { Pop-Location }
    $password = -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 16 | ForEach-Object { [char] $_ })
    $sqlitePath = $database -replace '\\', '/'
    $values = [ordered] @{
        APP_NAME = '"EDU Test"'; APP_ENV = 'production'; APP_KEY = $appKey; APP_DEBUG = 'false'
        APP_URL = "http://localhost:$Port"; FRONTEND_URL = "http://localhost:$Port"
        LOG_CHANNEL = 'daily'; LOG_LEVEL = 'warning'; BCRYPT_ROUNDS = '10'
        SANCTUM_STATEFUL_DOMAINS = "*.trycloudflare.com,localhost:$Port,127.0.0.1:$Port"
        CORS_ALLOWED_ORIGINS = "http://localhost:$Port"
        SESSION_DRIVER = 'file'; SESSION_SECURE_COOKIE = 'false'; SESSION_DOMAIN = 'null'
        DB_CONNECTION = 'sqlite'; DB_DATABASE = $sqlitePath; DB_BUSY_TIMEOUT = '15000'
        DB_JOURNAL_MODE = 'wal'; DB_SYNCHRONOUS = 'normal'; DB_TRANSACTION_MODE = 'IMMEDIATE'
        QUEUE_CONNECTION = 'database'; CACHE_STORE = 'file'; MAIL_MAILER = 'log'
        SUPERADMIN_NAME = '"Platform Superadmin"'; SUPERADMIN_EMAIL = 'admin@edutest.uz'; SUPERADMIN_PASSWORD = $password
    }
    $lines = foreach ($line in (Get-Content (Join-Path $backend '.env.example') -Encoding UTF8)) {
        if ($line -match '^([A-Z_]+)=' -and $values.Contains($Matches[1])) {
            $key = $Matches[1]; "$key=$($values[$key])"; $values.Remove($key)
        }
        else { $line }
    }
    $lines = @($lines) + @($values.Keys | ForEach-Object { "$_=$($values[$_])" })
    [IO.File]::WriteAllLines($envFile, [string[]] $lines)
    @('Superadmin login (this computer):', "  login:    admin@edutest.uz", "  password: $password") |
        Set-Content -Path (Join-Path $runtime 'superadmin.txt') -Encoding UTF8
}

if (-not (Test-Path $database)) { New-Item -ItemType File -Path $database | Out-Null }

$running = Get-RunningSupervisor
if ($running -and $Rebuild) { & (Join-Path $here 'stop.ps1'); $running = $null }

if (-not $running) {
    Write-Host '==> Database migrations'
    Invoke-Checked $php @('artisan', 'migrate', '--force', '--env=production', '--no-interaction') $backend
    Invoke-Checked $php @('artisan', 'db:seed', '--force', '--env=production', '--no-interaction') $backend

    if ($Rebuild -or -not (Test-Path (Join-Path $www 'index.html'))) {
        Write-Host '==> Building the website'
        if (-not (Test-Path (Join-Path $frontend 'node_modules'))) { Invoke-Checked 'npm.cmd' @('ci') $frontend }
        # "/" = same origin: the API is served from the same link as the website.
        $env:VITE_API_BASE_URL = '/'
        $env:VITE_APP_ENV = 'production'
        try { Invoke-Checked 'npm.cmd' @('run', 'build', '--', '--outDir', $www, '--emptyOutDir') $frontend }
        finally { Remove-Item Env:VITE_API_BASE_URL, Env:VITE_APP_ENV -ErrorAction SilentlyContinue }
    }

    Write-Host '==> Starting'
    Remove-Item (Join-Path $runtime 'url.txt') -ErrorAction SilentlyContinue
    Start-Process powershell.exe -WindowStyle Hidden -ArgumentList @(
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$(Join-Path $here 'run.ps1')`"")
}

if ($Install) {
    $action = New-ScheduledTaskAction -Execute 'powershell.exe' `
        -Argument "-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File `"$(Join-Path $here 'run.ps1')`""
    $trigger = New-ScheduledTaskTrigger -AtLogOn -User $env:USERNAME
    $taskSettings = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
        -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew
    Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $taskSettings `
        -Description 'Runs EDU Test on this computer with a public link' -Force | Out-Null
    Write-Host 'Automatic start at sign-in: on'
}

Write-Host '==> Waiting for the public link'
$urlFile = Join-Path $runtime 'url.txt'
for ($i = 0; $i -lt 60 -and -not (Test-Path $urlFile); $i++) { Start-Sleep -Seconds 1 }
if (-not (Test-Path $urlFile)) { throw "No link yet. See $runtime\logs\tunnel.log" }
$url = (Get-Content $urlFile -Raw).Trim()

$healthy = $false
for ($i = 0; $i -lt 30 -and -not $healthy; $i++) {
    try { $healthy = (Invoke-WebRequest "http://127.0.0.1:$Port/up" -UseBasicParsing -TimeoutSec 10).StatusCode -eq 200 }
    catch { Start-Sleep -Seconds 1 }
}

Write-Host ''
Write-Host "  Link:   $url" -ForegroundColor Green
Write-Host "  Local:  http://localhost:$Port"
if (Test-Path (Join-Path $runtime 'superadmin.txt')) { Get-Content (Join-Path $runtime 'superadmin.txt') | ForEach-Object { Write-Host "  $_" } }
if (-not $healthy) { Write-Host "  Warning: the API did not answer yet. Logs: $runtime\logs" -ForegroundColor Yellow }
Write-Host ''
Write-Host 'Keep the computer on and awake (Settings > System > Power: Sleep = Never).'
try { Set-Clipboard -Value $url } catch { }
