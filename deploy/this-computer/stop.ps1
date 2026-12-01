# Stops everything run.ps1 started. Data stays in backend\database\public.sqlite.
$pidFile = Join-Path $PSScriptRoot 'runtime\pids.json'
if (-not (Test-Path $pidFile)) { Write-Host 'EDU Test is not running.'; return }
$pids = Get-Content $pidFile -Raw | ConvertFrom-Json
# The supervisor first, so it does not restart the others.
$order = @('run') + @($pids.PSObject.Properties.Name | Where-Object { $_ -ne 'run' })
foreach ($name in $order) {
    $id = $pids.$name
    if ($id) { & taskkill.exe /PID $id /T /F 2>&1 | Out-Null }
}
Remove-Item $pidFile, (Join-Path $PSScriptRoot 'runtime\url.txt') -ErrorAction SilentlyContinue
Write-Host 'EDU Test stopped.'
