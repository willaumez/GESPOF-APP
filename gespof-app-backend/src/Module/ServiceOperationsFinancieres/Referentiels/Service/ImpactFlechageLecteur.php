<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\LigneFlecheeRepository;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DateFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Périodes à recalculer après une publication de règles : périodes non clôturées (ouverte, en
 * contrôle) dont des lignes fléchées (ligne_flechee) portent une version plus ancienne que celle
 * en vigueur à la fin de la période.
 *
 * ligne_flechee garde la version de la table de la dernière étape appliquée (REGLEMENTS, CORR_*,
 * TITRE_AVANCES, TITRE_AB) : une publication d'une table intermédiaire (ABCD, CDEL_CODE,
 * CDEL_EXERCICE) n'y est pas visible.
 */
final class ImpactFlechageLecteur
{
    /** Page à recalculer pour chaque source de ligne_flechee (null : Recettes › Correspondants). */
    public const PAGE_PAR_SOURCE = [
        'dep_auto_ordonnances' => 'ordonnances',
        'dep_auto_avances' => 'avances',
        'dep_auto_credits_delegues' => 'credits-delegues',
        'dep_auto_correspondants' => 'correspondants',
        'corr_recettes' => null,
    ];

    public function __construct(
        private readonly LigneFlecheeRepository $ligneFlecheeRepository,
        private readonly ReferentielLecteur $lecteur,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function impact(?string $table): array
    {
        if ($table !== null && !\in_array($table, OngletsFlechage::TABLES, true)) {
            throw new DonneesInvalidesException(sprintf('Table de fléchage inconnue : « %s ».', $table));
        }
        $tables = $table !== null ? [$table] : OngletsFlechage::TABLES;
        $lignes = $this->ligneFlecheeRepository->versionsParPeriode(
            $tables,
            [StatutPeriode::OUVERTE->value, StatutPeriode::EN_CONTROLE->value],
        );

        /** @var array<int, array<string, mixed>> $periodes */
        $periodes = [];
        foreach ($lignes as $l) {
            $enVigueur = $this->lecteur->versionEnVigueur(
                $l['flechage_table'],
                DateFlechage::finDeMois($l['annee'], $l['mois']),
            )?->getNumero();
            if ($enVigueur === null || ($l['version'] !== null && $l['version'] >= $enVigueur)) {
                continue;
            }

            $id = $l['periode_id'];
            $periodes[$id] ??= [
                'periode' => ['id' => $id, 'annee' => $l['annee'], 'mois' => $l['mois'], 'statut' => $l['statut']],
                'lignes' => 0,
                'pages' => [],
            ];
            $periodes[$id]['lignes'] += $l['lignes'];
            $cle = $l['source_table'].'|'.$l['flechage_table'];
            $page = $periodes[$id]['pages'][$cle] ?? [
                'source_table' => $l['source_table'],
                'page' => self::PAGE_PAR_SOURCE[$l['source_table']] ?? null,
                'table' => $l['flechage_table'],
                'version_appliquee' => $l['version'],
                'version_en_vigueur' => $enVigueur,
                'lignes' => 0,
            ];
            $page['lignes'] += $l['lignes'];
            if ($l['version'] === null || ($page['version_appliquee'] !== null && $l['version'] < $page['version_appliquee'])) {
                $page['version_appliquee'] = $l['version'];
            }
            $periodes[$id]['pages'][$cle] = $page;
        }

        $liste = array_values(array_map(
            static fn (array $p): array => ['pages' => array_values($p['pages'])] + $p,
            $periodes,
        ));

        return [
            'table' => $table,
            'nombre_periodes' => \count($liste),
            'periodes' => $liste,
        ];
    }
}
