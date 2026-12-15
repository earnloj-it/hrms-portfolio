# Setup script - run in PowerShell (Right-click > Run with PowerShell, or: powershell -File setup.ps1)
# 1) Check node, install deps, install Chromium
# 2) Create .env from template
# 3) Prepare data/ and logs/ folders

$ErrorActionPreference = "Stop"
# Force UTF-8 output so any Thai console messages later display correctly
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$projDir = $PSScriptRoot
Set-Location $projDir

Write-Host "========================================" -ForegroundColor Cyan
Write-Host "  HR Scan LINE - Setup" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan

# 1. Check node
Write-Host "`n[1/5] Checking Node.js..." -ForegroundColor Yellow
$nodeVer = & node --version 2>$null
if (-not $nodeVer) {
  Write-Host "ERROR: Node.js not found. Please install LTS from https://nodejs.org first." -ForegroundColor Red
  exit 1
}
Write-Host "  OK - Node $nodeVer" -ForegroundColor Green

# 2. npm install
Write-Host "`n[2/5] Installing dependencies (npm install)..." -ForegroundColor Yellow
npm install
if ($LASTEXITCODE -ne 0) { throw "npm install failed" }

# 3. install Playwright Chromium
Write-Host "`n[3/5] Installing Playwright Chromium..." -ForegroundColor Yellow
npx playwright install chromium
if ($LASTEXITCODE -ne 0) { throw "Playwright install failed" }

# 4. create .env if missing
Write-Host "`n[4/5] Preparing .env ..." -ForegroundColor Yellow
if (-not (Test-Path ".env")) {
  Copy-Item ".env.example" ".env"
  Write-Host "  OK - .env created. Please edit it and fill LINE_CHANNEL_TOKEN and LINE_GROUP_ID." -ForegroundColor Green
} else {
  Write-Host "  OK - .env already exists, skipping." -ForegroundColor Green
}

# 5. ensure data + logs dirs
Write-Host "`n[5/5] Creating data/ and logs/ ..." -ForegroundColor Yellow
New-Item -ItemType Directory -Force -Path "data" | Out-Null
New-Item -ItemType Directory -Force -Path "logs" | Out-Null
Write-Host "  OK" -ForegroundColor Green

Write-Host "`n========================================" -ForegroundColor Cyan
Write-Host "  Setup complete - Next steps:" -ForegroundColor Cyan
Write-Host "========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "1) Open .env and fill in LINE_CHANNEL_TOKEN and LINE_GROUP_ID"
Write-Host "   (To get Group ID, run: node src\get-group-id.js )" -ForegroundColor Gray
Write-Host ""
Write-Host "2) First-time login to LegacyHR:" -ForegroundColor White
Write-Host "     npm run login" -ForegroundColor Yellow
Write-Host ""
Write-Host "3) Dry-run test (does not send LINE):" -ForegroundColor White
Write-Host "     npm run dry-run" -ForegroundColor Yellow
Write-Host ""
Write-Host "4) Install Windows Task (runs daily 08:30 Mon-Fri):" -ForegroundColor White
Write-Host "   Open PowerShell as Administrator, then:" -ForegroundColor Gray
Write-Host "     .\install-task.ps1" -ForegroundColor Yellow
Write-Host ""
