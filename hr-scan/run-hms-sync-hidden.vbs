' Hidden launcher for HMS-Employee-Sync-Daily
' Runs run-hms-sync.bat with NO visible console window, waits for it,
' and propagates the exit code (same pattern as run-hidden.vbs).
Set sh = CreateObject("WScript.Shell")
sh.CurrentDirectory = "C:\Users\user\Documents\Claude\Projects\HRscan"
rc = sh.Run("""C:\Users\user\Documents\Claude\Projects\HRscan\run-hms-sync.bat""", 0, True)
WScript.Quit rc
