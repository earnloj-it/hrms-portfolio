' Hidden launcher for HR-Scan-LINE-Daily
' Runs run.bat with NO visible console window, waits for it,
' and propagates the exit code so Task Scheduler "Last Result" still works.
Set sh = CreateObject("WScript.Shell")
sh.CurrentDirectory = "C:\Users\user\Documents\Claude\Projects\HRscan"
rc = sh.Run("""C:\Users\user\Documents\Claude\Projects\HRscan\run.bat""", 0, True)
WScript.Quit rc
