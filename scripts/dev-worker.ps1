<#
.SYNOPSIS
    Superviseur d'un worker Messenger GESPOF (mode Caddy de scripts\dev.ps1).

.DESCRIPTION
    Relance `messenger:consume` dès qu'il s'arrête. Le worker s'arrête proprement après le
    message en cours quand il atteint --time-limit / --memory-limit, ou après
    `php bin/console messenger:stop-workers` (à lancer après une modification d'un handler) :
    il repart alors avec le code à jour. Lancé et arrêté par scripts\dev.ps1.
#>
param(
    [Parameter(Mandatory = $true)][string]$Back,
    [Parameter(Mandatory = $true)][string]$Php,
    [Parameter(Mandatory = $true)][string]$Transports,
    [Parameter(Mandatory = $true)][string]$Journal
)

Set-Location $Back
$arguments = @('bin/console', 'messenger:consume') + ($Transports -split ' ') + @('--time-limit=3600', '--memory-limit=256M', '--no-interaction')

while ($true) {
    "[$(Get-Date -Format s)] démarrage : messenger:consume $Transports" | Out-File -Append -Encoding utf8 $Journal
    # PowerShell 5.1 enveloppe chaque ligne de stderr dans un ErrorRecord : on n'en garde que le texte.
    & $Php @arguments 2>&1 | ForEach-Object {
        if ($_ -is [System.Management.Automation.ErrorRecord]) { $_.Exception.Message } else { "$_" }
    } | Out-File -Append -Encoding utf8 $Journal
    Start-Sleep -Seconds 2
}
