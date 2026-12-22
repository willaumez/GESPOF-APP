<?php

declare(strict_types=1);

/*
 * Lance un worker Messenger sous Symfony CLI (.symfony.local.yaml), en développement :
 *
 *     php bin/worker-dev.php messenger:consume sof_long --time-limit=3600 --memory-limit=256M
 *
 * Symfony CLI ne relance un worker que s'il se termine en erreur. Or un worker s'arrête proprement
 * (code 0) après --time-limit, --memory-limit ou messenger:stop-workers : il restait alors arrêté.
 * Ce lanceur exécute bin/console dans le même processus et finit toujours avec le code 1 : Symfony
 * CLI attend 5 s puis relance. Inutile avec scripts/dev.ps1 et systemd, qui relancent toujours.
 */

register_shutdown_function(static function (): void {
    exit(1);
});

$console = __DIR__.'/console';
// Le composant Runtime charge l'application désignée par SCRIPT_FILENAME.
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = $console;
$_SERVER['argv'][0] = $console;

require $console;
