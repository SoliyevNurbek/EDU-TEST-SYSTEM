# Stops everything run.ps1 started. Data stays in MySQL (deploy\this-computer\data\mysql).
$runtime = Join-Path $PSScriptRoot 'runtime'
$pidFile = Join-Path $runtime 'pids.json'
if (-not (Test-Path $pidFile)) { Write-Host 'EDU Test is not running.'; return }
$pids = Get-Content $pidFile -Raw | ConvertFrom-Json
# The supervisor first and alone (no /T: that would also kill MySQL), so it restarts
# nothing; then the app processes; MySQL last, with a clean shutdown.
if ($pids.run) { & taskkill.exe /PID $pids.run /F 2>&1 | Out-Null }
foreach ($name in @($pids.PSObject.Properties.Name | Where-Object { $_ -notin @('run', 'mysql') })) {
    $id = $pids.$name
    if ($id) { & taskkill.exe /PID $id /T /F 2>&1 | Out-Null }
}
if ($pids.mysql) {
    # A clean shutdown, so MySQL does not need crash recovery on the next start.
    # On Windows mysqld runs as a monitor process ($pids.mysql) plus the server (its child).
    $settings = Get-Content (Join-Path $runtime 'settings.json') -Raw | ConvertFrom-Json
    $server = @(Get-CimInstance Win32_Process -Filter "ParentProcessId=$($pids.mysql) AND Name='mysqld.exe'" |
        ForEach-Object { Get-Process -Id $_.ProcessId -ErrorAction SilentlyContinue })
    $mysql = @(Get-Process -Id $pids.mysql -ErrorAction SilentlyContinue) + $server
    $output = & $settings.MysqlAdmin "--defaults-file=$($settings.MysqlConfig)" shutdown 2>&1
    if ($LASTEXITCODE -ne 0) { Write-Host "MySQL clean shutdown failed: $output" -ForegroundColor Yellow }
    foreach ($process in $mysql) {
        if (-not $process.WaitForExit(60000)) { & taskkill.exe /PID $process.Id /T /F 2>&1 | Out-Null }
    }
}
Remove-Item $pidFile, (Join-Path $runtime 'url.txt') -ErrorAction SilentlyContinue
Write-Host 'EDU Test stopped.'
