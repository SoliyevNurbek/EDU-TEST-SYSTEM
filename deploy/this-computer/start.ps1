<#
.SYNOPSIS
    Runs the full EDU Test on this computer and prints a public https link.

.DESCRIPTION
        start.ps1               start (first run also sets everything up) and show the link
        start.ps1 -Install      also start automatically at every Windows sign-in
        start.ps1 -Uninstall    remove the automatic start
        start.ps1 -Rebuild      rebuild the website after code changes, then restart
        start.ps1 -Hostname test.example.uz   permanent link on your domain (domain must be on Cloudflare)
        start.ps1 -QuickTunnel  back to a random *.trycloudflare.com link
        stop.ps1                stop
        backup.ps1              backup now (-List, -Restore <zip>); a daily one is made automatically

    Data lives in MySQL 8.4 (D:\Tools\mysql), data folder deploy\this-computer\data\mysql.
    Databases: edutest (this site), edutest_dev (development), edutest_test (tests).
    MySQL runs while EDU Test runs. Passwords: deploy\this-computer\data\mysql.json.
    Without -Hostname the link (https://<words>.trycloudflare.com) changes whenever the
    tunnel restarts, e.g. after a reboot. It works only while this computer is on and awake.
#>
[CmdletBinding()]
param(
    [switch] $Install,
    [switch] $Uninstall,
    [switch] $Rebuild,
    [string] $Hostname,
    [switch] $QuickTunnel,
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
$data = Join-Path $here 'data'
$mysqlData = Join-Path $data 'mysql'
$mysqlSecrets = Join-Path $data 'mysql.json'
$mysqlConfig = Join-Path $runtime 'my.ini'
$envFile = Join-Path $backend '.env.production'
$taskName = 'EDU Test (this computer)'
New-Item -ItemType Directory -Force -Path $runtime, (Join-Path $runtime 'logs'), $data | Out-Null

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

function New-Password([int] $length = 20) {
    return -join ((48..57) + (65..90) + (97..122) | Get-Random -Count $length | ForEach-Object { [char] $_ })
}

function ConvertTo-ForwardSlash([string] $path) { return $path -replace '\\', '/' }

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
$mysqld = Find-Tool 'mysqld' @('D:\Tools\mysql\bin\mysqld.exe', (Join-Path $here 'bin\mysql\bin\mysqld.exe'))
$mysqlBin = Split-Path $mysqld
$settings = @{
    Php = $php
    Mysqld = $mysqld
    MysqlAdmin = Join-Path $mysqlBin 'mysqladmin.exe'
    MysqlConfig = $mysqlConfig
    Caddy = Find-Tool 'caddy' @('D:\Tools\caddy\caddy.exe', (Join-Path $here 'bin\caddy.exe'))
    Cloudflared = Find-Tool 'cloudflared' @('D:\Tools\cloudflared\cloudflared.exe', (Join-Path $here 'bin\cloudflared.exe'))
    Workers = $Workers
    Port = $Port
}
$settings | ConvertTo-Json | Set-Content -Path (Join-Path $runtime 'settings.json') -Encoding ASCII

# --- MySQL: small, local only (127.0.0.1), one server for all three databases --------
if (-not (Test-Path $mysqlSecrets)) {
    @{ Root = (New-Password); App = (New-Password) } | ConvertTo-Json | Set-Content -Path $mysqlSecrets -Encoding ASCII
}
$secrets = Get-Content $mysqlSecrets -Raw | ConvertFrom-Json
@(
    '[mysqld]'
    "basedir=$(ConvertTo-ForwardSlash (Split-Path $mysqlBin))"
    "datadir=$(ConvertTo-ForwardSlash $mysqlData)"
    "log-error=$(ConvertTo-ForwardSlash (Join-Path $runtime 'logs\mysql.err'))"
    'bind-address=127.0.0.1'
    'port=3306'
    'mysqlx=OFF'
    'skip-name-resolve'
    'character-set-server=utf8mb4'
    'collation-server=utf8mb4_unicode_ci'
    'performance_schema=OFF'
    # No replication here: no binary log. Flush the redo log once a second instead of at
    # every commit (much faster on a hard disk; a power cut can lose the last ~1 s).
    'skip-log-bin'
    'innodb_flush_log_at_trx_commit=2'
    'max_connections=60'
    'innodb_buffer_pool_size=128M'
    'innodb_log_buffer_size=8M'
    'table_open_cache=400'
    'tmp_table_size=16M'
    'max_heap_table_size=16M'
    ''
    '[client]'
    'host=127.0.0.1'
    'port=3306'
    'user=root'
    "password=$($secrets.Root)"
) | Set-Content -Path $mysqlConfig -Encoding ASCII

if (-not (Test-Path $mysqlData)) {
    Write-Host '==> First run: creating the MySQL databases'
    $setup = Join-Path $runtime 'mysql-setup.sql'
    $statements = @(
        "ALTER USER 'root'@'localhost' IDENTIFIED BY '$($secrets.Root)';"
        # skip-name-resolve: TCP clients arrive as 127.0.0.1, which 'localhost' does not match.
        "CREATE USER 'root'@'127.0.0.1' IDENTIFIED BY '$($secrets.Root)';"
        "GRANT ALL PRIVILEGES ON *.* TO 'root'@'127.0.0.1' WITH GRANT OPTION;"
        "CREATE USER 'edutest'@'127.0.0.1' IDENTIFIED BY '$($secrets.App)';"
        "CREATE USER 'edutest'@'localhost' IDENTIFIED BY '$($secrets.App)';"
    )
    foreach ($name in @('edutest', 'edutest_dev', 'edutest_test')) {
        $statements += "CREATE DATABASE ``$name`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
        $statements += "GRANT ALL PRIVILEGES ON ``$name``.* TO 'edutest'@'127.0.0.1', 'edutest'@'localhost';"
    }
    $statements | Set-Content -Path $setup -Encoding ASCII
    try {
        & $mysqld "--defaults-file=$mysqlConfig" --initialize-insecure "--init-file=$(ConvertTo-ForwardSlash $setup)"
        if ($LASTEXITCODE -ne 0) { throw "MySQL initialization failed. See $runtime\logs\mysql.err" }
    }
    finally { Remove-Item $setup -ErrorAction SilentlyContinue }
}

# --- First run: separate production settings -----------------------------------------
if (-not (Test-Path $envFile)) {
    Write-Host '==> First run: creating backend\.env.production'
    Push-Location $backend
    try { $appKey = (& $php artisan key:generate --show).Trim() } finally { Pop-Location }
    $password = New-Password 16
    $values = [ordered] @{
        APP_NAME = '"EDU Test"'; APP_ENV = 'production'; APP_KEY = $appKey; APP_DEBUG = 'false'
        APP_URL = "http://localhost:$Port"; FRONTEND_URL = "http://localhost:$Port"
        LOG_CHANNEL = 'daily'; LOG_LEVEL = 'warning'; BCRYPT_ROUNDS = '10'
        SANCTUM_STATEFUL_DOMAINS = "*.trycloudflare.com,localhost:$Port,127.0.0.1:$Port"
        CORS_ALLOWED_ORIGINS = "http://localhost:$Port"
        SESSION_DRIVER = 'file'; SESSION_SECURE_COOKIE = 'false'; SESSION_DOMAIN = 'null'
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

function Set-EnvValue([string] $key, [string] $value) {
    $lines = @(Get-Content $envFile -Encoding UTF8)
    $found = $false
    $lines = $lines | ForEach-Object { if ($_ -match "^$key=") { $found = $true; "$key=$value" } else { $_ } }
    if (-not $found) { $lines += "$key=$value" }
    [IO.File]::WriteAllLines($envFile, [string[]] $lines)
}

function Remove-EnvValue([string] $key) {
    $lines = @(Get-Content $envFile -Encoding UTF8) | Where-Object { $_ -notmatch "^$key=" }
    [IO.File]::WriteAllLines($envFile, [string[]] $lines)
}

# Always point the site at the local MySQL (older installs used SQLite).
$database = [ordered] @{
    DB_CONNECTION = 'mysql'; DB_HOST = '127.0.0.1'; DB_PORT = '3306'; DB_DATABASE = 'edutest'
    DB_USERNAME = 'edutest'; DB_PASSWORD = $secrets.App
}
foreach ($key in $database.Keys) { Set-EnvValue $key $database[$key] }
foreach ($key in @('DB_BUSY_TIMEOUT', 'DB_JOURNAL_MODE', 'DB_SYNCHRONOUS', 'DB_TRANSACTION_MODE')) { Remove-EnvValue $key }

# --- Permanent link: a named Cloudflare tunnel on your own (sub)domain ---------------
$tunnelFile = Join-Path $runtime 'tunnel.json'
$tunnelName = 'edutest'
function Get-NamedTunnel {
    $json = & $settings.Cloudflared tunnel list --name $tunnelName --output json 2> $null
    if ($LASTEXITCODE -ne 0 -or -not $json) { return $null }
    return @(($json -join "`n") | ConvertFrom-Json) | Select-Object -First 1
}

if ($Hostname) {
    $Hostname = $Hostname.Trim().ToLower() -replace '^https?://', '' -replace '/.*$', ''
    if (-not (Test-Path (Join-Path $HOME '.cloudflared\cert.pem'))) {
        Write-Host '==> Cloudflare login: in the browser choose your domain and press Authorize' -ForegroundColor Yellow
        Invoke-Checked $settings.Cloudflared @('tunnel', 'login') $here
    }
    if (-not (Get-NamedTunnel)) { Invoke-Checked $settings.Cloudflared @('tunnel', 'create', $tunnelName) $here }
    $tunnel = Get-NamedTunnel
    if (-not $tunnel) { throw "Could not create the Cloudflare tunnel '$tunnelName'." }
    $credentials = Join-Path $HOME ".cloudflared\$($tunnel.id).json"
    if (-not (Test-Path $credentials)) {
        throw "Tunnel '$tunnelName' exists but $credentials is missing. Delete it (cloudflared tunnel delete $tunnelName) and run again."
    }
    Write-Host "==> DNS: $Hostname -> tunnel $tunnelName"
    Invoke-Checked $settings.Cloudflared @('tunnel', 'route', 'dns', '--overwrite-dns', $tunnelName, $Hostname) $here
    @{ Name = $tunnelName; Hostname = $Hostname; Credentials = $credentials } | ConvertTo-Json |
        Set-Content -Path $tunnelFile -Encoding ASCII
    Set-EnvValue 'SANCTUM_STATEFUL_DOMAINS' "$Hostname,*.trycloudflare.com,localhost:$Port,127.0.0.1:$Port"
}
if ($QuickTunnel) { Remove-Item $tunnelFile -ErrorAction SilentlyContinue }

$running = Get-RunningSupervisor
if ($running -and ($Rebuild -or $Hostname -or $QuickTunnel)) { & (Join-Path $here 'stop.ps1'); $running = $null }

if (-not $running) {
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

    Write-Host '==> Waiting for MySQL'
    $ready = $false
    for ($i = 0; $i -lt 90 -and -not $ready; $i++) {
        & $settings.MysqlAdmin "--defaults-file=$mysqlConfig" ping --silent 2> $null | Out-Null
        $ready = $LASTEXITCODE -eq 0
        if (-not $ready) { Start-Sleep -Seconds 1 }
    }
    if (-not $ready) { throw "MySQL did not start. See $runtime\logs\mysql.err" }

    Write-Host '==> Database migrations'
    Invoke-Checked $php @('artisan', 'migrate', '--force', '--env=production', '--no-interaction') $backend
    Invoke-Checked $php @('artisan', 'db:seed', '--force', '--env=production', '--no-interaction') $backend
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
