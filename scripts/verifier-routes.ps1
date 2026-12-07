<#
.SYNOPSIS
    Compare deux exports `debug:router --format=json` sur ce qui fait le contrat HTTP.

.DESCRIPTION
    Compare, pour chaque nom de route : chemin, méthodes HTTP, prérequis, hôte, schéma
    et valeurs par défaut hors `_controller`. Le contrôleur (FQCN) est volontairement ignoré :
    les déplacements de classes (réorganisation SOF) le modifient sans changer l'API.

    Les routes d'outillage de dev (Web Profiler : _profiler*, _wdt*) sont ignorées par
    défaut, car elles ne font pas partie de l'API (voir -IgnorerNoms).

    Code de sortie : 0 si aucun écart, 1 sinon.

.EXAMPLE
    cd gespof-app-backend
    php bin/console debug:router --format=json > var/routes-apres.json
    ..\scripts\verifier-routes.ps1 var/routes-avant.json var/routes-apres.json
#>
param(
    [Parameter(Mandatory = $true)][string]$Avant,
    [Parameter(Mandatory = $true)][string]$Apres,
    # Expression régulière des noms de routes à ignorer ('' pour tout comparer).
    [string]$IgnorerNoms = '^_(profiler|wdt)'
)

$ErrorActionPreference = 'Stop'

function Get-Paires($Objet) {
    # Un objet JSON vide est exporté en tableau `[]` : il n'a alors aucune paire clé/valeur.
    if ($Objet -isnot [System.Management.Automation.PSCustomObject]) { return @() }
    return @($Objet.PSObject.Properties | ForEach-Object { [pscustomobject]@{ Nom = $_.Name; Valeur = $_.Value } })
}

function Get-Contrat([string]$Chemin) {
    $json = Get-Content -Raw -Encoding UTF8 -Path $Chemin | ConvertFrom-Json
    $contrat = @{}
    foreach ($propriete in $json.PSObject.Properties) {
        if ($IgnorerNoms -ne '' -and $propriete.Name -match $IgnorerNoms) { continue }
        $r = $propriete.Value
        $defauts = @(Get-Paires $r.defaults | Where-Object { $_.Nom -ne '_controller' } | ForEach-Object { "$($_.Nom)=$($_.Valeur)" })
        $prerequis = @(Get-Paires $r.requirements | ForEach-Object { "$($_.Nom)=$($_.Valeur)" })
        $contrat[$propriete.Name] = '{0} | {1} | host={2} | scheme={3} | req[{4}] | def[{5}]' -f `
            $r.path, $r.method, $r.host, $r.scheme, (($prerequis | Sort-Object) -join ';'), (($defauts | Sort-Object) -join ';')
    }
    return $contrat
}

$a = Get-Contrat $Avant
$b = Get-Contrat $Apres

$supprimees = @($a.Keys | Where-Object { -not $b.ContainsKey($_) } | Sort-Object)
$ajoutees = @($b.Keys | Where-Object { -not $a.ContainsKey($_) } | Sort-Object)
$modifiees = @($a.Keys | Where-Object { $b.ContainsKey($_) -and $a[$_] -ne $b[$_] } | Sort-Object)

Write-Output ("Routes avant : {0} ; apres : {1}" -f $a.Count, $b.Count)

foreach ($nom in $supprimees) { Write-Output "SUPPRIMEE  $nom  ($($a[$nom]))" }
foreach ($nom in $ajoutees) { Write-Output "AJOUTEE    $nom  ($($b[$nom]))" }
foreach ($nom in $modifiees) {
    Write-Output "MODIFIEE   $nom"
    Write-Output "    avant : $($a[$nom])"
    Write-Output "    apres : $($b[$nom])"
}

if ($supprimees.Count + $ajoutees.Count + $modifiees.Count -eq 0) {
    Write-Output 'OK : contrat des routes identique (nom, chemin, methodes, prerequis, valeurs par defaut).'
    exit 0
}

Write-Output ("ECARTS : {0} supprimee(s), {1} ajoutee(s), {2} modifiee(s)." -f $supprimees.Count, $ajoutees.Count, $modifiees.Count)
exit 1
