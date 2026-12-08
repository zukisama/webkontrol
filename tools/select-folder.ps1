param(
    [string] $InitialPath = '',
    [string] $ResultPath = ''
)

$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Windows.Forms
[System.Windows.Forms.Application]::EnableVisualStyles()

$form = New-Object System.Windows.Forms.Form
$form.StartPosition = 'CenterScreen'
$form.Size = New-Object System.Drawing.Size(1, 1)
$form.Opacity = 0
$form.ShowInTaskbar = $false
$form.WindowState = 'Minimized'

$dialog = New-Object System.Windows.Forms.FolderBrowserDialog
$dialog.Description = 'Pilih folder simpan lokal Auto Cut GDrive'
$dialog.ShowNewFolderButton = $true
$dialog.RootFolder = [System.Environment+SpecialFolder]::Desktop

if ($InitialPath -and (Test-Path -LiteralPath $InitialPath)) {
    $dialog.SelectedPath = (Resolve-Path -LiteralPath $InitialPath).Path
}

function Save-Result([hashtable] $Data) {
    if ($ResultPath) {
        $dir = Split-Path -Parent $ResultPath
        if ($dir) { New-Item -ItemType Directory -Force $dir | Out-Null }
        $json = $Data | ConvertTo-Json -Compress
        [System.IO.File]::WriteAllText($ResultPath, $json, [System.Text.UTF8Encoding]::new($false))
    }
}

$form.Add_Shown({
    try {
        $result = $dialog.ShowDialog($form)
        if ($result -eq [System.Windows.Forms.DialogResult]::OK) {
            Save-Result @{ success = $true; cancelled = $false; path = $dialog.SelectedPath }
        } else {
            Save-Result @{ success = $true; cancelled = $true; path = '' }
        }
    } catch {
        Save-Result @{ success = $false; cancelled = $false; path = ''; message = $_.Exception.Message }
    }
    $form.Close()
})

[System.Windows.Forms.Application]::Run($form)
