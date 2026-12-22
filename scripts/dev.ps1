<#
.SYNOPSIS
    Démarre l'environnement de développement GESPOF : API Symfony + workers Messenger + front Vite.

.DESCRIPTION
    Par défaut (mode Caddy), l'API est servie par Caddy (gespof-app-backend/Caddyfile.dev) qui
    répartit les requêtes sur plusieurs php-cgi. Le Symfony CLI, lui, n'utilise qu'un seul php-cgi
    sous Windows et traite donc les requêtes une par une (mesuré : un appel de 0,3 s attendait
    158 s derrière une extraction Oracle). Prérequis : `scoop install caddy`.

    1. Arrête ce qui tourne déjà pour ce projet :
       - le serveur Caddy, les php-cgi et les workers lancés par ce script (var/dev-serveur.json) ;
       - un éventuel serveur Symfony CLI. Avec le Symfony CLI 5.8 sous Windows, `symfony
         server:stop` annonce un succès mais laisse souvent vivants le serveur, php-cgi et les
         workers ; le script termine lui-même l'arbre de processus du projet.
    2. Vérifie le port 8000 et PostgreSQL (hôte et port lus dans DATABASE_URL de .env.local ou .env).
    3. Démarre N php-cgi (127.0.0.1:9101…), Caddy sur http://127.0.0.1:8000 (gzip) et les workers
       Messenger (`async` + `sof_long`), relancés automatiquement par scripts\dev-worker.ps1.
       Avec -SymfonyCli : `symfony server:start -d` (.symfony.local.yaml) à la place.
    4. Crée les comptes par défaut manquants (app:comptes-defaut:assurer).
    5. Lance le front (`npm run dev`, http://localhost:8082) au premier plan ; Ctrl+C l'arrête.
       Le back continue de tourner : `scripts\dev.ps1 -Arreter` pour tout arrêter.

    Après une modification d'un handler Messenger : `php bin/console messenger:stop-workers`
    (les workers repartent avec le nouveau code). Le code servi par php-cgi est relu tout seul.

.PARAMETER Arreter
    Arrête le back (Caddy, php-cgi, workers, ou serveur Symfony CLI), puis quitte.

.PARAMETER SansFront
    Démarre uniquement le back.

.PARAMETER SymfonyCli
    Utilise `symfony server:start` (un seul php-cgi) au lieu de Caddy.

.PARAMETER ProcessusPhp
    Nombre de php-cgi derrière Caddy (requêtes traitées en parallèle). 4 par défaut.

.PARAMETER WorkersLongs
    Nombre de workers lisant la file `sof_long` (traitements longs en parallèle). 1 par défaut.

.PARAMETER WorkersPrechargement
    Nombre de workers lisant la file `sof_prechargement` (préchargement SOF en arrière-plan :
    synchronisations Oracle → PostgreSQL en parallèle, tant qu'un utilisateur SOF est connecté).
    3 par défaut ; 0 désactive la consommation (les cycles attendent dans la file).

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\dev.ps1
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -SansFront -ProcessusPhp 6
.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\dev.ps1 -Arreter
#>
param(
    [switch]$Arreter,
    [switch]$SansFront,
    [switch]$SymfonyCli,
    [ValidateRange(1, 16)][int]$ProcessusPhp = 4,
    [ValidateRange(1, 8)][int]$WorkersLongs = 1,
    [ValidateRange(0, 8)][int]$WorkersPrechargement = 3
)

$racine = Split-Path -Parent $PSScriptRoot
$back = Join-Path $racine 'gespof-app-backend'
$front = Join-Path $racine 'gespof-app-frontend'
$fichierEtat = Join-Path $back 'var\dev-serveur.json'
$port = 8000
$premierPortPhp = 9101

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

function Stop-ListeProcessus($Liste, [string]$Motif) {
    foreach ($p in $Liste) {
        try {
            Stop-Process -Id $p.ProcessId -Force -ErrorAction Stop
            Write-Host "  $($p.Name) $($p.ProcessId) arrêté ($Motif)"
        } catch {
            # déjà terminé
        }
    }
}

function Stop-ServeurCaddy {
    # Processus lancés par ce script : relus dans var/dev-serveur.json (PID + date de création,
    # pour ne jamais tuer un PID réutilisé), puis repli par ligne de commande.
    $processus = @(Get-CimInstance Win32_Process)
    $aArreter = @()
    if (Test-Path $fichierEtat) {
        try {
            $etat = Get-Content -Raw -Path $fichierEtat | ConvertFrom-Json
            foreach ($e in @($etat.processus)) {
                $p = $processus | Where-Object { [int]$_.ProcessId -eq [int]$e.pid } | Select-Object -First 1
                if ($null -ne $p -and $p.CreationDate.ToString('o') -eq [string]$e.cree_le) {
                    $aArreter += Get-ArbreProcessus ([int]$e.pid) $processus
                }
            }
        } catch {
            Write-Warning "  $fichierEtat illisible : repli sur la recherche par ligne de commande."
        }
    }
    $caddyfile = Join-Path $back 'Caddyfile.dev'
    foreach ($p in $processus) {
        $ligne = [string]$p.CommandLine
        if (($p.Name -eq 'caddy.exe' -and $ligne -like "*$caddyfile*") -or
            ($p.Name -eq 'powershell.exe' -and $ligne -like '*dev-worker.ps1*' -and $ligne -like "*$back*") -or
            ($p.Name -eq 'php-cgi.exe' -and $ligne -match '-b\s+127\.0\.0\.1:91\d\d\b')) {
            $aArreter += Get-ArbreProcessus ([int]$p.ProcessId) $processus
        }
    }
    # Un même processus peut être trouvé par le fichier d'état ET par sa ligne de commande.
    $aArreter = @($aArreter | Sort-Object ProcessId -Unique)
    # Superviseurs d'abord (sinon ils relancent leur worker), puis le reste.
    $superviseurs = @($aArreter | Where-Object { $_.Name -eq 'powershell.exe' })
    Stop-ListeProcessus $superviseurs 'superviseur de worker'
    Stop-ListeProcessus @($aArreter | Where-Object { $_.Name -ne 'powershell.exe' } | Sort-Object CreationDate -Descending) 'mode Caddy'
    if (Test-Path $fichierEtat) { Remove-Item $fichierEtat -Force }
}

function Stop-ServeurSymfonyCli {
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
    if ($racines.Count -eq 0) { return }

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
    Stop-ListeProcessus @($arbre | Where-Object {
        $encore.ContainsKey([int]$_.ProcessId) -and $encore[[int]$_.ProcessId] -eq $_.CreationDate
    }) 'survivant de server:stop'

    # 4. Pendant l'arrêt, le serveur relance parfois ses workers juste avant de mourir : on termine
    #    tout descendant d'un PID connu créé après le démarrage du serveur. Le sous-arbre est relevé
    #    AVANT de tuer : tuer un lanceur (shim scoop) fait disparaître son enfant.
    $connus = @{}
    foreach ($p in $arbre) { $connus[[int]$p.ProcessId] = $true }
    foreach ($r in $racines) { $connus[$r] = $true }
    for ($passe = 0; $passe -lt 5; $passe++) {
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
        Stop-ListeProcessus @($nouveaux | Sort-Object CreationDate -Descending) 'relancé pendant l''arrêt'
        Start-Sleep -Milliseconds 500
    }

    # php-cgi de ce projet restés orphelins (journal ~/.symfony5/log/<empreinte>.log).
    foreach ($p in @(Get-CimInstance Win32_Process -Filter "Name='php-cgi.exe'")) {
        foreach ($e in $empreintes.Keys) {
            if ($p.CommandLine -like "*$e.log*") {
                Stop-ListeProcessus @($p) 'php-cgi orphelin'
            }
        }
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

function Start-ServeurCaddy {
    $caddy = (Get-Command caddy -ErrorAction SilentlyContinue).Source
    if ($null -eq $caddy) {
        Write-Warning 'Caddy est introuvable : `scoop install caddy`, ou relancez avec -SymfonyCli.'
        return $false
    }
    $php = (Get-Command php -ErrorAction Stop).Source
    $phpCgi = Join-Path (Split-Path $php) 'php-cgi.exe'
    if (-not (Test-Path $phpCgi)) {
        Write-Warning "php-cgi.exe introuvable à côté de $php."
        return $false
    }
    $dossierLog = Join-Path $back 'var\log'
    New-Item -ItemType Directory -Force -Path $dossierLog | Out-Null

    $lances = @()
    # php-cgi s'arrête par défaut après 500 requêtes (PHP_FCGI_MAX_REQUESTS) : 0 = jamais.
    $env:PHP_FCGI_MAX_REQUESTS = '0'
    $adresses = @()
    for ($i = 0; $i -lt $ProcessusPhp; $i++) {
        $adresse = "127.0.0.1:$($premierPortPhp + $i)"
        $adresses += $adresse
        $lances += Start-Process -FilePath $phpCgi -ArgumentList '-b', $adresse -WorkingDirectory $back -WindowStyle Hidden -PassThru
    }

    $env:GESPOF_PORT = [string]$port
    $env:GESPOF_PUBLIC = (Join-Path $back 'public') -replace '\\', '/'
    $env:GESPOF_PHP_CGI = $adresses -join ' '
    $env:GESPOF_LOG = (Join-Path $dossierLog 'caddy-dev.log') -replace '\\', '/'
    $lances += Start-Process -FilePath $caddy -ArgumentList 'run', '--config', (Join-Path $back 'Caddyfile.dev'), '--adapter', 'caddyfile' -WorkingDirectory $back -WindowStyle Hidden -PassThru

    $superviseur = Join-Path $PSScriptRoot 'dev-worker.ps1'
    for ($i = 1; $i -le $WorkersLongs; $i++) {
        $transports = if ($i -eq 1) { '"async sof_page_active sof_long"' } else { '"sof_page_active sof_long"' }
        $journal = Join-Path $dossierLog "worker-$i.log"
        $lances += Start-Process -FilePath 'powershell.exe' -ArgumentList @(
            '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$superviseur`"",
            '-Back', "`"$back`"", '-Php', "`"$php`"", '-Transports', "`"$transports`"", '-Journal', "`"$journal`""
        ) -WindowStyle Hidden -PassThru
    }
    # Réservé à la page ouverte : jamais occupé par une production ou une actualisation.
    $lances += Start-Process -FilePath 'powershell.exe' -ArgumentList @(
        '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$superviseur`"",
        '-Back', "`"$back`"", '-Php', "`"$php`"", '-Transports', 'sof_page_active', '-Journal', "`"$(Join-Path $dossierLog 'worker-page-active.log')`""
    ) -WindowStyle Hidden -PassThru
    for ($i = 1; $i -le $WorkersPrechargement; $i++) {
        $journal = Join-Path $dossierLog "worker-prechargement-$i.log"
        $lances += Start-Process -FilePath 'powershell.exe' -ArgumentList @(
            '-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', "`"$superviseur`"",
            '-Back', "`"$back`"", '-Php', "`"$php`"", '-Transports', '"sof_prechargement_prioritaire sof_prechargement"', '-Journal', "`"$journal`""
        ) -WindowStyle Hidden -PassThru
    }

    $etat = @{
        demarre_le = (Get-Date).ToString('o')
        processus = @($lances | ForEach-Object {
            $p = Get-CimInstance Win32_Process -Filter "ProcessId=$($_.Id)"
            @{ pid = $_.Id; nom = $_.ProcessName; cree_le = $p.CreationDate.ToString('o') }
        })
    }
    $etat | ConvertTo-Json -Depth 4 | Set-Content -Encoding UTF8 -Path $fichierEtat

    for ($t = 0; $t -lt 30 -and -not (Test-PortOuvert '127.0.0.1' $port); $t++) {
        Start-Sleep -Milliseconds 500
    }
    if (-not (Test-PortOuvert '127.0.0.1' $port)) {
        Write-Warning "Caddy n'écoute pas sur le port $port : voir var\log\caddy-dev.log."
        return $false
    }
    Write-Host "  API      : http://127.0.0.1:$port  (Caddy → $ProcessusPhp php-cgi : $($adresses -join ', '))"
    Write-Host "  Workers  : $WorkersLongs (async + sof_long) + 1 réservé à la page ouverte (journaux var\log\worker-*.log)"
    Write-Host "  Préchargement : $WorkersPrechargement worker(s) sof_prechargement (var\log\worker-prechargement-N.log)"
    Write-Host "  Profiler : http://127.0.0.1:$port/_profiler"
    return $true
}

Push-Location $back
try {
    Write-Etape 'Arrêt du back éventuellement lancé'
    Stop-ServeurCaddy
    Stop-ServeurSymfonyCli

    if ($Arreter) {
        Write-Host 'Back arrêté.' -ForegroundColor Green
        return
    }

    $occupant = Get-NetTCPConnection -State Listen -LocalPort $port -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($null -ne $occupant) {
        $nom = (Get-Process -Id $occupant.OwningProcess -ErrorAction SilentlyContinue).ProcessName
        Write-Warning "Le port $port est déjà utilisé par $nom (PID $($occupant.OwningProcess)). Libérez-le, puis relancez."
        return
    }

    $base = Get-HotePortBase
    if ($null -ne $base) {
        Write-Etape "Vérification de PostgreSQL ($($base.Hote):$($base.Port))"
        if (-not (Test-PortOuvert $base.Hote $base.Port)) {
            Write-Warning "PostgreSQL ne répond pas sur $($base.Hote):$($base.Port). Avec Docker : cd gespof-app-backend ; docker compose up -d database"
        }
    }

    if ($SymfonyCli) {
        Write-Etape 'Démarrage du serveur Symfony CLI et des workers (.symfony.local.yaml)'
        $sortie = & symfony server:start -d 2>&1
        if ($LASTEXITCODE -ne 0) {
            $sortie | ForEach-Object { Write-Host $_ }
            Write-Warning 'Échec du démarrage. Relancez ce script : il nettoie les processus orphelins.'
            return
        }
        & symfony server:status
    } else {
        Write-Etape "Démarrage de Caddy, $ProcessusPhp php-cgi et $($WorkersLongs + 1 + $WorkersPrechargement) workers Messenger"
        if (-not (Start-ServeurCaddy)) {
            return
        }
    }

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
