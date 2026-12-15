# HMS employee sync -> adms - Install Windows Scheduled Task (ASCII only)
# Run: powershell -ExecutionPolicy Bypass -File install-hms-task.ps1

$ErrorActionPreference = "Stop"
$projDir = $PSScriptRoot
$batPath = Join-Path $projDir "run-hms-sync.bat"
$taskName = "HMS-Employee-Sync-Daily"

if (-not (Test-Path $batPath)) {
  Write-Host "ERROR: run-hms-sync.bat not found at $batPath" -ForegroundColor Red
  exit 1
}

# Remove existing task if present
$existing = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
if ($existing) {
  Write-Host "Removing old task..." -ForegroundColor Yellow
  Unregister-ScheduledTask -TaskName $taskName -Confirm:$false
}

$action = New-ScheduledTaskAction -Execute $batPath -WorkingDirectory $projDir

# 08:45 daily - after the 08:30 LINE report task so the two Playwright runs don't overlap
$trigger = New-ScheduledTaskTrigger -Weekly -DaysOfWeek Monday,Tuesday,Wednesday,Thursday,Friday,Saturday,Sunday -At 8:45AM

$settings = New-ScheduledTaskSettingsSet `
  -StartWhenAvailable `
  -DontStopOnIdleEnd `
  -RestartInterval (New-TimeSpan -Minutes 5) `
  -RestartCount 3 `
  -ExecutionTimeLimit (New-TimeSpan -Minutes 10)

$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited

Register-ScheduledTask `
  -TaskName $taskName `
  -Action $action `
  -Trigger $trigger `
  -Settings $settings `
  -Principal $principal `
  -Description "Push Legacyhr employee master to adms daily at 08:45"

Write-Host ""
Write-Host "OK: Task '$taskName' registered." -ForegroundColor Green
Write-Host "    Schedule: every day at 08:45" -ForegroundColor White
Write-Host ""
Write-Host "Test run now (optional):" -ForegroundColor Cyan
Write-Host "    Start-ScheduledTask -TaskName '$taskName'" -ForegroundColor Yellow
Write-Host ""
Write-Host "Tail the log after a run:" -ForegroundColor Cyan
Write-Host "    Get-Content .\logs\hms-sync.log -Tail 30" -ForegroundColor Yellow
