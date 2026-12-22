<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\MouvementRetenue as Mouvement;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;

/**
 * Règles de la chaîne des retenues pension et CNAMGS (pur, testé par TraitementRetenuesTest) : lecture
 * des fiches de comptes, clé stable d'un mouvement, statut, montant du mois.
 *
 * @phpstan-import-type MouvementLu from SourceMouvementsRetenues
 */
final class TraitementRetenuesCalcul
{
    /**
     * Fiches de comptes, du dépôt le plus récent au plus ancien : pour un compte et un mois, le premier
     * dépôt qui en contient l'emporte. Lignes hors de l'exercice ou après le mois : écartées ; lignes
     * illisibles (date, montant) : comptées dans `ignorees`.
     *
     * @param list<array{origine: string, lignes: list<array<string, mixed>>}> $fichiers
     *
     * @return array{mouvements: list<MouvementLu>, ignorees: int}
     */
    public static function mouvementsDesFiches(array $fichiers, int $annee, int $jusquauMois): array
    {
        $pris = [];
        $mouvements = [];
        $ignorees = 0;
        foreach ($fichiers as $fichier) {
            $parCompteMois = [];
            foreach ($fichier['lignes'] as $ligne) {
                $compte = trim((string) ($ligne['COMPTE'] ?? ''));
                $date = self::date($ligne['D_CPTA'] ?? null);
                $debit = self::montant($ligne['DEBIT'] ?? null);
                $credit = self::montant($ligne['CREDIT'] ?? null);
                if ($compte === '' || $date === null || $debit === null || $credit === null) {
                    ++$ignorees;
                    continue;
                }
                $mois = (int) substr($date, 5, 2);
                if ((int) substr($date, 0, 4) !== $annee || $mois > $jusquauMois) {
                    continue;
                }
                $parCompteMois[$compte.'|'.$mois][] = [
                    'compte' => $compte,
                    'd_cpta' => $date,
                    'piece' => self::texte($ligne['PIECE'] ?? null),
                    'libelle' => self::texte($ligne['LIBELLE'] ?? null),
                    'debit' => $debit,
                    'credit' => $credit,
                    'origine' => $fichier['origine'],
                ];
            }
            foreach ($parCompteMois as $cle => $lignes) {
                if (!isset($pris[$cle])) {
                    $pris[$cle] = true;
                    array_push($mouvements, ...$lignes);
                }
            }
        }

        return ['mouvements' => $mouvements, 'ignorees' => $ignorees];
    }

    /**
     * Un mouvement par sens : une ligne qui porte débit et crédit en donne deux. Clé stable :
     * compte|date|pièce|sens|montant, puis un rang pour les lignes identiques.
     *
     * @param list<MouvementLu> $lus
     *
     * @return list<array{cle: string, compte: string, d_cpta: string, mois: int, piece: ?string, libelle: ?string, sens: string, montant: string, origine: ?string}>
     */
    public static function mouvements(array $lus): array
    {
        $rangs = [];
        $out = [];
        foreach ($lus as $l) {
            foreach ([Mouvement::CREDIT => $l['credit'], Mouvement::DEBIT => $l['debit']] as $sens => $montant) {
                if (bccomp($montant, '0', 2) === 0) {
                    continue;
                }
                // Un montant négatif est lu comme l'autre sens (contre-passation).
                if (bccomp($montant, '0', 2) < 0) {
                    $sens = $sens === Mouvement::CREDIT ? Mouvement::DEBIT : Mouvement::CREDIT;
                    $montant = bcmul($montant, '-1', 2);
                }
                $montant = bcadd($montant, '0', 2);
                $base = implode('|', [$l['compte'], $l['d_cpta'], $l['piece'] ?? '', $sens, $montant]);
                $rangs[$base] = ($rangs[$base] ?? 0) + 1;
                $out[] = [
                    'cle' => mb_substr($base, 0, 150).'|'.$rangs[$base],
                    'compte' => $l['compte'],
                    'd_cpta' => $l['d_cpta'],
                    'mois' => (int) substr($l['d_cpta'], 5, 2),
                    'piece' => $l['piece'],
                    'libelle' => $l['libelle'],
                    'sens' => $sens,
                    'montant' => $montant,
                    'origine' => $l['origine'],
                ];
            }
        }

        return $out;
    }

    /**
     * Statut d'un mouvement et part comptée dans le mois.
     *
     * @param array<string, mixed> $comptes compte actif → libellé de ligne ; les autres comptes ne comptent pas
     * @param array<string, mixed> $inactifs compte inactif du référentiel → libellé de ligne
     *
     * @return array{statut: string, montant_retenu: string, explication: ?string}
     */
    public static function classer(string $compte, string $sens, string $montant, ?string $motifEcart, array $comptes, array $inactifs, string $parametre): array
    {
        $resultat = static fn (string $statut, string $retenu, ?string $explication): array => ['statut' => $statut, 'montant_retenu' => $retenu, 'explication' => $explication];
        if (!isset($comptes[$compte])) {
            return $resultat(Mouvement::HORS_REFERENTIEL, '0.00', isset($inactifs[$compte])
                ? 'Compte inactif dans le référentiel : non compté.'
                : 'Compte absent du référentiel Retenues pension et CNAMGS : non compté.');
        }
        if ($motifEcart !== null && $motifEcart !== '') {
            return $resultat(Mouvement::ECARTE, '0.00', null);
        }
        if ($sens === Mouvement::CREDIT) {
            return $resultat(Mouvement::RETENU, bcadd($montant, '0', 2), null);
        }

        return $parametre === ParametreRetenue::CREDITS_MOINS_DEBITS
            ? $resultat(Mouvement::RETENU, bcmul($montant, '-1', 2), 'Débit déduit (paramètre « Crédits − débits du mois »).')
            : $resultat(Mouvement::NON_COMPTE, '0.00', 'Débit : reversement à la caisse, non compté (paramètre « Crédits du mois »).');
    }

    /**
     * Le total lu égale toujours la somme des statuts : aucune ligne n'est perdue.
     *
     * @param array<string, string> $parStatut statut → montant lu
     *
     * @return array{lu: string, somme: string, ecart: string, equilibre: bool}
     */
    public static function conservation(string $lu, array $parStatut): array
    {
        $somme = '0.00';
        foreach ($parStatut as $montant) {
            $somme = bcadd($somme, $montant, 2);
        }
        $ecart = bcsub(bcadd($lu, '0', 2), $somme, 2);

        return ['lu' => bcadd($lu, '0', 2), 'somme' => $somme, 'ecart' => $ecart, 'equilibre' => bccomp($ecart, '0', 2) === 0];
    }

    /**
     * Montant du mois par compte : mouvements retenus plus ajustement.
     *
     * @param list<array{compte: string, mois: int, retenu: string}>  $retenus
     * @param list<array{compte: string, mois: int, montant: string}> $ajustements
     *
     * @return array<string, array<int, string>> compte → mois → montant
     */
    public static function montantsDuMois(array $retenus, array $ajustements): array
    {
        $out = [];
        foreach ([...array_map(static fn (array $r): array => [$r['compte'], $r['mois'], $r['retenu']], $retenus),
            ...array_map(static fn (array $a): array => [$a['compte'], $a['mois'], $a['montant']], $ajustements)] as [$compte, $mois, $montant]) {
            $out[$compte][$mois] = bcadd($out[$compte][$mois] ?? '0.00', $montant, 2);
        }

        return $out;
    }

    /** Compte d'une ligne du modèle Imputations : « Régime Général (4311-1) » → 4311-1. */
    public static function compteDuLibelle(string $libelle): ?string
    {
        return preg_match('/\((\d{4}-\d{1,3})\)/', $libelle, $m) === 1 ? $m[1] : null;
    }

    /** Date AAAA-MM-JJ d'une cellule : texte JJ/MM/AAAA, AAAA-MM-JJ, ou numéro de série Excel. */
    public static function date(mixed $valeur): ?string
    {
        if ($valeur instanceof \DateTimeInterface) {
            return $valeur->format('Y-m-d');
        }
        $texte = trim((string) ($valeur ?? ''));
        if ($texte === '') {
            return null;
        }
        if (is_numeric($texte) && (float) $texte > 20000 && (float) $texte < 80000) {
            return DateExcel::excelToDateTimeObject((float) $texte)->format('Y-m-d');
        }
        foreach (['!Y-m-d', '!d/m/Y', '!j/n/Y', '!d/m/y', '!j/n/y', '!Y-m-d H:i:s', '!d-m-Y', '!d.m.Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $texte);
            if ($date instanceof \DateTimeImmutable && $date->format(ltrim($format, '!')) === $texte) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    /** Montant d'une cellule (« 2 983 402 924,00 », « -1 500 ») ; vide = 0 ; null si illisible. */
    public static function montant(mixed $valeur): ?string
    {
        $texte = trim((string) ($valeur ?? ''));
        if ($texte === '' || $texte === '-') {
            return '0.00';
        }
        $texte = (string) preg_replace('/[\s\x{00A0}\x{202F}\']+/u', '', $texte);
        // Le dernier séparateur est décimal s'il est suivi de 1 ou 2 chiffres ; les autres groupent les milliers.
        if (preg_match('/^(.*)[.,](\d{1,2})$/', $texte, $m) === 1) {
            $texte = str_replace(['.', ','], '', $m[1]).'.'.$m[2];
        } else {
            $texte = str_replace(['.', ','], '', $texte);
        }

        return is_numeric($texte) ? bcadd($texte, '0', 2) : null;
    }

    private static function texte(mixed $valeur): ?string
    {
        $texte = trim((string) ($valeur ?? ''));

        return $texte !== '' ? mb_substr($texte, 0, 255) : null;
    }
}
