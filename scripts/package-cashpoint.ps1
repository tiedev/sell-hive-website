# Packages of the cashpoint app, built in Docker containers (nothing else to install):
#   1. web app (vite build) and Capacitor sync into the Android project
#   2. APK for Android (to install directly) and AAB (Android App Bundle, for the Google Play Console), Gradle,
#      signed with the key in cashpoint/signing - generated on the first run (for Play: the upload key)
#   3. EXE for Windows (Electron, NSIS installer)
# Result: cashpoint/release/sell-hive-kasse-<version>.apk, .aab and .exe; version 1.0.<number of commits>
#
# The first run takes a while (Android SDK, Gradle and Electron are downloaded into Docker volumes).
#
# usage: powershell -NoProfile -ExecutionPolicy Bypass -File scripts/package-cashpoint.ps1 [-SkipApk] [-SkipExe]
#   -SkipApk  no APK and AAB, -SkipExe  no EXE

param(
    [switch] $SkipApk,
    [switch] $SkipExe
)

# exit codes of docker are checked explicitly ('Stop' would abort on any stderr output in PowerShell 5.1)
$ErrorActionPreference = 'Continue'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$cashpoint = Join-Path $root 'cashpoint'
$release = Join-Path $cashpoint 'release'
$signing = Join-Path $cashpoint 'signing'

function Stop-Packaging([string] $message) {
    Write-Host "`nABORTED: $message" -ForegroundColor Red
    exit 1
}

function Invoke-Step([string] $title, [scriptblock] $command) {
    Write-Host "`n=== $title ===" -ForegroundColor Cyan
    & $command
    if ($LASTEXITCODE -ne 0) {
        Stop-Packaging "$title failed (exit code $LASTEXITCODE)"
    }
}

# --- checks and version -----------------------------------------------------------------------
docker info *> $null
if ($LASTEXITCODE -ne 0) {
    Stop-Packaging "Docker is not running. Please start Docker Desktop (or run configuration 'Local: Start')."
}

$count = (git rev-list --count HEAD 2>$null)
$commit = (git rev-parse --short HEAD 2>$null)
if (-not $count) {
    Stop-Packaging 'no git repository (the version is the number of commits)'
}
$version = "1.0.$count"
$changes = @(git status --porcelain 2>$null)

Write-Host "=== Cashpoint app $version ($commit) ===" -ForegroundColor Cyan
if ($changes.Count -gt 0) {
    Write-Host "WARNING: $($changes.Count) uncommitted change(s) are packaged as well (same version number)" -ForegroundColor Yellow
}
New-Item -ItemType Directory -Force $release | Out-Null

# --- 1. web app --------------------------------------------------------------------------------
Invoke-Step 'Web app (npm install, vite build, cap sync android)' {
    docker compose run --rm --no-deps -T cashpoint sh -c "npm install --no-audit --no-fund && npm run build && npx cap sync android"
}
if (-not (Test-Path (Join-Path $cashpoint 'dist\index.html'))) {
    Stop-Packaging 'the build produced no cashpoint/dist/index.html'
}

# --- 2. APK ------------------------------------------------------------------------------------
if (-not $SkipApk) {
    $keystore = Join-Path $signing 'release.jks'
    $properties = Join-Path $signing 'keystore.properties'

    if (-not (Test-Path $keystore)) {
        # first run: new signing key; every later APK must be signed with it (Android installs updates only then)
        New-Item -ItemType Directory -Force $signing | Out-Null
        $bytes = New-Object byte[] 24
        [System.Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($bytes)
        $password = -join ($bytes | ForEach-Object { $_.ToString('x2') })
        Set-Content -Path $properties -Encoding ascii -Value @("alias=sell-hive-kasse", "password=$password")
        $env:CASHPOINT_KEYSTORE_PASSWORD = $password
        Invoke-Step 'New signing key (cashpoint/signing)' {
            docker compose --profile package run --rm --build -T -e CASHPOINT_KEYSTORE_PASSWORD cashpoint-android `
                keytool -genkeypair -keystore /cashpoint/signing/release.jks -alias sell-hive-kasse -keyalg RSA `
                -keysize 4096 -validity 36500 -dname 'CN=Sell-Hive Kasse' `
                -storepass:env CASHPOINT_KEYSTORE_PASSWORD -keypass:env CASHPOINT_KEYSTORE_PASSWORD
        }
        Write-Host "IMPORTANT: keep a backup of cashpoint/signing (not versioned). Without it, installed apps" -ForegroundColor Yellow
        Write-Host "           can only be updated by uninstalling them (which deletes their offline data)." -ForegroundColor Yellow
    }

    $values = @{}
    foreach ($line in Get-Content $properties) {
        if ($line -match '^\s*([a-z]+)\s*=\s*(.*)$') { $values[$Matches[1]] = $Matches[2].Trim() }
    }
    if (-not $values['alias'] -or -not $values['password']) {
        Stop-Packaging "$properties needs alias=... and password=..."
    }
    $env:CASHPOINT_KEYSTORE = '/cashpoint/signing/release.jks'
    $env:CASHPOINT_KEY_ALIAS = $values['alias']
    $env:CASHPOINT_KEYSTORE_PASSWORD = $values['password']

    Invoke-Step 'APK and AAB (Gradle assembleRelease bundleRelease)' {
        docker compose --profile package run --rm --build -T `
            -e CASHPOINT_KEYSTORE -e CASHPOINT_KEY_ALIAS -e CASHPOINT_KEYSTORE_PASSWORD cashpoint-android `
            sh ./gradlew --no-daemon -q assembleRelease bundleRelease "-PcashpointVersionCode=$count" "-PcashpointVersionName=$version"
    }
    Remove-Item Env:CASHPOINT_KEYSTORE_PASSWORD

    $apk = Join-Path $cashpoint 'android\app\build\outputs\apk\release\app-release.apk'
    if (-not (Test-Path $apk)) {
        Stop-Packaging 'Gradle produced no app-release.apk'
    }
    Copy-Item $apk (Join-Path $release "sell-hive-kasse-$version.apk") -Force

    $aab = Join-Path $cashpoint 'android\app\build\outputs\bundle\release\app-release.aab'
    if (-not (Test-Path $aab)) {
        Stop-Packaging 'Gradle produced no app-release.aab'
    }
    Copy-Item $aab (Join-Path $release "sell-hive-kasse-$version.aab") -Force
}

# --- 3. EXE ------------------------------------------------------------------------------------
if (-not $SkipExe) {
    $desktopApp = Join-Path $cashpoint 'desktop\app'
    robocopy (Join-Path $cashpoint 'dist') $desktopApp /MIR /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) {
        Stop-Packaging "copying the web app into cashpoint/desktop/app failed (robocopy exit code $LASTEXITCODE)"
    }
    $global:LASTEXITCODE = 0

    Invoke-Step 'EXE (Electron, NSIS installer)' {
        docker compose --profile package run --rm -T cashpoint-desktop sh -c `
            "npm ci --no-audit --no-fund && npx electron-builder --win nsis --x64 --publish never -c.extraMetadata.version=$version"
    }

    $exe = Join-Path $cashpoint "desktop\out\sell-hive-kasse-$version.exe"
    if (-not (Test-Path $exe)) {
        Stop-Packaging "electron-builder produced no sell-hive-kasse-$version.exe"
    }
    Copy-Item $exe $release -Force
}

Write-Host "`n=== Packages in cashpoint/release ===" -ForegroundColor Green
Get-ChildItem $release -Filter "sell-hive-kasse-$version.*" | ForEach-Object {
    Write-Host ("  {0}  ({1:N1} MB)" -f $_.Name, ($_.Length / 1MB))
}
