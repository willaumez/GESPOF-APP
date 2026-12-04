# Démarre le serveur Symfony + le worker Messenger (sync Oracle fond).
# Usage (depuis gespof-app-backend) :
#   powershell -ExecutionPolicy Bypass -File .\bin\dev-backend.ps1

$ErrorActionPreference = "Stop"
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

Write-Host "Backend : https://127.0.0.1:8000 (+ worker async)" -ForegroundColor Cyan

# Worker dans une fenêtre séparée (extractions Oracle longues).
Start-Process powershell -ArgumentList @(
    "-NoExit",
    "-Command",
    "Set-Location '$root'; php -d max_execution_time=0 bin/console messenger:consume async -vv --time-limit=3600"
)

# Serveur HTTP (premier plan de ce script).
if (Get-Command symfony -ErrorAction SilentlyContinue) {
    symfony server:start --port=8000
} else {
    php -S 127.0.0.1:8000 -t public
}
