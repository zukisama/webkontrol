Set WshShell = CreateObject("WScript.Shell")
Set fso = CreateObject("Scripting.FileSystemObject")

scriptDir = fso.GetParentFolderName(WScript.ScriptFullName)
psScript = scriptDir & "\select-folder.ps1"

args = ""
For i = 0 To WScript.Arguments.Count - 1
    If i > 0 Then args = args & " "
    arg = WScript.Arguments(i)
    If InStr(arg, " ") > 0 Then
        args = args & """" & arg & """"
    Else
        args = args & arg
    End If
Next

cmd = "powershell.exe -NoProfile -STA -ExecutionPolicy Bypass -File """ & psScript & """ " & args
WshShell.Run cmd, 1, False
