<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesAutomatiseesService;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\NonRegressionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DateFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\ExempleCasFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\PhraseRegleCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\VocabulaireFlechage;

/**
 * Effet d'une modification des règles de fléchage, en clair (brief §4.4) : on rejoue, avec les
 * tables « avant » et « après », les cas de test des tables modifiées et les opérations réelles
 * des trois derniers mois disponibles en local (jamais Oracle).
 */
final class SimulationFlechageService
{
    private const MOIS = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril', 5 => 'mai', 6 => 'juin',
        7 => 'juillet', 8 => 'août', 9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

    /** Pages relues (et sens des correspondants) selon la table modifiée. */
    private const PAGES_PAR_TABLE = [
        'REGLEMENTS' => [['ordonnances', null], ['avances', null]],
        'ABCD' => [['avances', null]],
        'TITRE_AVANCES' => [['avances', null]],
        'TITRE_AB' => [['avances', null], ['credits-delegues', null]],
        'CDEL_CODE' => [['credits-delegues', null]],
        'CDEL_EXERCICE' => [['credits-delegues', null]],
        'CORR_DEPENSES' => [['correspondants', 'D']],
        'CORR_RECETTES' => [['correspondants', 'R']],
    ];

    private const EXEMPLES = 6;

    public function __construct(
        private readonly NonRegressionService $nonRegression,
        private readonly ReferentielLecteur $lecteur,
        private readonly FlechageDeterministeService $flechage,
        private readonly DepensesAutomatiseesService $depenses,
        private readonly PeriodeRepository $periodeRepository,
        private readonly NomenclatureFlechageLecteur $nomenclature,
    ) {
    }

    /**
     * @param array<string, TableDecision> $avant      tables appliquées « avant » à la place des
     *                                                versions en vigueur (brouillons à garder)
     * @param array<string, TableDecision> $modifiees tables « après » (seulement celles qui changent)
     *
     * @return array<string, mixed>
     */
    public function effet(array $avant, array $modifiees, \DateTimeImmutable $date): array
    {
        $apres = $modifiees + $avant;

        $parType = [];
        $totalChangent = 0;
        foreach ($modifiees as $code => $tableApres) {
            $tableAvant = $avant[$code] ?? $this->enVigueur($code, $date);
            $cas = $tableAvant instanceof TableDecision
                ? $this->nonRegression->comparer($this->lecteur->referentiel($code), $tableAvant, $tableApres, 10 * self::EXEMPLES)
                : ['total' => 0, 'changent' => 0, 'exemples' => []];
            $totalChangent += $cas['changent'];
            $parType[] = [
                'table' => $code,
                'libelle' => VocabulaireFlechage::libelleTable($code),
                'cas_test' => [
                    'total' => $cas['total'],
                    'changent' => $cas['changent'],
                    'exemples' => $this->exemples($code, $tableApres, $cas['exemples']),
                ],
            ];
        }

        $operations = $this->operations($avant, $apres, array_keys($modifiees), $date);

        return [
            'par_type' => $parType,
            'operations' => $operations,
            'sans_effet' => $totalChangent === 0 && $operations['changent'] === 0,
        ];
    }

    /**
     * @param array<string, TableDecision> $avant
     * @param array<string, TableDecision> $apres
     * @param list<string>                 $codes
     *
     * @return array<string, mixed>
     */
    private function operations(array $avant, array $apres, array $codes, \DateTimeImmutable $date): array
    {
        $periode = $this->periodeRepository->trouver((int) $date->format('Y'), (int) $date->format('n'));
        $moisFin = (int) $date->format('n');
        $moisDebut = max(1, $moisFin - 2);
        $resultat = [
            'disponible' => false,
            'de' => sprintf('%s %d', self::MOIS[$moisDebut], (int) $date->format('Y')),
            'a' => sprintf('%s %d', self::MOIS[$moisFin], (int) $date->format('Y')),
            'nombre' => 0,
            'changent' => 0,
            'montant_change' => '0.00',
            'repartition' => [],
        ];
        if (!$periode instanceof Periode) {
            return $resultat;
        }

        $pages = [];
        foreach ($codes as $code) {
            foreach (self::PAGES_PAR_TABLE[$code] ?? [] as [$page, $sens]) {
                $pages[$page.'|'.($sens ?? '')] = [$page, $sens];
            }
        }
        $compareTitre = array_intersect($codes, ['TITRE_AB', 'TITRE_AVANCES']) !== [];
        $numeros = [];
        $annee = $periode->getExercice()->getAnnee();

        /** @var array<string, array<string, mixed>> $repartition */
        $repartition = [];
        foreach ($pages as [$page, $sens]) {
            $domaine = $sens === 'R' ? DomaineFlechage::CORRESP_RECETTE : $this->depenses->domainePage($page);
            $nomenclature = $sens === 'R' ? 'R' : 'D';
            $lignes = $this->depenses->lignesLocales(
                $page,
                $periode,
                $sens === 'R' ? SensMontantCompte::RECETTE : null,
            );
            foreach ($lignes as $ligne) {
                $mois = (int) ($ligne['mois'] ?? 0);
                if ($mois < $moisDebut || $mois > $moisFin || !empty($ligne['doublon'])) {
                    continue;
                }
                $resultat['disponible'] = true;
                ++$resultat['nombre'];
                $dateLigne = DateFlechage::pourLigne($ligne, $annee, $mois);
                $a = $this->flechage->flecherAvec($avant, $numeros, $domaine, $ligne, $dateLigne);
                $b = $this->flechage->flecherAvec($apres, $numeros, $domaine, $ligne, $dateLigne);
                $deCode = $compareTitre ? 'titre '.($a['titre'] ?? 0) : $a['code'];
                $versCode = $compareTitre ? 'titre '.($b['titre'] ?? 0) : $b['code'];
                if ($a['code'] === $b['code'] && (!$compareTitre || $a['titre'] === $b['titre'])) {
                    continue;
                }
                $montant = (string) ($ligne['montant'] ?? '0.00');
                ++$resultat['changent'];
                $resultat['montant_change'] = bcadd($resultat['montant_change'], $montant, 2);
                $cle = $deCode.'→'.$versCode;
                $repartition[$cle] ??= [
                    'de' => $this->ligneSrot($nomenclature, $a['code'], $compareTitre ? $a['titre'] : null),
                    'vers' => $this->ligneSrot($nomenclature, $b['code'], $compareTitre ? $b['titre'] : null),
                    'nombre' => 0,
                    'montant' => '0.00',
                ];
                ++$repartition[$cle]['nombre'];
                $repartition[$cle]['montant'] = bcadd($repartition[$cle]['montant'], $montant, 2);
            }
        }
        $liste = array_values($repartition);
        usort($liste, static fn (array $x, array $y): int => bccomp($y['montant'], $x['montant'], 2));
        $resultat['repartition'] = $liste;

        return $resultat;
    }

    /**
     * Exemples distincts (un même texte peut venir de plusieurs cas : autre mode de règlement…).
     *
     * @param list<array{entrees: array<string, mixed>, avant: array<string, string>, apres: array<string, string>}> $cas
     *
     * @return list<array{texte: string, avant: string, apres: string}>
     */
    private function exemples(string $code, TableDecision $table, array $cas): array
    {
        $out = [];
        foreach ($cas as $e) {
            $exemple = [
                'texte' => ExempleCasFlechage::texte($code, $e['entrees']),
                'avant' => $this->sortie($code, $table, $e['avant']),
                'apres' => $this->sortie($code, $table, $e['apres']),
            ];
            $out[implode('|', $exemple)] ??= $exemple;
            if (\count($out) >= self::EXEMPLES) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * @return array{code: string, libelle: string}
     */
    private function ligneSrot(string $sens, string $code, ?int $titre): array
    {
        if ($titre !== null) {
            return ['code' => '', 'libelle' => PhraseRegleCalcul::sortieEnMots('TITRE_AB', (string) $titre)];
        }
        if (SegmentsFlechage::sortieExclue($code)) {
            return ['code' => '', 'libelle' => 'jamais compté ou à traiter'];
        }

        return ['code' => $code, 'libelle' => $this->nomenclature->libelle($sens, $code) ?? $code];
    }

    /**
     * Sortie d'un cas, en mots.
     *
     * @param array<string, string> $sorties
     */
    private function sortie(string $code, TableDecision $table, array $sorties): string
    {
        $col = SegmentsFlechage::colonneSortie($table);

        return PhraseRegleCalcul::sortieEnMots($code, (string) ($sorties[$col] ?? ''));
    }

    private function enVigueur(string $code, \DateTimeImmutable $date): ?TableDecision
    {
        $version = $this->lecteur->versionEnVigueur($code, $date);

        return $version !== null ? $this->lecteur->compiler($version) : null;
    }
}
