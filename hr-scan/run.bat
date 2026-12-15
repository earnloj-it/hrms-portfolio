@echo off
REM Windows Task Scheduler entry point
REM ตั้ง working directory เป็นโฟลเดอร์ project + รัน node
cd /d "%~dp0"
node src\run.js >> logs\run.log 2>&1
