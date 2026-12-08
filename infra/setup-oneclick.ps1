$ErrorActionPreference = 'Stop'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$tools = Join-Path $root 'tools'
$downloads = Join-Path $tools 'downloads'
$laravel = Join-Path $root 'laravel'
$baileys = Join-Path $root 'baileys-service'
$phpDir = Join-Path $tools 'php'
$nodeDir = Join-Path $tools 'node'
$caddyDir = Join-Path $tools 'caddy'
$composerDir = Join-Path $tools 'composer'
$ffmpegDir = Join-Path $tools 'ffmpeg'
$venvDir = Join-Path $root '.venv'

New-Item -ItemType Directory -Force $downloads, $phpDir, $nodeDir, $caddyDir, $composerDir, $ffmpegDir | Out-Null

function Download-IfMissing([string] $url, [string] $dest) {
    if (-not (Test-Path $dest)) {
        Write-Output "Downloading $url"
        Invoke-WebRequest -Uri $url -OutFile $dest
    }
}

function Expand-Fresh([string] $zip, [string] $dest) {
    if (Test-Path $dest) { Remove-Item -LiteralPath $dest -Recurse -Force }
    New-Item -ItemType Directory -Force $dest | Out-Null
    Expand-Archive -LiteralPath $zip -DestinationPath $dest -Force
}

function Find-Php {
    $local = Join-Path $phpDir 'php.exe'
    if (Test-Path $local) { return $local }
    if (Test-Path 'C:\xampp\php\php.exe') { return 'C:\xampp\php\php.exe' }
    $cmd = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

function Find-Node {
    $local = Get-ChildItem $nodeDir -Recurse -Filter node.exe -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($local) { return $local.FullName }
    $cmd = Get-Command node.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

function Find-Python {
    $venvPython = Join-Path $venvDir 'Scripts\python.exe'
    if (Test-Path $venvPython) { return $venvPython }
    $cmd = Get-Command py.exe -ErrorAction SilentlyContinue
    if ($cmd) { return @($cmd.Source, '-3') }
    $cmd = Get-Command python.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    $local312 = Join-Path $env:LOCALAPPDATA 'Programs\Python\Python312\python.exe'
    if (Test-Path $local312) { return $local312 }
    return $null
}

function Install-PortablePhp {
    if (Find-Php) { return }
    Write-Output 'Portable PHP tidak ditemukan, mencari versi terbaru...'
    $html = (Invoke-WebRequest -UseBasicParsing 'https://windows.php.net/downloads/releases/').Content
    $matches = [regex]::Matches($html, 'href="(php-(8\.[0-9]+\.[0-9]+)-nts-Win32-vs1[67]-x64\.zip)"') |
        ForEach-Object {
            [PSCustomObject]@{ File = $_.Groups[1].Value; Version = [version]$_.Groups[2].Value }
        } |
        Sort-Object Version -Descending
    $file = $matches[0].File
    $zip = Join-Path $downloads $file
    Download-IfMissing "https://windows.php.net/downloads/releases/$file" $zip
    Expand-Fresh $zip $phpDir
    $ini = Join-Path $phpDir 'php.ini'
    @"
extension_dir="$($phpDir -replace '\\','/')/ext"
extension=curl
extension=fileinfo
extension=mbstring
extension=openssl
extension=pdo_sqlite
extension=sqlite3
extension=zip
date.timezone=Asia/Jakarta
memory_limit=512M
upload_max_filesize=80M
post_max_size=90M
max_execution_time=300
"@ | Set-Content -LiteralPath $ini -Encoding ASCII
}

function Install-PortableNode {
    if (Find-Node) { return }
    Write-Output 'Portable Node.js tidak ditemukan, mencari Node.js LTS terbaru...'
    $html = (Invoke-WebRequest -UseBasicParsing 'https://nodejs.org/dist/latest-v22.x/').Content
    $file = ([regex]::Match($html, 'href="(node-v[^"]+-win-x64\.zip)"')).Groups[1].Value
    $zip = Join-Path $downloads $file
    Download-IfMissing "https://nodejs.org/dist/latest-v22.x/$file" $zip
    Expand-Fresh $zip $nodeDir
}

function Install-Caddy {
    $caddy = Join-Path $caddyDir 'caddy.exe'
    if (Test-Path $caddy) { return }
    Download-IfMissing 'https://caddyserver.com/api/download?os=windows&arch=amd64' $caddy
}

function Install-Composer {
    $composer = Join-Path $composerDir 'composer.phar'
    if (Test-Path $composer) { return }
    Download-IfMissing 'https://getcomposer.org/download/latest-stable/composer.phar' $composer
}

function Install-Python {
    if (Find-Python) { return }
    Write-Output 'Python tidak ditemukan, mengunduh Python 3.12 untuk user ini...'
    $installer = Join-Path $downloads 'python-3.12.10-amd64.exe'
    Download-IfMissing 'https://www.python.org/ftp/python/3.12.10/python-3.12.10-amd64.exe' $installer
    Start-Process -Wait -FilePath $installer -ArgumentList @('/quiet', 'InstallAllUsers=0', 'PrependPath=1', 'Include_pip=1', 'Include_launcher=1')
}

function Install-Ffmpeg {
    $ffmpeg = Get-ChildItem $ffmpegDir -Recurse -Filter ffmpeg.exe -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($ffmpeg) { return }
    Write-Output 'FFmpeg tidak ditemukan, mengunduh build portable...'
    $zip = Join-Path $downloads 'ffmpeg-release-essentials.zip'
    Download-IfMissing 'https://www.gyan.dev/ffmpeg/builds/ffmpeg-release-essentials.zip' $zip
    Expand-Fresh $zip $ffmpegDir
}

function Install-PythonVenv {
    Install-Python
    $python = Find-Python
    if (-not $python) { throw 'Python gagal ditemukan setelah instalasi.' }

    $venvPython = Join-Path $venvDir 'Scripts\python.exe'
    if (-not (Test-Path $venvPython)) {
        Write-Output 'Membuat virtualenv Python untuk Auto Cut GDrive...'
        if ($python -is [array]) {
            & $python[0] $python[1] -m venv $venvDir
        } else {
            & $python -m venv $venvDir
        }
    }

    Write-Output 'Menginstal dependency Auto Cut GDrive...'
    & $venvPython -m pip install --upgrade pip
    & $venvPython -m pip install google-api-python-client google-auth-oauthlib google-auth-httplib2 opencv-python numpy natsort
}

Install-PortablePhp
Install-PortableNode
Install-Caddy
Install-Composer
Install-Ffmpeg
Install-PythonVenv

$php = Find-Php
$node = Find-Node
$npm = Join-Path (Split-Path $node) 'npm.cmd'
$composer = Join-Path $composerDir 'composer.phar'

Write-Output "PHP: $php"
Write-Output "Node: $node"

if (-not (Test-Path (Join-Path $laravel '.env'))) {
    Copy-Item (Join-Path $laravel '.env.example') (Join-Path $laravel '.env')
}

if (-not (Test-Path (Join-Path $laravel 'database\database.sqlite'))) {
    New-Item -ItemType File -Force (Join-Path $laravel 'database\database.sqlite') | Out-Null
}

Push-Location $laravel
& $php $composer install --no-interaction
& $php artisan key:generate --force
& $php artisan migrate --force
Pop-Location

Push-Location $baileys
if (Test-Path $npm) {
    & $npm install
} else {
    npm install
}
Pop-Location

$startup = [Environment]::GetFolderPath('Startup')
$target = Join-Path $startup 'AnginSurgaAutoStart.vbs'
$startScript = Join-Path $root 'infra\start-all.ps1'
$vbs = 'CreateObject("Wscript.Shell").Run "powershell.exe -NoProfile -ExecutionPolicy Bypass -File ""' + $startScript + '""", 0, False'
Set-Content -LiteralPath $target -Value $vbs -Encoding ASCII

& powershell.exe -NoProfile -ExecutionPolicy Bypass -File (Join-Path $root 'infra\start-all.ps1')

Write-Output ''
Write-Output 'Setup selesai.'
Write-Output 'Dashboard: http://127.0.0.1:8080'
Write-Output 'Cek status: check-angin-surga-status.bat'
