<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Depenses\LigneReglement as Ligne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;

/**
 * Règles de la chaîne « Règlements sur ordonnances » (PHP pur) : statut d'un règlement, totaux,
 * conservation, report SROT, écarts, couverture du lot et refus de clôture.
 */
final class TraitementReglementsCalcul
{
    public const EXERCICE_ANTERIEUR = 'ANT';
    public const EXERCICE_COURANT = 'COURANT';

    public const SANS_REGLE = 'Aucune règle active ne s’applique à ce règlement.';

    /** Clé d'un règlement : ordonnance|n° de règlement|date de règlement. */
    public static function cle(mixed $ordonnance, mixed $numero, ?string $date): string
    {
        return sprintf('%s|%s|%s', trim((string) ($ordonnance ?? '')), trim((string) ($numero ?? '')), (string) $date);
    }

    /** Antérieur : TYPE = ANT (exercice de l'ordonnance antérieur à l'année du règlement) ; tout le reste est courant. */
    public static function exercice(mixed $type): string
    {
        return str_contains(strtoupper((string) ($type ?? '')), 'ANT') ? self::EXERCICE_ANTERIEUR : self::EXERCICE_COURANT;
    }

    /**
     * Statut d'un règlement du lot.
     *
     * @param array<string, mixed>                                       $ligne    ligne du lot (est_doublon, titre, nat)
     * @param array{ordre: int, code: ?string, motif: ?string}|null      $regle    règle du référentiel qui s'applique, null : aucune
     * @param array{id: int, code_srot: ?string, motif_hors: ?string}|null $decision décision de l'agent sur sa clé
     *
     * @return array{statut: string, code_srot: ?string, motif: ?string, raison: ?string, regle_ordre: ?int, decision_id: ?int}
     */
    public static function classer(array $ligne, ?array $regle, ?array $decision): array
    {
        $vide = ['code_srot' => null, 'motif' => null, 'raison' => null, 'regle_ordre' => null, 'decision_id' => null];
        if (!empty($ligne['est_doublon'])) {
            return ['statut' => Ligne::DOUBLON] + $vide;
        }

        $raison = TableReglementsCalcul::motifAClasser($ligne['titre'] ?? null, $ligne['nat'] ?? null);
        if ($raison === null) {
            if ($regle !== null) {
                return [
                    'statut' => $regle['code'] !== null ? Ligne::RETENU : Ligne::HORS_SROT,
                    'code_srot' => $regle['code'],
                    'motif' => $regle['code'] === null ? $regle['motif'] : null,
                    'raison' => null,
                    'regle_ordre' => $regle['ordre'],
                    'decision_id' => null,
                ];
            }
            $raison = self::SANS_REGLE;
        }

        // Aucune règle ne classe la ligne : la décision de l'agent, s'il y en a une.
        if ($decision !== null) {
            return [
                'statut' => $decision['code_srot'] !== null ? Ligne::RETENU : Ligne::HORS_SROT,
                'code_srot' => $decision['code_srot'],
                'motif' => $decision['code_srot'] === null ? $decision['motif_hors'] : null,
                'raison' => $raison,
                'regle_ordre' => null,
                'decision_id' => $decision['id'],
            ];
        }

        return ['statut' => Ligne::A_CLASSER, 'raison' => $raison] + $vide;
    }

    /**
     * Nombre et montant par statut.
     *
     * @param iterable<array{statut: string, montant: string|float|int}> $lignes
     *
     * @return array<string, array{nb: int, montant: string}>
     */
    public static function totaux(iterable $lignes): array
    {
        $out = [];
        foreach (array_keys(Ligne::STATUTS) as $statut) {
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
     * Conservation : le total du mois dans le lot, hors doublons, est égal à retenu + hors SROT + à classer.
     *
     * @param array<string, array{nb: int, montant: string}> $totaux
     *
     * @return array{total_lot: string, retenu: string, hors_srot: string, a_classer: string, somme: string, ecart: string, ok: bool}
     */
    public static function conservation(string $totalLotHorsDoublons, array $totaux): array
    {
        $retenu = $totaux[Ligne::RETENU]['montant'] ?? '0.00';
        $hors = $totaux[Ligne::HORS_SROT]['montant'] ?? '0.00';
        $aClasser = $totaux[Ligne::A_CLASSER]['montant'] ?? '0.00';
        $somme = bcadd(bcadd($retenu, $hors, 2), $aClasser, 2);
        $total = bcadd($totalLotHorsDoublons, '0', 2);
        $ecart = bcsub($total, $somme, 2);

        return [
            'total_lot' => $total,
            'retenu' => $retenu,
            'hors_srot' => $hors,
            'a_classer' => $aClasser,
            'somme' => $somme,
            'ecart' => $ecart,
            'ok' => bccomp($ecart, '0', 2) === 0,
        ];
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
            if ($l['statut'] !== Ligne::RETENU || $l['code_srot'] === null) {
                continue;
            }
            $out[$l['code_srot']] = bcadd($out[$l['code_srot']] ?? '0.00', (string) $l['montant'], 2);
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
        if ($dateFin === null || $dateFin === '') {
            return false;
        }

        return substr($dateFin, 0, 10) >= self::finDuMois($annee, $mois);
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
    public static function refusCloture(bool $calcule, bool $lotCouvre, int $aClasser, array $conservation): array
    {
        if (!$calcule) {
            return ['Le mois n’est pas calculé : lancez le calcul d’abord.'];
        }
        $refus = [];
        if (!$lotCouvre) {
            $refus[] = 'Le lot XRGV ne couvre pas le mois : importez le fichier ou relancez l’extraction, puis recalculez.';
        }
        if ($aClasser > 0) {
            $refus[] = sprintf('%d règlement%s à classer : décidez d’une ligne SROT ou d’un motif hors SROT.', $aClasser, $aClasser > 1 ? 's' : '');
        }
        if (!$conservation['ok']) {
            $refus[] = sprintf('La conservation est fausse (écart de %s) : relancez le calcul.', $conservation['ecart']);
        }

        return $refus;
    }

    /**
     * Rapprochement par titre : montant retenu par la chaîne et montant du périmètre de l'exécution
     * budgétaire, sur les mêmes règlements.
     *
     * @param array<string, string> $chaine    titre → montant retenu par la chaîne
     * @param array<string, string> $execution titre → montant de l'exécution
     *
     * @return list<array{titre: string, chaine: string, execution: string, ecart: string}>
     */
    public static function rapprochement(array $chaine, array $execution): array
    {
        $titres = array_unique([...array_keys($chaine), ...array_keys($execution)]);
        usort($titres, static fn (string|int $a, string|int $b): int => [is_numeric($a) ? 0 : 1, (int) $a, (string) $a] <=> [is_numeric($b) ? 0 : 1, (int) $b, (string) $b]);
        $out = [];
        foreach ($titres as $t) {
            $c = bcadd($chaine[$t] ?? '0', '0', 2);
            $e = bcadd($execution[$t] ?? '0', '0', 2);
            $out[] = ['titre' => (string) $t, 'chaine' => $c, 'execution' => $e, 'ecart' => bcsub($c, $e, 2)];
        }

        return $out;
    }

    /** Titre lu comme dans l'exécution (« 03 » → « 3 », vide → « ? »). */
    public static function titre(mixed $titre): string
    {
        $t = ltrim(trim((string) ($titre ?? '')), '0');

        return $t !== '' ? $t : '?';
    }
}
