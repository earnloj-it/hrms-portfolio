@echo off
REM Task Scheduler entry: pull LegacyHR data into ACME-HRMS (temporary bridge, see acme-hrms/docs/legacyhr-bridge.md)
REM English only in this file - cmd.exe parses with OEM codepage before chcp
cd /d "%~dp0"
node src\acmehrms\sync.js >> logs\acmehrms-sync.log 2>&1
