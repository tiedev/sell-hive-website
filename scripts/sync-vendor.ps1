# Copies backend/public/vendor from the Docker volume of the 'app' container to backend/public/vendor on Windows,
# so IntelliJ knows the libraries (autocompletion, debugging into libraries).
#
# The application itself uses the volume (fast); the copy on Windows is only for the IDE.
# Only copies if the installed packages changed (vendor/composer/installed.json differs).
# Requires the 'app' container to be running. Called by dev-start.ps1 and build.ps1.
#
# usage: powershell -NoProfile -ExecutionPolicy Bypass -File scripts/sync-vendor.ps1 [-Force]

param([switch] $Force)

$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)

$hostVendor = Join-Path (Get-Location) 'backend\public\vendor'
$hostInstalled = Join-Path $hostVendor 'composer\installed.json'

# output: "<hash>  <file>" (no quotes in the command: PowerShell 5.1 mangles them for native programs)
$sha1Output = docker compose exec -T app sha1sum /app/backend/public/vendor/composer/installed.json 2>$null
if ($LASTEXITCODE -ne 0 -or -not $sha1Output) {
    Write-Host "vendor sync: no vendor in the container yet (run composer install first)" -ForegroundColor Yellow
    exit 0
}
$containerHash = ("$sha1Output".Trim() -split '\s+')[0].ToLower()

$hostHash = if (Test-Path $hostInstalled) { (Get-FileHash $hostInstalled -Algorithm SHA1).Hash.ToLower() } else { '' }

if (-not $Force -and $hostHash -eq $containerHash) {
    Write-Host "vendor sync: backend/public/vendor for IntelliJ is up to date"
    exit 0
}

Write-Host "vendor sync: copying vendor from the container to backend/public/vendor for IntelliJ ..."
$start = Get-Date

# remove the content only - the directory itself is the mount point of the volume
New-Item -ItemType Directory -Force $hostVendor | Out-Null
Get-ChildItem $hostVendor -Force | Remove-Item -Recurse -Force

docker compose cp app:/app/backend/public/vendor/. backend/public/vendor 2>&1 | Out-Null
if ($LASTEXITCODE -ne 0) {
    Write-Host "vendor sync FAILED (docker compose cp exit code $LASTEXITCODE)" -ForegroundColor Red
    exit $LASTEXITCODE
}

Write-Host ("vendor sync: done in {0:N1} s" -f ((Get-Date) - $start).TotalSeconds)
exit 0
