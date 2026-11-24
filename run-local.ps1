# Starts the local MySQL instance and the PHP development server.
# Usage: powershell -ExecutionPolicy Bypass -File .\run-local.ps1
#        powershell -ExecutionPolicy Bypass -File .\run-local.ps1 -Port 8081
[CmdletBinding()]
param(
    [int]$Port = 8080
)

$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $MyInvocation.MyCommand.Path
$localRoot = Join-Path $env:LOCALAPPDATA 'BusSystemLocal'
$mysqlBase = Join-Path $localRoot 'mysql-8.0.29-winx64'
$dataDir = Join-Path $localRoot 'mysql-data'
$mysqld = Join-Path $mysqlBase 'bin\mysqld.exe'

if (-not (Test-Path $mysqld)) {
    throw "Local MySQL runtime not found at $mysqld. This project is normally configured for TiDB; the local runtime was set up only for this machine."
}
if (-not (Test-Path (Join-Path $dataDir 'mysql'))) {
    throw "Local MySQL data directory not found at $dataDir."
}

$mysqlListening = Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue
if (-not $mysqlListening) {
    Write-Host 'Starting local MySQL on port 3307...'
    Start-Process -FilePath $mysqld -ArgumentList @(
        '--no-defaults',
        "--basedir=`"$mysqlBase`"",
        "--datadir=`"$dataDir`"",
        '--port=3307',
        '--bind-address=127.0.0.1',
        '--mysqlx=0',
        '--skip-log-bin',
        '--console'
    ) -WindowStyle Hidden `
      -RedirectStandardError (Join-Path $localRoot 'mysqld.err.log') `
      -RedirectStandardOutput (Join-Path $localRoot 'mysqld.out.log') | Out-Null

    for ($i = 0; $i -lt 60; $i++) {
        Start-Sleep -Milliseconds 500
        if (Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue) { break }
    }
    if (-not (Get-NetTCPConnection -LocalPort 3307 -State Listen -ErrorAction SilentlyContinue)) {
        throw "MySQL did not start. Check $(Join-Path $localRoot 'mysqld.err.log')."
    }
}

$env:TIDB_HOST = '127.0.0.1'
$env:TIDB_PORT = '3307'
$env:TIDB_USER = 'root'
$env:TIDB_PASSWORD = ''
$env:TIDB_DB_NAME = 'erp'

Write-Host ''
Write-Host "Bus Attendance is running at http://127.0.0.1:$Port" -ForegroundColor Green
Write-Host 'Press Ctrl+C to stop the web server (the local MySQL process keeps running).'
Write-Host ''

Set-Location $project
php -S "127.0.0.1:$Port" -t .
