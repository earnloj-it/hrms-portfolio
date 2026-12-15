@echo off
REM Task Scheduler entry: push Legacyhr employee master to adms (hms_employees)
REM English only in this file - cmd.exe parses with OEM codepage before chcp
cd /d "%~dp0"
node src\push-hms-employees.js >> logs\hms-sync.log 2>&1
