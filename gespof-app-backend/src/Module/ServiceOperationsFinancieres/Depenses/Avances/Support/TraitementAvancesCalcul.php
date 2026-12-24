<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Avances\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Depenses\OperationAvance as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureAvance as Nature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul as Regles;

/**
 * Règles de la chaîne « Avances au budget » (PHP pur) : statut d'un règlement, totaux, conservation,
 * report SROT, écarts, bloc de l'exécution budgétaire, couverture des lots et refus de clôture.
 * L'exercice de l'avance, le titre et la ligne SROT d'une nature à 2 chiffres viennent du référentiel
 * (TableAvancesCalcul) ; une nature à 6 chiffres passe par les règles des règlements (le service).
 */
final class TraitementAvancesCalcul
{
    public const MOTIF_A_CLASSER = 'Nature à 2 chiffres absente du référentiel';

    /** Clé d'un règlement : poste|date comptable|n° de règlement|n° de ligne. */
    public static function cle(mixed $poste, ?string $date, mixed $numero, mixed $ligne): string
    {
        return sprintf('%s|%s|%s|%s', trim((string) ($poste ?? '')), (string) $date, trim((string) ($numero ?? '')), trim((string) ($ligne ?? '')));
    }

    /**
     * Résultat d'un règlement avant décision.
     *
     * @param list<Nature>                                         $natures    lignes actives du référentiel
     * @param array{code_srot: ?string, motif: ?string, regle: ?int}|null $reglements résultat des règles des règlements (nature à 6 chiffres)
     *
     * @return array{statut: string, source: string, code_srot: ?string, motif: ?string, regle: ?int}
     */
    public static function classer(mixed $disponibilite, ?int $nature, string $exercice, array $natures, ?array $reglements): array
    {
        if (!Regles::disponibiliteRetenue($disponibilite)) {
            return ['statut' => Operation::HORS_SROT, 'source' => Operation::SOURCE_ORDRE, 'code_srot' => null, 'motif' => Regles::MOTIF_OPERATION_ORDRE, 'regle' => null];
        }
        if (Regles::estNatureCourte($nature)) {
            $ligne = Regles::ligneSrot($nature, $exercice, $natures);
            if ($ligne === null) {
                return ['statut' => Operation::A_CLASSER, 'source' => Operation::SOURCE_NATURES, 'code_srot' => null, 'motif' => self::MOTIF_A_CLASSER, 'regle' => null];
            }

            return ['statut' => $ligne['code_srot'] !== null ? Operation::RETENU : Operation::HORS_SROT, 'source' => Operation::SOURCE_NATURES] + $ligne + ['regle' => null];
        }
        $code = $reglements['code_srot'] ?? null;

        return [
            'statut' => $code !== null ? Operation::RETENU : Operation::HORS_SROT,
            'source' => Operation::SOURCE_REGLEMENTS,
            'code_srot' => $code,
            'motif' => $code === null ? ($reglements['motif'] ?? 'Aucune règle des règlements') : null,
            'regle' => $reglements['regle'] ?? null,
        ];
    }

    /**
     * Une décision s'applique à une ligne à classer, ou sans nature (hors SROT « nature absente ») :
     * ligne SROT ou hors SROT avec son motif.
     *
     * @param array{statut: string, source: string, code_srot: ?string, motif: ?string, regle: ?int} $resultat
     * @param array{id: int, code_srot: ?string, motif_hors: ?string}|null                           $decision
     *
     * @return array{statut: string, source: string, code_srot: ?string, motif: ?string, regle: ?int, decision_id: ?int}
     */
    public static function appliquerDecision(array $resultat, ?int $nature, ?array $decision): array
    {
        if ($decision === null || !self::decidable($resultat['statut'], $nature, $resultat['source'])) {
            return $resultat + ['decision_id' => null];
        }

        return [
            'statut' => $decision['code_srot'] !== null ? Operation::RETENU : Operation::HORS_SROT,
            'source' => Operation::SOURCE_DECISION,
            'code_srot' => $decision['code_srot'],
            'motif' => $decision['code_srot'] === null ? $decision['motif_hors'] : null,
            'regle' => null,
            'decision_id' => $decision['id'],
        ];
    }

    /** L'agent peut décider d'une ligne à classer, ou d'une ligne sans nature (disponibilité retenue). */
    public static function decidable(string $statut, ?int $nature, string $source): bool
    {
        return $statut === Operation::A_CLASSER
            || ($nature === null && \in_array($source, [Operation::SOURCE_NATURES, Operation::SOURCE_DECISION], true));
    }

    /**
     * @param iterable<array{statut: string, montant: string|float|int}> $lignes
     *
     * @return array<string, array{nb: int, montant: string}>
     */
    public static function totaux(iterable $lignes): array
    {
        $out = [];
        foreach (array_keys(Operation::STATUTS) as $statut) {
            $out[$statut] = ['nb' => 0, 'montant' => '0.00'];
        }
        foreach ($lignes as $l) {
            $s = (string) $l['statut'];
            $out[$s] ??= ['nb' => 0, 'montant' => '0.00'];
            ++$out[$s]['nb'];
            $out[$s]['montant'] = bcadd($out[$s]['montant'], (string) $l['montant'], 2);
        }

        return $out;
    }

    /**
     * Conservation : le total du mois dans les deux lots est égal à retenu + hors SROT + à classer.
     *
     * @param array<string, array{nb: int, montant: string}> $totaux
     *
     * @return array{total_lot: string, retenu: string, hors_srot: string, a_classer: string, somme: string, ecart: string, ok: bool}
     */
    public static function conservation(string $totalLots, array $totaux): array
    {
        $retenu = $totaux[Operation::RETENU]['montant'] ?? '0.00';
        $hors = $totaux[Operation::HORS_SROT]['montant'] ?? '0.00';
        $aClasser = $totaux[Operation::A_CLASSER]['montant'] ?? '0.00';
        $somme = bcadd(bcadd($retenu, $hors, 2), $aClasser, 2);
        $total = bcadd($totalLots, '0', 2);
        $ecart = bcsub($total, $somme, 2);

        return ['total_lot' => $total, 'retenu' => $retenu, 'hors_srot' => $hors, 'a_classer' => $aClasser, 'somme' => $somme, 'ecart' => $ecart, 'ok' => bccomp($ecart, '0', 2) === 0];
    }

    /**
     * Bloc « avances » de l'exécution budgétaire : règlements retenus, avance de l'exercice (ex) ou
     * antérieure (ant), par titre budgétaire. Le titre budgétaire 0 compte dans les totaux, pas dans le
     * détail par titre.
     *
     * @param iterable<array{statut: string, exercice: string, titre_budgetaire: int|string, montant: string|float|int}> $lignes
     *
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    public static function blocExecution(iterable $lignes): array
    {
        $ex = '0.00';
        $ant = '0.00';
        $parTitre = [];
        foreach ($lignes as $l) {
            if ($l['statut'] !== Operation::RETENU) {
                continue;
            }
            $cle = $l['exercice'] === Nature::EXERCICE ? 'ex' : 'ant';
            $montant = bcadd((string) $l['montant'], '0', 2);
            if ($cle === 'ex') {
                $ex = bcadd($ex, $montant, 2);
            } else {
                $ant = bcadd($ant, $montant, 2);
            }
            $titre = (string) (int) $l['titre_budgetaire'];
            if ($titre === '0') {
                continue;
            }
            $parTitre[$titre] ??= ['ex' => '0.00', 'ant' => '0.00'];
            $parTitre[$titre][$cle] = bcadd($parTitre[$titre][$cle], $montant, 2);
        }
        ksort($parTitre, SORT_NUMERIC);

        return ['ex' => $ex, 'ant' => $ant, 'par_titre' => $parTitre];
    }

    /**
     * Montant reporté par ligne SROT : les règlements retenus seulement.
     *
     * @param iterable<array{statut: string, code_srot: ?string, montant: string|float|int}> $lignes
     *
     * @return array<string, string> code → montant
     */
    public static function report(iterable $lignes): array
    {
        $out = [];
        foreach ($lignes as $l) {
            if ($l['statut'] === Operation::RETENU && $l['code_srot'] !== null) {
                $out[$l['code_srot']] = bcadd($out[$l['code_srot']] ?? '0.00', (string) $l['montant'], 2);
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Écarts entre deux reports (code → montant), lignes inchangées omises.
     *
     * @param array<string, string> $avant
     * @param array<string, string> $apres
     *
     * @return list<array{code: string, avant: string, apres: string, ecart: string}>
     */
    public static function ecarts(array $avant, array $apres): array
    {
        $codes = array_unique([...array_keys($avant), ...array_keys($apres)]);
        sort($codes);
        $out = [];
        foreach ($codes as $code) {
            $a = bcadd($avant[$code] ?? '0', '0', 2);
            $b = bcadd($apres[$code] ?? '0', '0', 2);
            if (bccomp($a, $b, 2) !== 0) {
                $out[] = ['code' => (string) $code, 'avant' => $a, 'apres' => $b, 'ecart' => bcsub($b, $a, 2)];
            }
        }

        return $out;
    }

    /** Un lot couvre le mois quand sa date de fin est au moins le dernier jour du mois. */
    public static function lotCouvre(?string $dateFin, int $annee, int $mois): bool
    {
        return $dateFin !== null && $dateFin !== '' && substr($dateFin, 0, 10) >= self::finDuMois($annee, $mois);
    }

    public static function finDuMois(int $annee, int $mois): string
    {
        return (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->modify('last day of this month')->format('Y-m-d');
    }

    /**
     * Raisons qui empêchent de clôturer un mois (vide : la clôture est possible).
     *
     * @param array{ok: bool, ecart: string} $conservation
     *
     * @return list<string>
     */
    public static function refusCloture(bool $calcule, bool $lotsCouvrent, int $aClasser, array $conservation): array
    {
        if (!$calcule) {
            return ['Le mois n’est pas calculé : lancez le calcul d’abord.'];
        }
        $refus = [];
        if (!$lotsCouvrent) {
            $refus[] = 'Les deux lots IG (4701-5 et 4706-1) ne couvrent pas le mois : importez les fichiers ou relancez les extractions, puis recalculez.';
        }
        if ($aClasser > 0) {
            $refus[] = sprintf('%d ligne%s à classer (nature à 2 chiffres absente du référentiel) : décidez, ou complétez le référentiel.', $aClasser, $aClasser > 1 ? 's' : '');
        }
        if (!$conservation['ok']) {
            $refus[] = sprintf('La conservation est fausse (écart de %s) : relancez le calcul.', $conservation['ecart']);
        }

        return $refus;
    }
}
