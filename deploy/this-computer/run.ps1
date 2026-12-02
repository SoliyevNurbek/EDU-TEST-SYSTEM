<#
    Keeps EDU Test running on this computer: MySQL, php-cgi workers, Caddy, queue worker,
    scheduler and a Cloudflare quick tunnel (public https://*.trycloudflare.com link),
    plus a daily backup (backup.ps1).
    Restarts anything that stops. Started hidden by start.ps1 or the logon task;
    stop.ps1 stops everything.
#>
$ErrorActionPreference = 'Stop'

$here = $PSScriptRoot
$repo = (Resolve-Path (Join-Path $here '..\..')).Path
$backend = Join-Path $repo 'backend'
$runtime = Join-Path $here 'runtime'
$logs = Join-Path $runtime 'logs'
New-Item -ItemType Directory -Force -Path $logs | Out-Null

$settings = Get-Content (Join-Path $runtime 'settings.json') -Raw | ConvertFrom-Json
$php = $settings.Php
$phpCgi = Join-Path (Split-Path $php) 'php-cgi.exe'
$workers = [int] $settings.Workers
$port = [int] $settings.Port
$envFile = Join-Path $backend '.env.production'
$urlFile = Join-Path $runtime 'url.txt'
$pidFile = Join-Path $runtime 'pids.json'

function Write-RunLog([string] $message) {
    Add-Content -Path (Join-Path $logs 'run.log') -Value ('{0:yyyy-MM-dd HH:mm:ss}  {1}' -f (Get-Date), $message) -Encoding UTF8
}

function Set-EnvValue([string] $key, [string] $value) {
    $lines = @(Get-Content $envFile -Encoding UTF8)
    $found = $false
    $lines = $lines | ForEach-Object { if ($_ -match "^$key=") { $found = $true; "$key=$value" } else { $_ } }
    if (-not $found) { $lines += "$key=$value" }
    [IO.File]::WriteAllLines($envFile, [string[]] $lines)
}

# Children inherit these.
$env:APP_ENV = 'production'
$env:PHP_FCGI_MAX_REQUESTS = '0'
$env:EDUTEST_PORT = "$port"
$env:EDUTEST_BACKEND_PUBLIC = (Join-Path $backend 'public') -replace '\\', '/'
$env:EDUTEST_WWW = (Join-Path $here 'www') -replace '\\', '/'
$env:EDUTEST_FASTCGI = ((1..$workers) | ForEach-Object { "127.0.0.1:$(9100 + $_)" }) -join ' '

$phpIni = @('-d', 'zend_extension=opcache', '-d', 'opcache.enable=1', '-d', 'opcache.memory_consumption=64',
    '-d', 'opcache.max_accelerated_files=20000', '-d', 'opcache.validate_timestamps=1', '-d', 'opcache.revalidate_freq=2',
    '-d', 'memory_limit=256M', '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=25M', '-d', 'expose_php=0')

$children = [ordered] @{}
# MySQL first: the others need it (Start-MySql waits until it answers).
$children['mysql'] = @{ File = $settings.Mysqld; Args = @("--defaults-file=$($settings.MysqlConfig)"); Dir = $runtime }
for ($i = 1; $i -le $workers; $i++) {
    $children["php$i"] = @{ File = $phpCgi; Args = @('-b', "127.0.0.1:$(9100 + $i)") + $phpIni; Dir = Join-Path $backend 'public' }
}
$children['caddy'] = @{ File = $settings.Caddy; Args = @('run', '--config', (Join-Path $here 'Caddyfile'), '--adapter', 'caddyfile'); Dir = $here }
$children['queue'] = @{ File = $php; Args = $phpIni + @('artisan', 'queue:work', '--env=production', '--sleep=3', '--tries=3', '--backoff=10', '--max-time=3600', '--memory=128'); Dir = $backend }
$children['scheduler'] = @{ File = $php; Args = $phpIni + @('artisan', 'schedule:work', '--env=production'); Dir = $backend }
# A named tunnel (start.ps1 -Hostname) gives a permanent link; otherwise a random quick-tunnel link.
$tunnelFile = Join-Path $runtime 'tunnel.json'
$named = $null
if (Test-Path $tunnelFile) { $named = Get-Content $tunnelFile -Raw | ConvertFrom-Json }
$tunnelArgs = @('tunnel', '--no-autoupdate', '--protocol', 'http2', '--url', "http://127.0.0.1:$port")
if ($named) { $tunnelArgs += @('run', '--credentials-file', $named.Credentials, $named.Name) }
$children['tunnel'] = @{ File = $settings.Cloudflared; Args = $tunnelArgs; Dir = $here }

$processes = @{}

function Start-Child([string] $name) {
    $child = $children[$name]
    $quoted = $child.Args | ForEach-Object { if ("$_" -match '\s') { "`"$_`"" } else { "$_" } }
    $processes[$name] = Start-Process -FilePath $child.File -ArgumentList $quoted -WorkingDirectory $child.Dir `
        -WindowStyle Hidden -PassThru `
        -RedirectStandardOutput (Join-Path $logs "$name.out.log") -RedirectStandardError (Join-Path $logs "$name.log")
    if ($name -eq 'tunnel') { Remove-Item $urlFile -ErrorAction SilentlyContinue }
}

function Save-Pids {
    $pids = @{ run = $PID }
    foreach ($name in $processes.Keys) { $pids[$name] = $processes[$name].Id }
    $pids | ConvertTo-Json | Set-Content -Path $pidFile -Encoding ASCII
}

function Update-TunnelUrl {
    if (Test-Path $urlFile) { return }
    $log = Join-Path $logs 'tunnel.log'
    if (-not (Test-Path $log)) { return }
    if ($named) {
        if (-not (Select-String -Path $log -Pattern 'Registered tunnel connection' -Quiet)) { return }
        $url = "https://$($named.Hostname)"
    }
    else {
        $match = Select-String -Path $log -Pattern 'https://[a-z0-9-]+\.trycloudflare\.com' | Select-Object -Last 1
        if (-not $match) { return }
        $url = $match.Matches[0].Value
    }
    Set-EnvValue 'APP_URL' $url
    Set-EnvValue 'FRONTEND_URL' $url
    Set-Content -Path $urlFile -Value $url -Encoding ASCII
    Write-RunLog "public link: $url"
}

function Wait-MySql {
    for ($i = 0; $i -lt 90; $i++) {
        & $settings.MysqlAdmin "--defaults-file=$($settings.MysqlConfig)" ping --silent 2> $null | Out-Null
        if ($LASTEXITCODE -eq 0) { return }
        Start-Sleep -Seconds 1
    }
    Write-RunLog 'mysql did not answer within 90 s (see logs\mysql.err)'
}

Write-RunLog 'starting'
Start-Child 'mysql'
Wait-MySql
foreach ($name in @($children.Keys | Where-Object { $_ -ne 'mysql' })) { Start-Child $name }
Save-Pids

# Daily backup (backup.ps1 -Daily does nothing when the newest is less than a day old).
# First check 10 minutes after start, then every hour.
$backup = $null
$nextBackupCheck = (Get-Date).AddMinutes(10)
function Start-DailyBackup {
    if ($script:backup -and -not $script:backup.HasExited) { return }
    $script:backup = Start-Process powershell.exe -WindowStyle Hidden -PassThru -ArgumentList @(
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$(Join-Path $here 'backup.ps1')`"", '-Daily') `
        -RedirectStandardOutput (Join-Path $logs 'backup.out.log') -RedirectStandardError (Join-Path $logs 'backup.err.log')
}

while ($true) {
    Start-Sleep -Seconds 3
    if ((Get-Date) -ge $nextBackupCheck) {
        $nextBackupCheck = (Get-Date).AddHours(1)
        try { Start-DailyBackup } catch { Write-RunLog "backup could not start: $_" }
    }
    $changed = $false
    foreach ($name in @($children.Keys)) {
        if ($processes[$name].HasExited) {
            Write-RunLog "$name exited ($($processes[$name].ExitCode)), restarting"
            Start-Sleep -Seconds 2
            Start-Child $name
            $changed = $true
        }
    }
    if ($changed) { Save-Pids }
    Update-TunnelUrl
}
