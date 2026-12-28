param([switch]$EnableRemoteWrites)
$ErrorActionPreference = 'Stop'
Set-Location (Join-Path $PSScriptRoot '..')
$env:ERP_WRITES_ENABLED = if ($EnableRemoteWrites) { 'true' } else { 'false' }
if ($EnableRemoteWrites) {
    Write-Warning 'Remote writes enabled for this worker process. Stop other ERP workers first.'
    if ((Read-Host 'Type ENABLE to continue') -cne 'ENABLE') { exit 1 }
}
php artisan config:clear
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
# Bounded worker lifetime; restart only on normal exit. Ctrl+C stops the launcher.
while ($true) {
    php artisan queue:work database --queue=erp --tries=1 --timeout=180 --sleep=3 --max-time=3600
    if ($LASTEXITCODE -ne 0) { throw 'ERP worker exited abnormally. Inspect before restarting.' }
    Start-Sleep -Seconds 3
}
