' Hidden launcher for ACMEHRMS-LegacyHR-Sync (same pattern as run-hidden.vbs)
Set fso = CreateObject("Scripting.FileSystemObject")
dir = fso.GetParentFolderName(WScript.ScriptFullName)
Set sh = CreateObject("WScript.Shell")
sh.CurrentDirectory = dir
rc = sh.Run("""" & dir & "\run-acmehrms-sync.bat""", 0, True)
WScript.Quit rc
