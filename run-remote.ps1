# Starts the PHP development server against the TiDB Cloud database.
# Usage: powershell -ExecutionPolicy Bypass -File .\run-remote.ps1
#        powershell -ExecutionPolicy Bypass -File .\run-remote.ps1 -Port 8081
[CmdletBinding()]
param(
    [int]$Port = 8080
)

$ErrorActionPreference = 'Stop'
$project = Split-Path -Parent $MyInvocation.MyCommand.Path
$envFile = Join-Path $project '.env'

if (-not (Test-Path -LiteralPath $envFile)) {
    throw "Missing $envFile. Create it with your TIDB_* credentials."
}
if (-not (Get-Command php -ErrorAction SilentlyContinue)) {
    throw 'PHP was not found on PATH. Install PHP 8.1+ with pdo_mysql enabled.'
}

Get-Content -LiteralPath $envFile | ForEach-Object {
    $line = $_.Trim()
    if ($line -eq '' -or $line.StartsWith('#')) { return }
    $separator = $line.IndexOf('=')
    if ($separator -lt 1) { return }
    $name = $line.Substring(0, $separator).Trim()
    $value = $line.Substring($separator + 1).Trim().Trim('"').Trim("'")
    [Environment]::SetEnvironmentVariable($name, $value, 'Process')
}

Write-Host ''
Write-Host "Bus Attendance is running at http://127.0.0.1:$Port" -ForegroundColor Green
Write-Host "Database: $($env:TIDB_DB_NAME) on $($env:TIDB_HOST):$($env:TIDB_PORT)"
Write-Host 'Admin username: busadmin@123 (password: ADMIN_PASSWORD_HASH in .env)'
Write-Host 'Faculty / staff: sign in with a faculty ID and leave the password blank.'
Write-Host 'Press Ctrl+C to stop the web server.'
Write-Host ''

Set-Location -LiteralPath $project
php -S "127.0.0.1:$Port" -t .
