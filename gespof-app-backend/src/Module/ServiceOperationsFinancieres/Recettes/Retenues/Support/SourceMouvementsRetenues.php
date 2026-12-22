<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Source des mouvements des comptes de retenues : fiche de compte importée, ou Oracle (IG). Le
 * paramètre « Source des montants » du référentiel choisit laquelle la chaîne lit.
 *
 * @phpstan-type MouvementLu array{compte: string, d_cpta: string, piece: ?string, libelle: ?string, debit: string, credit: string, origine: ?string}
 */
#[AutoconfigureTag(self::TAG)]
interface SourceMouvementsRetenues
{
    public const TAG = 'sof.retenues.source';

    /** Code du paramètre « Source des montants » (FICHE, ORACLE). */
    public function code(): string;

    /** Faux tant que la chaîne ne sait pas lire cette source. */
    public function disponible(): bool;

    /**
     * Mouvements de l'exercice, du 1er janvier au mois donné, pour ces comptes. Dates au format
     * AAAA-MM-JJ, montants positifs en FCFA (chaînes). Les comptes hors de la liste sont rendus aussi :
     * la chaîne les signale.
     *
     * @return array{mouvements: list<MouvementLu>, ignorees: int}
     */
    public function lire(int $annee, int $jusquauMois): array;
}
