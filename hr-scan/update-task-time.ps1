# Update HR-Scan-LINE-Daily trigger time to 09:15
# Run in PowerShell (no admin needed if task is user-level):
#   powershell -ExecutionPolicy Bypass -File update-task-time.ps1
# ถ้า error เรื่อง access denied ให้รัน install-task.ps1 ใหม่แบบ Run as Administrator

$ErrorActionPreference = "Stop"
$taskName = "HR-Scan-LINE-Daily"

$task = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
if (-not $task) {
  Write-Host "ERROR: Task '$taskName' not found. Run install-task.ps1 first." -ForegroundColor Red
  exit 1
}

$trigger = New-ScheduledTaskTrigger -Daily -At 9:15AM
Set-ScheduledTask -TaskName $taskName -Trigger $trigger | Out-Null

$updated = Get-ScheduledTask -TaskName $taskName
$info = Get-ScheduledTaskInfo -TaskName $taskName

Write-Host ""
Write-Host "OK: Task '$taskName' trigger updated." -ForegroundColor Green
Write-Host "    New schedule: every day at 09:15" -ForegroundColor White
Write-Host "    Next run:     $($info.NextRunTime)" -ForegroundColor Gray
Write-Host ""
