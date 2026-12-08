param([switch] $NoWatchdog)

$ErrorActionPreference = 'SilentlyContinue'

$root = Resolve-Path (Join-Path $PSScriptRoot '..')
$laravel = Join-Path $root 'laravel'
$baileys = Join-Path $root 'baileys-service'
$caddy = Join-Path $root 'tools\caddy\caddy.exe'
$caddyfile = Join-Path $root 'infra\Caddyfile'
$portablePhp = Join-Path $root 'tools\php\php.exe'
$portablePhpCgi = Join-Path $root 'tools\php\php-cgi.exe'
$portablePhpIni = Join-Path $root 'tools\php\php.ini'

function Resolve-Php {
    if (Test-Path $portablePhp) { return $portablePhp }
    $cmd = Get-Command php.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    if (Test-Path 'C:\xampp\php\php.exe') { return 'C:\xampp\php\php.exe' }
    return 'php.exe'
}

function Resolve-PhpCgi {
    if (Test-Path $portablePhpCgi) { return $portablePhpCgi }
    $cmd = Get-Command php-cgi.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    if (Test-Path 'C:\xampp\php\php-cgi.exe') { return 'C:\xampp\php\php-cgi.exe' }
    return 'php-cgi.exe'
}

function Resolve-PhpIni {
    if (Test-Path $portablePhpIni) { return $portablePhpIni }
    if (Test-Path 'C:\xampp\php\php.ini') { return 'C:\xampp\php\php.ini' }
    return $null
}

function Test-Port([int] $port) {
    return [bool](Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue)
}

function Test-CommandLine($pattern) {
    return [bool](Get-CimInstance Win32_Process | Where-Object { $_.CommandLine -like $pattern })
}

function Resolve-Node {
    $portableNode = Get-ChildItem (Join-Path $root 'tools\node') -Recurse -Filter node.exe -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($portableNode) { return $portableNode.FullName }

    $cmd = Get-Command node.exe -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }

    $common = 'C:\Program Files\nodejs\node.exe'
    if (Test-Path $common) { return $common }

    return 'node.exe'
}

$phpCgi = Resolve-PhpCgi
$phpIni = Resolve-PhpIni
foreach ($port in @(9010, 9011, 9012, 9013)) {
    if (-not (Test-Port $port)) {
        $args = @('-d', 'memory_limit=512M', '-d', 'max_execution_time=300', '-b', "127.0.0.1:$port")
        if ($phpIni) { $args += @('-c', $phpIni) }
        Start-Process -WindowStyle Hidden -FilePath $phpCgi -ArgumentList $args -WorkingDirectory $laravel
    }
}

Start-Sleep -Milliseconds 700

if (-not (Test-Port 8080)) {
    $env:APP_ROOT = ($root.Path -replace '\\', '/')
    Start-Process -WindowStyle Hidden -FilePath $caddy -ArgumentList @('run', '--config', $caddyfile, '--adapter', 'caddyfile') -WorkingDirectory $root
}

if (-not (Test-CommandLine '*artisan*queue:work*')) {
    $php = Resolve-Php
    Start-Process -WindowStyle Hidden -FilePath $php -ArgumentList @('-d', 'memory_limit=512M', 'artisan', 'queue:work', '--tries=1', '--timeout=900') -WorkingDirectory $laravel
}

if (-not (Test-Port 8182)) {
    $node = Resolve-Node
    Start-Process -WindowStyle Hidden -FilePath $node -ArgumentList @('src/index.js') -WorkingDirectory $baileys
}

$autoCutMonitor = Join-Path $root 'infra\start-autocut-monitor.ps1'
if (Test-Path $autoCutMonitor) {
    & powershell.exe -NoProfile -ExecutionPolicy Bypass -File $autoCutMonitor | Out-Null
}

if (-not $NoWatchdog -and -not (Test-CommandLine '*infra\watchdog.ps1*')) {
    Start-Process -WindowStyle Hidden -FilePath 'powershell.exe' -ArgumentList @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', (Join-Path $root 'infra\watchdog.ps1')) -WorkingDirectory $root
}

Write-Output 'Angin Surga services started/check completed.'
