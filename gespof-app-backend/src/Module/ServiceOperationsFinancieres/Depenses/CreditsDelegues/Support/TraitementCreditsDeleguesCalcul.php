<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Depenses\OperationCreditDelegue as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue as Ligne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul as Regles;

/**
 * Règles de la chaîne « Crédits délégués » (PHP pur) : statut d'un règlement, nature, totaux,
 * conservation, report SROT, écarts, bloc de l'exécution budgétaire, couverture du lot et refus de
 * clôture. L'exercice du crédit et la ligne SROT viennent du référentiel (TableCreditsDeleguesCalcul).
 */
final class TraitementCreditsDeleguesCalcul
{
    public const SOURCE_DECISION = 'DECISION';

    /** Caractères de la fin de la référence 2 qui portent la nature. */
    private const CHIFFRES_NATURE = 6;

    /** Clé d'un règlement : poste|date comptable|n° de règlement|n° de ligne. */
    public static function cle(mixed $poste, ?string $date, mixed $numero, mixed $ligne): string
    {
        return sprintf('%s|%s|%s|%s', trim((string) ($poste ?? '')), (string) $date, trim((string) ($numero ?? '')), trim((string) ($ligne ?? '')));
    }

    /** Nature : les 6 derniers caractères de la référence 2, s'ils sont des chiffres ; sinon null (illisible). */
    public static function nature(mixed $reference): ?int
    {
        $fin = substr(trim((string) ($reference ?? '')), -self::CHIFFRES_NATURE);

        return preg_match('/^\d{'.self::CHIFFRES_NATURE.'}$/', $fin) === 1 ? (int) $fin : null;
    }

    /**
     * Statut d'un règlement.
     *
     * @param array{exercice: string, source: string}    $exercice exercice du crédit (référentiel)
     * @param array<string, Ligne>                       $lignes   lignes SROT du référentiel
     * @param array{id: int, exercice: string}|null       $decision décision de l'agent sur sa clé
     *
     * @return array{statut: string, exercice: string, source_exercice: string, code_srot: ?string, motif: ?string, decision_id: ?int}
     */
    public static function classer(mixed $disponibilite, array $exercice, array $lignes, ?array $decision): array
    {
        $ex = $exercice['exercice'];
        $source = $exercice['source'];
        $decisionId = null;
        if ($source === Regles::SOURCE_NON_CONFORME && $decision !== null) {
            $ex = $decision['exercice'];
            $source = self::SOURCE_DECISION;
            $decisionId = $decision['id'];
        }
        $srot = Regles::ligneSrot($ex, $disponibilite, $lignes);
        $statut = match (true) {
            $srot['code_srot'] === null => Operation::HORS_SROT,
            $source === Regles::SOURCE_NON_CONFORME => Operation::A_CONFIRMER,
            default => Operation::RETENU,
        };

        return [
            'statut' => $statut,
            'exercice' => $ex,
            'source_exercice' => $source,
            'code_srot' => $srot['code_srot'],
            'motif' => $srot['motif'],
            'decision_id' => $decisionId,
        ];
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
     * Conservation : le total du mois dans le lot est égal à retenu + hors SROT + à confirmer.
     *
     * @param array<string, array{nb: int, montant: string}> $totaux
     *
     * @return array{total_lot: string, retenu: string, hors_srot: string, a_confirmer: string, somme: string, ecart: string, ok: bool}
     */
    public static function conservation(string $totalLot, array $totaux): array
    {
        $retenu = $totaux[Operation::RETENU]['montant'] ?? '0.00';
        $hors = $totaux[Operation::HORS_SROT]['montant'] ?? '0.00';
        $aConfirmer = $totaux[Operation::A_CONFIRMER]['montant'] ?? '0.00';
        $somme = bcadd(bcadd($retenu, $hors, 2), $aConfirmer, 2);
        $total = bcadd($totalLot, '0', 2);
        $ecart = bcsub($total, $somme, 2);

        return ['total_lot' => $total, 'retenu' => $retenu, 'hors_srot' => $hors, 'a_confirmer' => $aConfirmer, 'somme' => $somme, 'ecart' => $ecart, 'ok' => bccomp($ecart, '0', 2) === 0];
    }

    /**
     * Bloc « crédits délégués » de l'exécution budgétaire : règlements retenus ou à confirmer (à leur
     * proposition), exercice courant (ex) ou arriéré (ant), par titre. Le titre 0 (nature illisible)
     * compte dans les totaux, pas dans le détail par titre.
     *
     * @param iterable<array{statut: string, exercice: string, titre: int|string, montant: string|float|int}> $lignes
     *
     * @return array{ex: string, ant: string, par_titre: array<string, array{ex: string, ant: string}>}
     */
    public static function blocExecution(iterable $lignes): array
    {
        $ex = '0.00';
        $ant = '0.00';
        $parTitre = [];
        foreach ($lignes as $l) {
            if ($l['statut'] === Operation::HORS_SROT) {
                continue;
            }
            $cle = $l['exercice'] === Ligne::COURANT ? 'ex' : 'ant';
            $montant = bcadd((string) $l['montant'], '0', 2);
            if ($cle === 'ex') {
                $ex = bcadd($ex, $montant, 2);
            } else {
                $ant = bcadd($ant, $montant, 2);
            }
            $titre = (string) (int) $l['titre'];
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

    /** Le lot couvre le mois quand sa date de fin est au moins le dernier jour du mois. */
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
    public static function refusCloture(bool $calcule, bool $lotCouvre, int $aConfirmer, array $conservation): array
    {
        if (!$calcule) {
            return ['Le mois n’est pas calculé : lancez le calcul d’abord.'];
        }
        $refus = [];
        if (!$lotCouvre) {
            $refus[] = 'Le lot IG ne couvre pas le mois : importez le fichier ou relancez l’extraction, puis recalculez.';
        }
        if ($aConfirmer > 0) {
            $refus[] = sprintf('%d ligne%s à confirmer (n° d’AD non conforme) : confirmez l’exercice proposé ou choisissez l’autre.', $aConfirmer, $aConfirmer > 1 ? 's' : '');
        }
        if (!$conservation['ok']) {
            $refus[] = sprintf('La conservation est fausse (écart de %s) : relancez le calcul.', $conservation['ecart']);
        }

        return $refus;
    }
}
