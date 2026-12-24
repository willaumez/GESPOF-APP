<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Support;

/**
 * Règles de la chaîne Appuis, avances et emprunts, sans accès aux données : statut de la source d'un
 * mois, conservation, mois couverts par un dépôt, alertes, lecture d'un montant saisi.
 */
final class TraitementAppuisEmpruntsCalcul
{
    public const RECU = 'RECU';
    public const NEANT = 'NEANT';
    public const MANQUANT = 'MANQUANT';

    /** @var array<string, string> */
    public const STATUTS = [self::RECU => 'Reçu', self::NEANT => 'Néant confirmé', self::MANQUANT => 'Manquant'];

    /**
     * Statut de la source d'une ligne pour un mois. Calculée : un état déposé couvre le mois, ou la
     * grille donne un montant. Saisie : au moins une opération. Sinon « Néant confirmé » si l'agent l'a
     * confirmé, ou « Manquant ».
     */
    public static function statut(bool $calculee, bool $depot, string $montant, int $operations, bool $confirme): string
    {
        $recu = $calculee ? ($depot || bccomp($montant, '0', 2) !== 0) : $operations > 0;

        return match (true) {
            $recu => self::RECU,
            $confirme => self::NEANT,
            default => self::MANQUANT,
        };
    }

    /**
     * Conservation, mois par mois jusqu'au mois donné : le total fléché dans la SROT (lignes 83 à 89)
     * est égal à la somme des composantes (CodeM des lignes calculées, opérations des lignes saisies).
     *
     * @param array<int, string> $attendu mois → somme des composantes
     * @param array<int, string> $reporte mois → total fléché
     *
     * @return array{ok: bool, mois: list<array{mois: int, attendu: string, reporte: string, ecart: string}>}
     */
    public static function conservation(array $attendu, array $reporte, int $jusquau): array
    {
        $mois = [];
        $ok = true;
        for ($m = 1; $m <= $jusquau; ++$m) {
            $a = bcadd($attendu[$m] ?? '0', '0', 2);
            $r = bcadd($reporte[$m] ?? '0', '0', 2);
            $ecart = bcsub($r, $a, 2);
            $ok = $ok && bccomp($ecart, '0', 2) === 0;
            $mois[] = ['mois' => $m, 'attendu' => $a, 'reporte' => $r, 'ecart' => $ecart];
        }

        return ['ok' => $ok, 'mois' => $mois];
    }

    /**
     * Mois de l'exercice couverts par la plage d'un dépôt (début et fin AAAA-MM-JJ).
     *
     * @return list<int>
     */
    public static function moisCouverts(?string $debut, ?string $fin, int $annee): array
    {
        if ($debut === null || $fin === null || preg_match('/^\d{4}-\d{2}-\d{2}/', $debut) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}/', $fin) !== 1) {
            return [];
        }
        $de = max(sprintf('%04d-01', $annee), substr($debut, 0, 7));
        $a = min(sprintf('%04d-12', $annee), substr($fin, 0, 7));
        $mois = [];
        for ($m = 1; $m <= 12; ++$m) {
            $cle = sprintf('%04d-%02d', $annee, $m);
            if ($cle >= $de && $cle <= $a) {
                $mois[] = $m;
            }
        }

        return $mois;
    }

    /**
     * Mois où la source manque alors que le mois précédent en avait une (alerte non bloquante).
     *
     * @param array<int, string> $statuts mois → statut
     *
     * @return list<int>
     */
    public static function moisSansSource(array $statuts, int $jusquau): array
    {
        $out = [];
        for ($m = 2; $m <= $jusquau; ++$m) {
            if (($statuts[$m] ?? self::MANQUANT) === self::MANQUANT && ($statuts[$m - 1] ?? null) === self::RECU) {
                $out[] = $m;
            }
        }

        return $out;
    }

    /**
     * Montant saisi en FCFA : espaces et séparateurs de milliers acceptés, virgule ou point décimal.
     * Null si ce n'est pas un nombre.
     */
    public static function montant(mixed $valeur): ?string
    {
        if (is_int($valeur) || is_float($valeur)) {
            return bcadd(number_format((float) $valeur, 2, '.', ''), '0', 2);
        }
        $texte = str_replace(["\u{00A0}", "\u{202F}", ' '], '', trim((string) ($valeur ?? '')));
        if ($texte === '') {
            return null;
        }
        // Le dernier séparateur suivi d'un ou deux chiffres est décimal ; les autres séparent les milliers.
        if (preg_match('/^(.*)[.,](\d{1,2})$/', $texte, $m) === 1) {
            $texte = str_replace([',', '.'], '', $m[1]).'.'.$m[2];
        } else {
            $texte = str_replace([',', '.'], '', $texte);
        }

        return preg_match('/^-?\d+(\.\d{1,2})?$/', $texte) === 1 ? bcadd($texte, '0', 2) : null;
    }

    /** Dernier jour d'un mois (AAAA-MM-JJ). */
    public static function dernierJour(int $annee, int $mois): string
    {
        return (new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois)))->modify('last day of this month')->format('Y-m-d');
    }

    /** Valeur absolue d'un montant (les remboursements sont tantôt positifs, tantôt négatifs dans le CSV 42). */
    public static function absolu(string $montant): string
    {
        return bccomp($montant, '0', 2) < 0 ? bcmul($montant, '-1', 2) : bcadd($montant, '0', 2);
    }
}
