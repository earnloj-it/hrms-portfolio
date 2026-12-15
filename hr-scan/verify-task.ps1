# HR Scan LINE - Verify scheduled task setup
# Run anytime (no admin needed): powershell -ExecutionPolicy Bypass -File verify-task.ps1

$ErrorActionPreference = "Stop"
$taskName = "HR-Scan-LINE-Daily"

Write-Host "===========================================" -ForegroundColor Cyan
Write-Host "  Task verification - $taskName" -ForegroundColor Cyan
Write-Host "===========================================" -ForegroundColor Cyan

$task = Get-ScheduledTask -TaskName $taskName -ErrorAction SilentlyContinue
if (-not $task) {
  Write-Host "ERROR: Task '$taskName' not registered yet." -ForegroundColor Red
  Write-Host "  Run as Administrator: .\install-task.ps1" -ForegroundColor Yellow
  exit 1
}

$info = Get-ScheduledTaskInfo -TaskName $taskName

Write-Host ""
Write-Host "State            : $($task.State)" -ForegroundColor Green
Write-Host "Last run time    : $($info.LastRunTime)" -ForegroundColor White
Write-Host "Last result      : 0x$('{0:X}' -f $info.LastTaskResult)  ($(if($info.LastTaskResult -eq 0){'OK'}elseif($info.LastTaskResult -eq 267011){'Never run'}else{'Check log'}))" -ForegroundColor White
Write-Host "Next run time    : $($info.NextRunTime)" -ForegroundColor Green
Write-Host "Number of runs   : $($info.NumberOfMissedRuns)" -ForegroundColor White
Write-Host ""

Write-Host "Triggers:" -ForegroundColor Cyan
$task.Triggers | ForEach-Object {
  Write-Host "  - $($_.CimClass.CimClassName) at $($_.StartBoundary)" -ForegroundColor White
  if ($_.DaysOfWeek) { Write-Host "    Days: $($_.DaysOfWeek)" -ForegroundColor Gray }
}

Write-Host ""
Write-Host "Actions:" -ForegroundColor Cyan
$task.Actions | ForEach-Object {
  Write-Host "  - Execute: $($_.Execute)" -ForegroundColor White
  Write-Host "    WorkingDir: $($_.WorkingDirectory)" -ForegroundColor Gray
}

Write-Host ""
Write-Host "===========================================" -ForegroundColor Cyan
Write-Host " Commands you can use:" -ForegroundColor Cyan
Write-Host "===========================================" -ForegroundColor Cyan
Write-Host ""
Write-Host "Run NOW (manual trigger):" -ForegroundColor White
Write-Host "  Start-ScheduledTask -TaskName '$taskName'" -ForegroundColor Yellow
Write-Host ""
Write-Host "Watch last log:" -ForegroundColor White
Write-Host "  Get-Content .\logs\run.log -Tail 80" -ForegroundColor Yellow
Write-Host ""
Write-Host "Tail log live (Ctrl+C to stop):" -ForegroundColor White
Write-Host "  Get-Content .\logs\run.log -Wait" -ForegroundColor Yellow
Write-Host ""
Write-Host "View in GUI:" -ForegroundColor White
Write-Host "  taskschd.msc  (find 'Task Scheduler Library' on the left)" -ForegroundColor Yellow
Write-Host ""
