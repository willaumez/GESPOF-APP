<#
.SYNOPSIS
    Démarre l'environnement de développement GESPOF : API Symfony + worker Messenger + front Vite.

.DESCRIPTION
    1. Arrête un éventuel serveur Symfony déjà lancé pour ce projet. Sous Windows (Symfony CLI
       5.8), `symfony server:stop` affiche « Stopped … successfully » alors que le serveur, son
       php-cgi et le worker Messenger restent souvent vivants (le serveur relance même le worker).
       Ces processus provoquent « unable to write pid file: Process is already running » et
       s'accumulent. Le script termine donc lui-même l'arbre de processus du serveur de CE projet
       (fichier pid ~/.symfony5/var/<sha1 du dossier>.pid) et les php-cgi qui portent son empreinte.
    2. Vérifie que PostgreSQL répond (hôte et port lus dans DATABASE_URL de .env.local ou .env).
    3. Démarre le serveur en arrière-plan (`symfony server:start -d`). Le port, le HTTP sans TLS,
       le gzip et le worker Messenger viennent de gespof-app-backend/.symfony.local.yaml.
    4. Crée les comptes par défaut manquants (app:comptes-defaut:assurer).
    5. Lance le front (`npm run dev`, http://localhost:8082) au premier plan ; Ctrl+C l'arrête.
       Le back continue de tourner : `scripts\dev.ps1 -Arreter` pour tout arrêter.

.PARAMETER Arreter
    Arrête le serveur Symfony et le worker, nettoie les php-cgi orphelins, puis quitte.

.PARAMETER SansFront
    Démarre uniquement le back (serveur + worker).

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\dev.ps1
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -Arreter
#>
param(
    [switch]$Arreter,
    [switch]$SansFront
)

$racine = Split-Path -Parent $PSScriptRoot
$back = Join-Path $racine 'gespof-app-backend'
$front = Join-Path $racine 'gespof-app-frontend'

function Write-Etape([string]$Message) {
    Write-Host "> $Message" -ForegroundColor Cyan
}

function Get-EmpreinteDossier([string]$Dossier) {
    # Le Symfony CLI nomme ses fichiers (pid, log) d'après le SHA-1 du chemin du projet.
    $sha = [System.Security.Cryptography.SHA1]::Create()
    try {
        return (($sha.ComputeHash([Text.Encoding]::UTF8.GetBytes($Dossier)) | ForEach-Object { $_.ToString('x2') }) -join '')
    } finally {
        $sha.Dispose()
    }
}

function Get-ArbreProcessus([int]$Racine, $Processus) {
    # Le processus racine et tous ses descendants (instantané : PID + date de création).
    $resultat = @()
    $p = $Processus | Where-Object { [int]$_.ProcessId -eq $Racine } | Select-Object -First 1
    if ($null -eq $p) { return $resultat }
    foreach ($enfant in @($Processus | Where-Object { [int]$_.ParentProcessId -eq $Racine -and $_.CreationDate -ge $p.CreationDate })) {
        $resultat += Get-ArbreProcessus ([int]$enfant.ProcessId) $Processus
    }
    return $resultat + @($p)
}

function Stop-ServeurProjet {
    $dossierVar = Join-Path $env:USERPROFILE '.symfony5\var'
    $empreintes = @{ (Get-EmpreinteDossier $back) = $true }
    $racines = @()
    $demarrageServeur = (Get-Date).AddDays(-1)

    if (Test-Path $dossierVar) {
        foreach ($fichier in Get-ChildItem $dossierVar -Filter '*.pid') {
            try {
                $info = Get-Content -Raw -Path $fichier.FullName | ConvertFrom-Json
            } catch {
                continue
            }
            if ([string]$info.dir -ieq $back) {
                $empreintes[$fichier.BaseName] = $true
                if ($null -ne $info.pid) { $racines += [int]$info.pid }
                # Le fichier pid est écrit au démarrage : borne basse pour reconnaître les enfants du serveur.
                $demarrageServeur = $fichier.LastWriteTime.AddMinutes(-1)
            }
        }
    }

    # 1. Relever l'arbre AVANT l'arrêt : `server:stop` tue les lanceurs du worker et laisse
    #    sinon php.exe (messenger:consume) orphelin, donc impossible à rattacher au projet.
    $processus = @(Get-CimInstance Win32_Process)
    $arbre = @()
    foreach ($racinePid in $racines) {
        $arbre += Get-ArbreProcessus $racinePid $processus
    }

    # 2. Arrêt « propre » par le Symfony CLI.
    $null = & symfony server:stop 2>&1
    Start-Sleep -Seconds 1

    # 3. Arrêt forcé de ce qui a survécu (même PID ET même date de création : pas de PID réutilisé).
    $encore = @{}
    Get-CimInstance Win32_Process | ForEach-Object { $encore[[int]$_.ProcessId] = $_.CreationDate }
    foreach ($p in $arbre) {
        $id = [int]$p.ProcessId
        if ($encore.ContainsKey($id) -and $encore[$id] -eq $p.CreationDate) {
            try {
                Stop-Process -Id $id -Force -ErrorAction Stop
                Write-Host "  $($p.Name) $id arrêté (survivant de server:stop)"
            } catch {
                # déjà terminé entre-temps
            }
        }
    }

    # 4. Pendant l'arrêt, le serveur relance parfois ses workers juste avant de mourir : ces
    #    processus n'étaient pas dans l'arbre relevé. On termine tout descendant d'un PID connu
    #    (serveur, workers…) créé après le démarrage du serveur, jusqu'à ce qu'il n'en reste plus.
    $connus = @{}
    foreach ($p in $arbre) { $connus[[int]$p.ProcessId] = $true }
    foreach ($r in $racines) { $connus[$r] = $true }
    for ($passe = 0; $passe -lt 5; $passe++) {
        # Sous-arbre complet relevé AVANT de tuer : tuer un lanceur (shim scoop) fait disparaître
        # son enfant, et ses petits-enfants ne seraient plus rattachables ensuite.
        $instantane = @(Get-CimInstance Win32_Process | Where-Object { $_.CreationDate -ge $demarrageServeur })
        $nouveaux = @()
        do {
            $ajout = @($instantane | Where-Object {
                $connus.ContainsKey([int]$_.ParentProcessId) -and -not $connus.ContainsKey([int]$_.ProcessId)
            })
            foreach ($a in $ajout) { $connus[[int]$a.ProcessId] = $true }
            $nouveaux += $ajout
        } while ($ajout.Count -gt 0)
        if ($nouveaux.Count -eq 0) { break }
        foreach ($n in ($nouveaux | Sort-Object CreationDate -Descending)) {
            try {
                Stop-Process -Id $n.ProcessId -Force -ErrorAction Stop
                Write-Host "  $($n.Name) $($n.ProcessId) arrêté (relancé pendant l'arrêt)"
            } catch {
                # déjà terminé
            }
        }
        Start-Sleep -Milliseconds 500
    }

    # php-cgi de ce projet restés orphelins (journal ~/.symfony5/log/<empreinte>.log).
    $processus = @(Get-CimInstance Win32_Process -Filter "Name='php-cgi.exe'")
    foreach ($p in $processus) {
        foreach ($e in $empreintes.Keys) {
            if ($p.CommandLine -like "*$e.log*") {
                try {
                    Stop-Process -Id $p.ProcessId -Force -ErrorAction Stop
                    Write-Host "  php-cgi orphelin $($p.ProcessId) arrêté"
                } catch {
                    # déjà terminé
                }
            }
        }
    }

    # Workers Messenger orphelins : impossible de les attribuer à coup sûr à ce projet, on les signale.
    $vivants = @{}
    Get-Process | ForEach-Object { $vivants[$_.Id] = $true }
    $workers = @(Get-CimInstance Win32_Process -Filter "Name='php.exe'" | Where-Object {
        $_.CommandLine -like '*messenger:consume*' -and -not $vivants.ContainsKey([int]$_.ParentProcessId)
    })
    foreach ($w in $workers) {
        Write-Warning "  Worker Messenger orphelin possible : PID $($w.ProcessId) ($($w.CommandLine)). Stop-Process -Id $($w.ProcessId) s'il appartient à GESPOF."
    }
}

function Get-HotePortBase {
    foreach ($fichier in @('.env.local', '.env')) {
        $chemin = Join-Path $back $fichier
        if (-not (Test-Path $chemin)) { continue }
        $ligne = Select-String -Path $chemin -Pattern '^\s*DATABASE_URL\s*=' | Select-Object -Last 1
        if ($null -ne $ligne -and $ligne.Line -match '@([^:/@"]+):(\d+)/') {
            return @{ Hote = $Matches[1]; Port = [int]$Matches[2] }
        }
    }
    return $null
}

function Test-PortOuvert([string]$Hote, [int]$Port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $tentative = $client.BeginConnect($Hote, $Port, $null, $null)
        return $tentative.AsyncWaitHandle.WaitOne(2000) -and $client.Connected
    } catch {
        return $false
    } finally {
        $client.Close()
    }
}

Push-Location $back
try {
    Write-Etape 'Arrêt du serveur Symfony éventuellement lancé'
    Stop-ServeurProjet

    if ($Arreter) {
        Write-Host 'Back arrêté.' -ForegroundColor Green
        return
    }

    $occupant = Get-NetTCPConnection -State Listen -LocalPort 8000 -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($null -ne $occupant) {
        $nom = (Get-Process -Id $occupant.OwningProcess -ErrorAction SilentlyContinue).ProcessName
        Write-Warning "Le port 8000 est déjà utilisé par $nom (PID $($occupant.OwningProcess)). Libérez-le, puis relancez."
        return
    }

    $base = Get-HotePortBase
    if ($null -ne $base) {
        Write-Etape "Vérification de PostgreSQL ($($base.Hote):$($base.Port))"
        if (-not (Test-PortOuvert $base.Hote $base.Port)) {
            Write-Warning "PostgreSQL ne répond pas sur $($base.Hote):$($base.Port). Avec Docker : cd gespof-app-backend ; docker compose up -d database"
        }
    }

    Write-Etape 'Démarrage du serveur Symfony et du worker Messenger (.symfony.local.yaml)'
    $sortie = & symfony server:start -d 2>&1
    if ($LASTEXITCODE -ne 0) {
        $sortie | ForEach-Object { Write-Host $_ }
        Write-Warning 'Échec du démarrage. Relancez ce script : il nettoie les processus orphelins.'
        return
    }
    & symfony server:status

    Write-Etape 'Comptes par défaut'
    & php bin/console app:comptes-defaut:assurer --no-interaction
    if ($LASTEXITCODE -ne 0) {
        Write-Warning 'Comptes par défaut non créés (voir GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE dans .env.local).'
    }
} finally {
    Pop-Location
}

if ($Arreter -or $SansFront) { return }

Push-Location $front
try {
    if (-not (Test-Path (Join-Path $front 'node_modules'))) {
        Write-Etape 'Installation des dépendances front (npm ci)'
        & npm ci
    }
    Write-Etape 'Front Vite : http://localhost:8082 (Ctrl+C pour arrêter ; le back continue de tourner)'
    & npm run dev
} finally {
    Pop-Location
}
