<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Message;

/**
 * Cycle de préchargement SOF (transport sof_prechargement) : vérifie qu'un utilisateur SOF est
 * connecté, envoie une synchronisation par page et par lecture Oracle, puis se reprogramme
 * (DelayStamp, SOF_SYNC_INTERVAL). Sans utilisateur connecté, la chaîne s'arrête.
 *
 * $debut / $fin (AAAA-MM-JJ) : plage précise (connexion, nouvelle plage) ; null = plages actives.
 * $chaineId : identifiant de la chaîne de cycles (déclencheur « cycle ») ; un message d'une
 * ancienne chaîne est ignoré.
 *
 * $utilisateurId : chargement demandé par la plage affichée de cet utilisateur (file prioritaire) ;
 * null : cycle automatique. Absent des messages mis en file avant son ajout : lire avec « ?? null ».
 */
final class CyclePrechargementSofMessage
{
    public const CONNEXION = 'connexion';
    public const NOUVELLE_PLAGE = 'nouvelle_plage';
    public const CYCLE = 'cycle';
    public const MANUEL = 'manuel';

    public function __construct(
        public readonly ?string $debut,
        public readonly ?string $fin,
        public readonly string $declencheur,
        public readonly ?string $chaineId = null,
        public readonly ?int $utilisateurId = null,
    ) {
    }
}
