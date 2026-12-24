<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Table de décision tenue par un référentiel métier à la place des versions paramétrables : le
 * moteur (ReferentielLecteur::compilerPourDate) applique alors la table donnée ici, pour toutes les
 * chaînes qui la citent. Exemple : REGLEMENTS, tenue par le référentiel « Règlements sur ordonnances ».
 */
#[AutoconfigureTag(self::TAG)]
interface SourceTableDecision
{
    public const TAG = 'sof.parametrable.source_table';

    /** Code de la table remplacée (REGLEMENTS). */
    public function code(): string;

    public function compiler(): TableDecision;
}
