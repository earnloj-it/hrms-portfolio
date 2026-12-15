# ACMEHRMS bridge (LegacyHR -> hr.example.com) - Install Windows Scheduled Task (ASCII only)
# Run:    powershell -ExecutionPolicy Bypass -File install-acmehrms-task.ps1
# Remove: Unregister-ScheduledTask -TaskName ACMEHRMS-LegacyHR-Sync

$ErrorActionPreference = "Stop"
$taskName = "ACMEHRMS-LegacyHR-Sync"
$vbs = Join-Path $PSScriptRoot "run-acmehrms-sync-hidden.vbs"
if (-not (Test-Path $vbs)) { Write-Host "ERROR: $vbs not found" -ForegroundColor Red; exit 1 }

if (Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue) { Unregister-ScheduledTask -TaskName $taskName -Confirm:$false }

$action = New-ScheduledTaskAction -Execute "wscript.exe" -Argument "`"$vbs`"" -WorkingDirectory $PSScriptRoot
# 09:25 - after HMS-Employee-Sync-Daily (08:45) and HR-Scan-LINE-Daily (09:15) so Playwright runs do not overlap
$trigger = New-ScheduledTaskTrigger -Daily -At 9:25AM
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -DontStopOnIdleEnd -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -RestartInterval (New-TimeSpan -Minutes 10) -RestartCount 2 -ExecutionTimeLimit (New-TimeSpan -Minutes 20)
$principal = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description "Temporary bridge: LegacyHR data into ACME-HRMS daily. Remove when ACME-HRMS goes live (acme-hrms/docs/legacyhr-bridge.md)" | Out-Null
Write-Host "OK: Task '$taskName' registered (daily 09:25)" -ForegroundColor Green
