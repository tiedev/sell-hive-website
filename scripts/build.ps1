# Builds the project in the Docker container: composer install, propel config/sql/model, unit tests.
# Then builds the frontend (npm install, type check, vite build into frontend/dist) in a node container.
# Then copies vendor to backend/public/vendor on Windows for IntelliJ (scripts/sync-vendor.ps1).
# Starts the 'app' container if it is not running (without the database - not needed for the build).
#
# usage: powershell -NoProfile -ExecutionPolicy Bypass -File scripts/build.ps1

# exit codes of docker are checked explicitly ('Stop' would abort on any stderr output in PowerShell 5.1)
$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)

docker info *> $null
if ($LASTEXITCODE -ne 0) {
    Write-Host "Docker is not running. Please start Docker Desktop (or run configuration 'Local: Start')." -ForegroundColor Red
    exit 1
}

$running = docker compose ps --status running --quiet app
if (-not $running) {
    Write-Host "=== Start app container (without database) ===" -ForegroundColor Cyan
    docker compose up -d --no-deps --build app
    if ($LASTEXITCODE -ne 0) {
        Write-Host "`n=== Build FAILED: app container could not be started ===" -ForegroundColor Red
        exit 1
    }
}

Write-Host "=== composer build ===" -ForegroundColor Cyan
docker compose exec -T app composer build
$exitCode = $LASTEXITCODE

Write-Host "`n=== frontend build (type check + vite build) ===" -ForegroundColor Cyan
docker compose run --rm -T --no-deps frontend sh -c "npm install --no-audit --no-fund && npm run build"
if ($exitCode -eq 0) { $exitCode = $LASTEXITCODE }

# also after a failed build: dependencies may have been installed already
Write-Host "`n=== Sync vendor for IntelliJ ===" -ForegroundColor Cyan
& powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'sync-vendor.ps1')

if ($exitCode -eq 0) {
    Write-Host "`n=== Build successful ===" -ForegroundColor Green
} else {
    Write-Host "`n=== Build FAILED (exit code $exitCode) ===" -ForegroundColor Red
}
exit $exitCode
