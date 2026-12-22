<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\DecisionTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MandatTva;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreTva;

/**
 * Calculs de la chaîne des remboursements de TVA. Ne lit ni n'écrit rien : données, décisions et
 * paramètres en entrée, résultat en sortie.
 *
 * Appariement un pour un (classeur Analyse TVA) : la n-ième occurrence d'un montant côté DC va avec
 * la n-ième côté IG, par date. En mode strict, le matricule doit aussi être le même.
 *
 * @phpstan-type Mandat array{
 *   id: int, cle: string, dat_regl: string, n_emis: string, n_regl: string, d_emis: ?string,
 *   matricule: ?string, montant: string, mode_disponibilite: ?string
 * }
 * @phpstan-type Reglement array{id: int, cle: string, d_cpta: string, n_regl: string, n_lig: string, matricule: ?string, montant: string, admis: bool}
 * @phpstan-type Decision array{decision: string, cle_reglement: ?string}
 */
final class TraitementTvaCalcul
{
    /** Disponibilités d'un décaissement ; un autre mode (R) est une compensation. */
    private const DECAISSEMENTS = ['N', 'B'];

    /**
     * Statut et classement de chaque mandat.
     *
     * @param list<Mandat>            $mandats
     * @param list<Reglement>         $reglements
     * @param array<string, Decision> $decisions  par clé de mandat
     * @param array<string, string>   $parametres {@see ParametreTva}
     * @param array<string, true>     $petroliers matricules de la liste TVA, sans zéros à gauche
     *
     * @return array<int, array{
     *   statut: string, reglement_id: ?int, exercice: string, ligne_srot: ?string, mois: ?int, petrole: bool,
     *   matricule_different: bool, montant_multiple: bool, motif_non_retrouve: ?string
     * }> par identifiant de mandat
     */
    public static function classer(array $mandats, array $reglements, array $decisions, array $parametres, array $petroliers, int $annee): array
    {
        $strict = ($parametres[ParametreTva::APPARIEMENT] ?? '') === ParametreTva::APPARIEMENT_STRICT;
        $paires = self::apparier($mandats, $reglements, $decisions, $strict);
        $parId = array_column($reglements, null, 'id');

        $occurrences = [];
        foreach ($mandats as $m) {
            if (!self::ecarte($m, $decisions)) {
                $occurrences[self::montant($m['montant'])] = ($occurrences[self::montant($m['montant'])] ?? 0) + 1;
            }
        }
        $sansNature = self::reglementsSansNature($mandats, $reglements, $decisions, $paires);

        $out = [];
        foreach ($mandats as $m) {
            $reglement = isset($paires[$m['id']]) ? $parId[$paires[$m['id']]] : null;
            $ecarte = self::ecarte($m, $decisions);
            $exercice = substr((string) $m['d_emis'], 0, 4) === (string) $annee ? MandatTva::COURANT : MandatTva::ANTERIEUR;
            $dateMois = ($parametres[ParametreTva::MOIS_RATTACHEMENT] ?? '') === ParametreTva::RATTACHEMENT_IG && $reglement !== null
                ? $reglement['d_cpta']
                : $m['dat_regl'];
            $out[$m['id']] = [
                'statut' => $ecarte ? MandatTva::ECARTE : ($reglement !== null ? MandatTva::RETENU : MandatTva::NON_RETROUVE),
                'reglement_id' => $reglement['id'] ?? null,
                'exercice' => $exercice,
                'ligne_srot' => $reglement !== null
                    ? ($parametres[$exercice === MandatTva::COURANT ? ParametreTva::LIGNE_COURANTS : ParametreTva::LIGNE_ARRIERES] ?? null)
                    : null,
                'mois' => $reglement !== null ? (int) substr($dateMois, 5, 2) : null,
                'petrole' => isset($petroliers[self::matricule($m['matricule'])]),
                'matricule_different' => $reglement !== null && self::matricule($m['matricule']) !== self::matricule($reglement['matricule']),
                'montant_multiple' => !$ecarte && $occurrences[self::montant($m['montant'])] > 1,
                'motif_non_retrouve' => match (true) {
                    $ecarte || $reglement !== null => null,
                    isset($sansNature[$m['id']]) => MandatTva::MOTIF_SANS_NATURE,
                    $m['mode_disponibilite'] !== null && !in_array($m['mode_disponibilite'], self::DECAISSEMENTS, true) => MandatTva::MOTIF_COMPENSATION,
                    default => null,
                },
            ];
        }

        return $out;
    }

    /**
     * Mandats qui changeraient de statut avec l'autre règle d'appariement.
     *
     * @param list<Mandat>            $mandats
     * @param list<Reglement>         $reglements
     * @param array<string, Decision> $decisions
     *
     * @return array{nombre: int, montant: string}
     */
    public static function comparerModes(array $mandats, array $reglements, array $decisions): array
    {
        $montant = self::apparier($mandats, $reglements, $decisions, false);
        $strict = self::apparier($mandats, $reglements, $decisions, true);
        $ecart = ['nombre' => 0, 'montant' => '0.00'];
        foreach ($mandats as $m) {
            if (isset($montant[$m['id']]) !== isset($strict[$m['id']])) {
                ++$ecart['nombre'];
                $ecart['montant'] = bcadd($ecart['montant'], $m['montant'], 2);
            }
        }

        return $ecart;
    }

    /**
     * Les choix de l'agent d'abord, puis les occurrences dans l'ordre des dates. Un choix devenu
     * impossible (règlement disparu, montant changé) retombe dans l'appariement automatique.
     *
     * @param list<Mandat>            $mandats
     * @param list<Reglement>         $reglements
     * @param array<string, Decision> $decisions
     *
     * @return array<int, int> mandat → règlement
     */
    public static function apparier(array $mandats, array $reglements, array $decisions, bool $strict): array
    {
        $admis = array_values(array_filter($reglements, static fn (array $r): bool => $r['admis']));
        $parCle = array_column($admis, null, 'cle');
        $paires = [];
        $pris = [];
        foreach ($mandats as $m) {
            $d = $decisions[$m['cle']] ?? null;
            $choisi = $d !== null && $d['decision'] === DecisionTva::APPARIER ? ($parCle[(string) $d['cle_reglement']] ?? null) : null;
            if ($choisi !== null && !isset($pris[$choisi['id']]) && bccomp($choisi['montant'], $m['montant'], 2) === 0) {
                $paires[$m['id']] = $choisi['id'];
                $pris[$choisi['id']] = true;
            }
        }

        $cle = static fn (array $l): string => self::montant($l['montant']).($strict ? '|'.self::matricule($l['matricule']) : '');
        usort($admis, static fn (array $a, array $b): int => [$a['d_cpta'], (int) $a['n_regl'], (int) $a['n_lig'], $a['cle']] <=> [$b['d_cpta'], (int) $b['n_regl'], (int) $b['n_lig'], $b['cle']]);
        $libres = [];
        foreach ($admis as $r) {
            if (!isset($pris[$r['id']])) {
                $libres[$cle($r)][] = $r['id'];
            }
        }
        usort($mandats, static fn (array $a, array $b): int => [$a['dat_regl'], (int) $a['n_emis'], (int) $a['n_regl'], $a['cle']] <=> [$b['dat_regl'], (int) $b['n_emis'], (int) $b['n_regl'], $b['cle']]);
        foreach ($mandats as $m) {
            $bloque = in_array($decisions[$m['cle']]['decision'] ?? null, [DecisionTva::ECARTER, DecisionTva::DESAPPARIER], true);
            if (isset($paires[$m['id']]) || $bloque || ($libres[$cle($m)] ?? []) === []) {
                continue;
            }
            $paires[$m['id']] = array_shift($libres[$cle($m)]);
        }

        return $paires;
    }

    /**
     * Mandats non retrouvés dont un règlement non admis (sans nature) a le même matricule et le même
     * montant : payés par banque, mais hors de la règle actuelle.
     *
     * @param list<Mandat>            $mandats
     * @param list<Reglement>         $reglements
     * @param array<string, Decision> $decisions
     * @param array<int, int>         $paires
     *
     * @return array<int, true>
     */
    private static function reglementsSansNature(array $mandats, array $reglements, array $decisions, array $paires): array
    {
        $libres = [];
        foreach ($reglements as $r) {
            if (!$r['admis']) {
                $cle = self::montant($r['montant']).'|'.self::matricule($r['matricule']);
                $libres[$cle] = ($libres[$cle] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($mandats as $m) {
            $cle = self::montant($m['montant']).'|'.self::matricule($m['matricule']);
            if (!isset($paires[$m['id']]) && !self::ecarte($m, $decisions) && ($libres[$cle] ?? 0) > 0) {
                $out[$m['id']] = true;
                --$libres[$cle];
            }
        }

        return $out;
    }

    /**
     * Montants reportés, par « ligne|mois|P ou H » : ceux de la clôture pour les mois clôturés, sinon
     * le total des mandats retenus.
     *
     * @param list<array{ligne_srot: string, mois: int, petrole: bool, montant: string}> $retenus
     * @param array<string, string>                                                     $clotures
     *
     * @return array<string, string>
     */
    public static function montantsReportes(array $retenus, array $clotures, int $moisCloture): array
    {
        $out = $clotures;
        foreach (self::totaux($retenus) as $cle => $montant) {
            if ((int) explode('|', $cle)[1] > $moisCloture) {
                $out[$cle] = $montant;
            }
        }

        return $out;
    }

    /**
     * Mois clôturés où le calcul du jour ne redonne pas le montant reporté.
     *
     * @param list<array{ligne_srot: string, mois: int, petrole: bool, montant: string}> $retenus
     * @param array<string, string>                                                     $clotures
     *
     * @return array<int, string> mois → écart (calcul − reporté), zéro compris s'il se compense entre lignes
     */
    public static function ecartsClotures(array $retenus, array $clotures, int $moisCloture): array
    {
        $totaux = self::totaux($retenus);
        $out = [];
        foreach (array_keys($totaux + $clotures) as $cle) {
            $mois = (int) explode('|', (string) $cle)[1];
            $ecart = bcsub($totaux[$cle] ?? '0', $clotures[$cle] ?? '0', 2);
            if ($mois <= $moisCloture && bccomp($ecart, '0', 2) !== 0) {
                $out[$mois] = bcadd($out[$mois] ?? '0.00', $ecart, 2);
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * @param list<array{ligne_srot: string, mois: int, petrole: bool, montant: string}> $retenus
     *
     * @return array<string, string>
     */
    public static function totaux(array $retenus): array
    {
        $out = [];
        foreach ($retenus as $r) {
            $cle = $r['ligne_srot'].'|'.$r['mois'].'|'.($r['petrole'] ? 'P' : 'H');
            $out[$cle] = bcadd($out[$cle] ?? '0.00', $r['montant'], 2);
        }

        return $out;
    }

    /** Matricule sans zéros à gauche ; vide = « 0 ». */
    public static function matricule(?string $matricule): string
    {
        return ltrim(trim((string) $matricule), '0') ?: '0';
    }

    /**
     * @param Mandat                  $mandat
     * @param array<string, Decision> $decisions
     */
    private static function ecarte(array $mandat, array $decisions): bool
    {
        return ($decisions[$mandat['cle']]['decision'] ?? null) === DecisionTva::ECARTER;
    }

    private static function montant(string $montant): string
    {
        return bcadd($montant, '0', 2);
    }
}
