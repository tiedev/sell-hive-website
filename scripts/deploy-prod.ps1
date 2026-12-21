# Production build & deployment:
#   1. checks (Docker, .env.prod, git state) and confirmation
#   2. copies the project into build/prod (the working directory stays untouched)
#   3. builds it there: composer install --no-dev, propel config/sql/model with the production database,
#      the frontend (vite build) and the web version of the cashpoint app (vite build; APK and EXE are not built
#      here: run configuration 'Package: Cashpoint App')
#   4. assembles the website in build/prod/web: the frontend in the root, the REST API (build/prod/backend/public)
#      in backend/, the cashpoint app in cashpoint/
#   5. uploads build/prod/web to the web server via FTP(S) - only new / changed files, nothing is deleted
#
# Configuration: .env.prod (template: .env.prod.dist)
#
# usage: powershell -NoProfile -ExecutionPolicy Bypass -File scripts/deploy-prod.ps1 [-DryRun] [-EnvFile <path>]
#   -DryRun   build, but only show what would be uploaded (no confirmation needed)
#   -EnvFile  other configuration file than .env.prod

param(
    [switch] $DryRun,
    [string] $EnvFile = '.env.prod'
)

# exit codes of docker are checked explicitly ('Stop' would abort on any stderr output in PowerShell 5.1)
$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

function Stop-Deployment([string] $message) {
    Write-Host "`nABORTED: $message" -ForegroundColor Red
    exit 1
}

function Invoke-Step([string] $title, [scriptblock] $command) {
    Write-Host "`n=== $title ===" -ForegroundColor Cyan
    & $command
    if ($LASTEXITCODE -ne 0) {
        Stop-Deployment "$title failed (exit code $LASTEXITCODE)"
    }
}

# robocopy: exit codes below 8 mean success; -Merge keeps files in the target that are not in the source
function Copy-Directory([string] $source, [string] $target, [string[]] $excludeDirs = @(), [string[]] $excludeFiles = @(), [switch] $Merge) {
    $arguments = @($source, $target, $(if ($Merge) { '/E' } else { '/MIR' }), '/NFL', '/NDL', '/NJH', '/NJS', '/NP')
    if ($excludeDirs) { $arguments += '/XD'; $arguments += $excludeDirs }
    if ($excludeFiles) { $arguments += '/XF'; $arguments += $excludeFiles }
    robocopy @arguments | Out-Null
    if ($LASTEXITCODE -ge 8) {
        Stop-Deployment "copying $source failed (robocopy exit code $LASTEXITCODE)"
    }
    $global:LASTEXITCODE = 0
}

# --- checks -----------------------------------------------------------------------------
Write-Host "=== Checks ===" -ForegroundColor Cyan

docker info *> $null
if ($LASTEXITCODE -ne 0) {
    Stop-Deployment "Docker is not running. Please start Docker Desktop (or run configuration 'Local: Start')."
}

if (-not (Test-Path $EnvFile)) {
    Stop-Deployment "$EnvFile not found. Copy .env.prod.dist to .env.prod and fill in the values."
}

# read env file (KEY=VALUE, comments, optional quotes)
$envValues = @{}
foreach ($line in Get-Content $EnvFile) {
    if ($line -match '^\s*([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$') {
        $envValues[$Matches[1]] = $Matches[2].Trim().Trim("'").Trim('"')
    }
}

$required = 'DB_DSN', 'DB_USER', 'DB_PASSWORD', 'DB_CONNECTION_CLASS', 'FTP_HOST', 'FTP_USER', 'FTP_PASSWORD', 'FTP_REMOTE_DIR'
$missing = $required | Where-Object { -not $envValues[$_] -or $envValues[$_] -match 'need2configure' }
if ($missing) {
    Stop-Deployment "please configure in ${EnvFile}: $($missing -join ', ')"
}

$ftpSsl = if ($envValues['FTP_SSL']) { $envValues['FTP_SSL'] } else { 'true' }
$ftpPort = if ($envValues['FTP_PORT']) { $envValues['FTP_PORT'] } else { '21' }
$protocol = if ($ftpSsl -eq 'true') { 'ftps' } else { 'ftp (UNENCRYPTED)' }

# git state: deploy what is in the working directory, but warn about uncommitted changes
$commit = (git rev-parse --short HEAD 2>$null)
$branch = (git rev-parse --abbrev-ref HEAD 2>$null)
$changes = @(git status --porcelain 2>$null)

Write-Host "Version:  $branch @ $commit"
if ($changes.Count -gt 0) {
    Write-Host "WARNING:  $($changes.Count) uncommitted change(s) - they WILL be deployed:" -ForegroundColor Yellow
    $changes | Select-Object -First 15 | ForEach-Object { Write-Host "          $_" -ForegroundColor Yellow }
    if ($changes.Count -gt 15) { Write-Host "          ..." -ForegroundColor Yellow }
}
Write-Host "Database: $($envValues['DB_DSN'])"
Write-Host "Target:   ${protocol}://$($envValues['FTP_USER'])@$($envValues['FTP_HOST']):$ftpPort$($envValues['FTP_REMOTE_DIR'])"

if ($DryRun) {
    Write-Host "Mode:     DRY RUN - nothing is uploaded" -ForegroundColor Green
} else {
    Write-Host ""
    $answer = Read-Host "Deploy to PRODUCTION? Type 'deploy' to continue"
    if ($answer -ne 'deploy') {
        Stop-Deployment 'not confirmed'
    }
}

# --- 1. copy project into build/prod -----------------------------------------------------------
Write-Host "`n=== Copy project to build/prod ===" -ForegroundColor Cyan
$buildDir = Join-Path $root 'build\prod'
$buildBackend = Join-Path $buildDir 'backend'
New-Item -ItemType Directory -Force (Join-Path $buildBackend 'public') | Out-Null

# local / generated / user data is not copied; vendor and bootstrap are kept in build/prod (faster installs)
Copy-Directory (Join-Path $root 'backend\public') (Join-Path $buildBackend 'public') `
    -excludeDirs 'vendor', 'twigcache', 'pdf' `
    -excludeFiles 'config.yaml', 'config.dev.yaml'
Copy-Directory (Join-Path $root 'backend\config') (Join-Path $buildBackend 'config') -excludeFiles 'propel.xml'
Copy-Directory (Join-Path $root 'backend\scripts') (Join-Path $buildBackend 'scripts')
# node_modules is kept in build/prod/frontend (faster installs), dist is always built new
Copy-Directory (Join-Path $root 'frontend') (Join-Path $buildDir 'frontend') -excludeDirs 'node_modules', 'dist'
Remove-Item -Recurse -Force (Join-Path $buildDir 'frontend\dist') -ErrorAction SilentlyContinue
# cashpoint app: only the web app (no Android / Windows projects, no packages and signing key)
Copy-Directory (Join-Path $root 'cashpoint') (Join-Path $buildDir 'cashpoint') `
    -excludeDirs 'node_modules', 'dist', 'android', 'desktop', 'release', 'signing'
Remove-Item -Recurse -Force (Join-Path $buildDir 'cashpoint\dist') -ErrorAction SilentlyContinue
Copy-Item (Join-Path $root 'backend\composer.json'), (Join-Path $root 'backend\composer.lock') $buildBackend -Force
Write-Host "done."

# --- 2. production build -------------------------------------------------------------------------
Invoke-Step 'Production build (composer build:prod)' {
    docker compose --env-file $EnvFile --profile deploy run --rm --build prod-build composer build:prod
}

# make sure the production database is configured in the generated propel config
$propelConfig = Get-Content (Join-Path $buildBackend 'public\propel\config.php') -Raw
if ($propelConfig -notmatch [regex]::Escape("'dsn' => '$($envValues['DB_DSN'])'")) {
    Stop-Deployment 'generated backend/public/propel/config.php does not contain the production DB_DSN'
}

Invoke-Step 'Frontend build (npm ci, vite build)' {
    docker compose --env-file $EnvFile --profile deploy run --rm -T frontend-build
}

if (-not (Test-Path (Join-Path $buildDir 'frontend\dist\index.html'))) {
    Stop-Deployment 'frontend build produced no frontend/dist/index.html'
}

Invoke-Step 'Cashpoint app build (npm ci, vite build)' {
    docker compose --env-file $EnvFile --profile deploy run --rm -T cashpoint-build
}

if (-not (Test-Path (Join-Path $buildDir 'cashpoint\dist\index.html'))) {
    Stop-Deployment 'cashpoint app build produced no cashpoint/dist/index.html'
}

# --- 3. assemble the website ------------------------------------------------------------------------
# one origin for all parts (the PHP session cookie works without CORS, the camera of the cashpoint app needs https):
#   build/prod/web/            frontend (index.html, assets/, img/, data/, .htaccess)
#   build/prod/web/backend/    REST API, API docs (backend/api) and generated PDFs (backend/pdf/, on the server only)
#   build/prod/web/cashpoint/  cashpoint app in the browser: https://<website>/cashpoint/
Write-Host "`n=== Assemble the website in build/prod/web ===" -ForegroundColor Cyan
$web = Join-Path $buildDir 'web'
# /MIR keeps the excluded directories of the other parts in the target
Copy-Directory (Join-Path $buildDir 'frontend\dist') $web -excludeDirs 'backend', 'cashpoint'
Copy-Directory (Join-Path $buildBackend 'public') (Join-Path $web 'backend')
$cashpoint = Join-Path $web 'cashpoint'
Copy-Directory (Join-Path $buildDir 'cashpoint\dist') $cashpoint
# the decoder of the scanner (WebAssembly) needs its MIME type, not every web server knows it
Set-Content -Path (Join-Path $cashpoint '.htaccess') -Encoding ascii -Value 'AddType application/wasm .wasm'
Write-Host "done."

# --- 4. upload ---------------------------------------------------------------------------------------
$uploadArgs = @()
if ($DryRun) { $uploadArgs += '--dry-run' }

Invoke-Step $(if ($DryRun) { 'Upload (DRY RUN - shows what would be uploaded)' } else { 'Upload via FTP' }) {
    docker compose --env-file $EnvFile --profile deploy run --rm --build ftp-upload sh /ftp-upload.sh @uploadArgs
}

if ($DryRun) {
    Write-Host "`n=== Dry run finished - nothing was uploaded ===" -ForegroundColor Green
} else {
    Write-Host "`n=== Deployment finished ($branch @ $commit) ===" -ForegroundColor Green
}
