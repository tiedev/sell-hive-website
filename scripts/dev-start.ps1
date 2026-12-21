# Initializes and starts the local Docker environment, then opens the important pages.
# Safe to run repeatedly: the database is only initialized if it has no tables yet.
#
# usage: powershell -NoProfile -ExecutionPolicy Bypass -File scripts/dev-start.ps1 [-NoBrowser]

param([switch] $NoBrowser)

# exit codes of docker are checked explicitly ('Stop' would abort on any stderr output in PowerShell 5.1)
$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)

function Invoke-Step([string] $title, [scriptblock] $command) {
    Write-Host "`n=== $title ===" -ForegroundColor Cyan
    & $command
    if ($LASTEXITCODE -ne 0) {
        Write-Host "FAILED: $title (exit code $LASTEXITCODE)" -ForegroundColor Red
        exit $LASTEXITCODE
    }
}

# --- Docker Desktop ---------------------------------------------------------
docker info *> $null
if ($LASTEXITCODE -ne 0) {
    Write-Host 'Docker is not running, starting Docker Desktop ...' -ForegroundColor Yellow
    docker desktop start --timeout 180
    docker info *> $null
    if ($LASTEXITCODE -ne 0) {
        Write-Host 'Docker Desktop could not be started. Please start it manually and run again.' -ForegroundColor Red
        exit 1
    }
}

# --- containers ---------------------------------------------------------------
Invoke-Step 'Start containers' { docker compose up -d --build --wait }

# --- build ----------------------------------------------------------------------
Invoke-Step 'Install dependencies' { docker compose exec -T app composer install }
Invoke-Step 'Generate propel config and model' { docker compose exec -T app composer propel:build }
Invoke-Step 'Sync vendor for IntelliJ' { & powershell -NoProfile -ExecutionPolicy Bypass -File (Join-Path $PSScriptRoot 'sync-vendor.ps1') }

# --- database -------------------------------------------------------------------
$tableCount = docker compose exec -T db mariadb -uroot -proot -N -e `
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = 'sellhive'"
if ([int]"$tableCount".Trim() -eq 0) {
    Invoke-Step 'Initialize empty database' { docker compose exec -T app composer db:init }
} else {
    Write-Host "`n=== Database already initialized ($("$tableCount".Trim()) tables) ===" -ForegroundColor Cyan
}

# --- open pages -------------------------------------------------------------------
$frontendPort  = if ($env:FRONTEND_PORT)  { $env:FRONTEND_PORT }  else { '5173' }
$cashpointPort = if ($env:CASHPOINT_PORT) { $env:CASHPOINT_PORT } else { '5174' }
$appPort       = if ($env:APP_PORT)       { $env:APP_PORT }       else { '8080' }
$mailpitPort   = if ($env:MAILPIT_PORT)   { $env:MAILPIT_PORT }   else { '8025' }
$pmaPort       = if ($env:PMA_PORT)       { $env:PMA_PORT }       else { '8081' }

$pages = [ordered]@{
    'Website'    = "http://localhost:$frontendPort"
    'Cashpoint'  = "http://localhost:$cashpointPort"
    'API docs'   = "http://localhost:$appPort/backend/api"
    'Mailpit'    = "http://localhost:$mailpitPort"
    'phpMyAdmin' = "http://localhost:$pmaPort"
}

Write-Host "`n=== Ready ===" -ForegroundColor Green
foreach ($page in $pages.GetEnumerator()) {
    Write-Host ("{0,-11} {1}" -f $page.Key, $page.Value)
    if (-not $NoBrowser) { Start-Process $page.Value }
}
Write-Host "`nAdmin login: mail 'admin', password 'admin'"
Write-Host "Live logs:   docker compose logs -f app   (or run configuration 'Local: Logs')"
Write-Host "Frontend:    the dev servers install their npm packages on the first start - website and cashpoint may need a minute"
