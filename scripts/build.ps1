# Builds the project in the Docker container: composer install, propel config/sql/model, unit tests.
# Uses the running 'app' container if there is one, otherwise a temporary container
# (no database needed for the build).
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
if ($running) {
    Write-Host "=== composer build (running container) ===" -ForegroundColor Cyan
    docker compose exec -T app composer build
} else {
    Write-Host "=== composer build (temporary container) ===" -ForegroundColor Cyan
    docker compose run --rm --no-deps app composer build
}
$exitCode = $LASTEXITCODE

if ($exitCode -eq 0) {
    Write-Host "`n=== Build successful ===" -ForegroundColor Green
} else {
    Write-Host "`n=== Build FAILED (exit code $exitCode) ===" -ForegroundColor Red
}
exit $exitCode
