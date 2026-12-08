<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesOracleService;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\RecettesDouanieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\Service\RecettesPetrolieresService;
use App\Module\ServiceOperationsFinancieres\Recettes\Tva\TvaOracleService;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Remplit sof.oracle.cache pour les pages qui lisent Oracle à l'ouverture (rien n'est écrit
 * dans PostgreSQL) : l'utilisateur qui ouvre la page reçoit la lecture préchargée.
 * Appelle les mêmes méthodes que les contrôleurs, en relisant Oracle.
 */
final class PrechargeurLecturesOracle
{
    /** @var list<string> */
    public const CIBLES = [
        RecettesDouanieresService::LECTURE_LOT,
        RecettesDouanieresService::LECTURE_RUSID,
        RecettesPetrolieresService::LECTURE_OP_BEAC,
        RecettesPetrolieresService::LECTURE_ETAT_PAR_COMPTE,
        RecettesPetrolieresService::LECTURE_1812_201,
        TvaOracleService::LECTURE_RAP,
        TvaOracleService::LECTURE_REMBOURSEMENTS_DC,
        TvaOracleService::LECTURE_REMBOURSEMENTS_IG,
        DepensesOracleService::LECTURE_ETATS_LIQUIDATION,
    ];

    public function __construct(
        private readonly RecettesDouanieresService $douanes,
        private readonly RecettesPetrolieresService $petrole,
        private readonly TvaOracleService $tva,
        private readonly DepensesOracleService $depenses,
        private readonly SofOracleLignesCache $oracleCache,
    ) {
    }

    /**
     * @param string $debut AAAA-MM-JJ
     * @param string $fin   AAAA-MM-JJ
     *
     * @return array{statut: string, message: string}
     */
    public function precharger(string $cible, string $debut, string $fin, \DateTimeImmutable $lectureOracleDepuis): array
    {
        $cle = SofOracleLignesCache::cleLecture($cible, new \DateTimeImmutable($debut), new \DateTimeImmutable($fin));
        $deja = $this->oracleCache->dateExtraction($cle);
        if ($deja instanceof \DateTimeImmutable && $deja >= $lectureOracleDepuis) {
            return ['statut' => 'a_jour', 'message' => sprintf('Déjà lu à %s.', $deja->format('H:i'))];
        }

        $resultat = match ($cible) {
            RecettesDouanieresService::LECTURE_LOT => $this->douanes->extraireLot($debut, $fin, true),
            RecettesDouanieresService::LECTURE_RUSID => $this->douanes->extraireRusid($debut, $fin, true),
            RecettesPetrolieresService::LECTURE_OP_BEAC => $this->petrole->extraireOpBeac($debut, $fin, true),
            RecettesPetrolieresService::LECTURE_ETAT_PAR_COMPTE => $this->petrole->extraireEtatParCompte($debut, $fin, true),
            RecettesPetrolieresService::LECTURE_1812_201 => $this->petrole->extraireCompte1812201($debut, $fin, true),
            TvaOracleService::LECTURE_RAP => $this->tva->extraireRap($debut, $fin, true),
            TvaOracleService::LECTURE_REMBOURSEMENTS_DC => $this->tva->extraireRemboursementsDc($debut, $fin, true),
            TvaOracleService::LECTURE_REMBOURSEMENTS_IG => $this->tva->extraireRemboursementsIg($debut, $fin, true),
            DepensesOracleService::LECTURE_ETATS_LIQUIDATION => $this->depenses->extraireEtatsLiquidation($debut, $fin, true),
            default => throw new DonneesInvalidesException(sprintf('Cible de préchargement inconnue : %s', $cible)),
        };

        $nombre = $resultat['nombre'] ?? (\is_array($resultat['lignes'] ?? null) ? \count($resultat['lignes']) : null);

        return [
            'statut' => 'lu',
            'message' => $nombre !== null ? sprintf('%d ligne(s) lue(s).', (int) $nombre) : 'Lecture préchargée.',
        ];
    }
}
