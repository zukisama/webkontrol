$sessionId = [System.Diagnostics.Process]::GetCurrentProcess().SessionId
Write-Host "[FolderPicker] Watcher started (Session $sessionId)."

$storageDir = Join-Path (Split-Path (Split-Path $PSScriptRoot) -Parent) 'storage'
if (-not (Test-Path $storageDir)) {
    $storageDir = Resolve-Path (Join-Path $PSScriptRoot '..\storage') -ErrorAction SilentlyContinue
    if (-not $storageDir) { $storageDir = Join-Path $PSScriptRoot 'storage' }
}
$triggerFile = Join-Path $storageDir 'folder-picker-trigger.json'
$resultFile  = Join-Path $storageDir 'folder-picker-result.json'
$vbsFile     = Join-Path $storageDir 'folder-picker-dialog.vbs'

Write-Host "[FolderPicker] Trigger: $triggerFile"
Write-Host "[FolderPicker] Result:  $resultFile"

while ($true) {
    if (Test-Path -LiteralPath $triggerFile) {
        try {
            $trigger = Get-Content -LiteralPath $triggerFile -Raw | ConvertFrom-Json
            Remove-Item -LiteralPath $triggerFile -Force
            Write-Host "[FolderPicker] Trigger received. Opening dialog..."

            $vbsContent = @"
Set shell = CreateObject("Shell.Application")
Set folder = shell.BrowseForFolder(0, "Pilih folder simpan lokal Auto Cut GDrive", &H1, 0)
Dim fso
Set fso = CreateObject("Scripting.FileSystemObject")
Set f = fso.CreateTextFile("$($resultFile -replace '"','""')", True)
If folder Is Nothing Then
  f.Write "{""success"":true,""cancelled"":true,""path"":""""}"
Else
  f.Write "{""success"":true,""cancelled"":false,""path"":""" & Replace(folder.Self.Path, "\", "\\\\") & """}"
End If
f.Close
"@
            [System.IO.File]::WriteAllText($vbsFile, $vbsContent, [System.Text.UTF8Encoding]::new($false))
            Write-Host "[FolderPicker] VBScript written. Launching wscript.exe..."
            $proc = Start-Process -FilePath 'wscript.exe' -ArgumentList "`"$vbsFile`"" -Wait -PassThru
            Write-Host "[FolderPicker] VBScript done (exit: $($proc.ExitCode))."
        } catch {
            Write-Host "[FolderPicker] Error: $_"
            try {
                $msg = "$($_.Exception.Message)" -replace '"', '\"'
                $errJson = "{`"success`":false,`"cancelled`":false,`"path`":`"`",`"message`":`"$msg`"}"
                [System.IO.File]::WriteAllText($resultFile, $errJson, [System.Text.UTF8Encoding]::new($false))
            } catch {}
        }
    }
    Start-Sleep -Milliseconds 500
}
