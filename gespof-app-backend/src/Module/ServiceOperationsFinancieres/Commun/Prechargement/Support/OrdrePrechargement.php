<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue as Page;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurTraitementsMois as Traitement;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesOracleService;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\RecettesDouanieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\RecettesPetrolieresService;

/**
 * Ordre des chargements d'une période : les recettes (douanes, pétrole, fiscal, TVA, correspondants), puis les
 * dépenses, puis les états d'exécution qui en dépendent (décision du 2026-12-21).
 *
 * Les files Messenger rendent les messages dans l'ordre d'envoi : changer l'ordre se fait ici.
 */
final class OrdrePrechargement
{
    public const PAGE = 'page';
    public const LECTURE = 'lecture';
    public const TRAITEMENT = 'traitement';

    /** @var list<array{type: string, code: string}> */
    public const UNITES = [
        // Recettes : « Traitement du mois »
        ['type' => self::TRAITEMENT, 'code' => Traitement::DOUANES],
        ['type' => self::TRAITEMENT, 'code' => Traitement::PETROLE],
        ['type' => self::TRAITEMENT, 'code' => Traitement::FISCAL],
        ['type' => self::TRAITEMENT, 'code' => Traitement::TVA],
        ['type' => self::TRAITEMENT, 'code' => Traitement::CORRESPONDANTS],
        // Recettes : pages SROT douanes et pétrole
        ['type' => self::LECTURE, 'code' => RecettesDouanieresService::LECTURE_LOT],
        ['type' => self::LECTURE, 'code' => RecettesDouanieresService::LECTURE_RUSID],
        ['type' => self::LECTURE, 'code' => RecettesPetrolieresService::LECTURE_OP_BEAC],
        ['type' => self::LECTURE, 'code' => RecettesPetrolieresService::LECTURE_ETAT_PAR_COMPTE],
        ['type' => self::LECTURE, 'code' => RecettesPetrolieresService::LECTURE_1812_201],
        // Dépenses
        ['type' => self::PAGE, 'code' => Page::DEPENSES_ORDONNANCES],
        ['type' => self::PAGE, 'code' => Page::DEPENSES_AVANCES],
        ['type' => self::PAGE, 'code' => Page::DEPENSES_CDEL],
        ['type' => self::PAGE, 'code' => Page::DEPENSES_CORRESPONDANTS],
        ['type' => self::PAGE, 'code' => Page::DEPENSES_PERSONNEL_RCDD],
        ['type' => self::LECTURE, 'code' => DepensesOracleService::LECTURE_ETATS_LIQUIDATION],
        // Exécution et trésorerie
        ['type' => self::PAGE, 'code' => Page::EXECUTION_RAP],
        ['type' => self::PAGE, 'code' => Page::EXECUTION_DEPENSES],
        ['type' => self::PAGE, 'code' => Page::CUT_MVM],
    ];

    /** Type d'une cible de PrechargerLectureOracleMessage. */
    public static function typeCible(string $cible): string
    {
        return \in_array($cible, Traitement::CIBLES, true) ? self::TRAITEMENT : self::LECTURE;
    }
}
