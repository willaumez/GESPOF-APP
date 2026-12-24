<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureAvance as Nature;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TitreGrandeNature as Titre;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

/**
 * Règles du référentiel « Avances au budget » (PHP pur) :
 * - exercice d'une avance : de l'exercice si les 2 derniers chiffres du compte sont ceux de l'année
 *   (4701-525 en 2025), sinon antérieure ;
 * - titre d'une nature : grande nature (2 premiers chiffres d'une nature à 6 chiffres) lue dans la
 *   grille ; une nature plus courte a la grande nature 0 ;
 * - nature à 2 chiffres ou vide : ligne SROT (ou motif hors SROT) du référentiel ;
 * - titre budgétaire (exécution) : 0 sans ligne SROT, sinon le titre, sinon celui de la nature à 2 chiffres.
 *
 * Les mêmes règles sont traduites en tables ABCD, TITRE_AB et TITRE_AVANCES, appliquées par le moteur de
 * fléchage à la place des versions paramétrables.
 */
final class TableAvancesCalcul
{
    public const TABLE_ABCD = 'ABCD';
    public const TABLE_TITRE = 'TITRE_AB';
    public const TABLE_TITRE_BUDGETAIRE = 'TITRE_AVANCES';

    /** Une nature de plus de 2 chiffres a 6 chiffres : sa grande nature est au-dessus de ce diviseur. */
    private const DIVISEUR_GRANDE_NATURE = 10000;
    /** Au-delà, une nature n'est plus « à 2 chiffres » : elle passe par les règles des règlements. */
    public const NATURE_COURTE_MAX = 99;

    /** Disponibilités dont un règlement peut aller dans la SROT (comme l'extraction : numéraire, bancaire). */
    public const DISPONIBILITES_RETENUES = ['N', 'B'];
    public const MOTIF_OPERATION_ORDRE = 'Opération d’ordre';

    private const SORTIE_VIDE = '(vide)';

    /** EXERCICE si les 2 derniers chiffres du compte sont ceux de l'année, sinon ANTERIEURE. */
    public static function exercice(mixed $compte, int $annee): string
    {
        $c = trim((string) ($compte ?? ''));

        return \strlen($c) >= 2 && substr($c, -2) === self::deuxChiffres($annee) ? Nature::EXERCICE : Nature::ANTERIEURE;
    }

    public static function deuxChiffres(int $annee): string
    {
        return sprintf('%02d', $annee % 100);
    }

    /** Nature entière, ou null si vide ou non numérique. */
    public static function nature(mixed $valeur): ?int
    {
        $v = trim((string) ($valeur ?? ''));

        return preg_match('/^\d+$/', $v) === 1 ? (int) $v : null;
    }

    public static function grandeNature(?int $nature): int
    {
        return $nature !== null && $nature >= self::DIVISEUR_GRANDE_NATURE ? intdiv($nature, self::DIVISEUR_GRANDE_NATURE) : 0;
    }

    /**
     * Titre d'une nature selon la grille (mode avance ou crédit délégué).
     *
     * @param list<Titre> $grille
     */
    public static function titre(?int $nature, array $grille, bool $creditDelegue = false): int
    {
        $gnat = self::grandeNature($nature);
        $autre = 0;
        foreach ($grille as $ligne) {
            if ($ligne->estAutre()) {
                $autre = $ligne->titre($creditDelegue);
            } elseif (\in_array($gnat, $ligne->getGrandesNatures(), true)) {
                return $ligne->titre($creditDelegue);
            }
        }

        return $autre;
    }

    /** Nature à 2 chiffres ou vide : classée par le référentiel (les autres par les règles des règlements). */
    public static function estNatureCourte(?int $nature): bool
    {
        return $nature === null || $nature <= self::NATURE_COURTE_MAX;
    }

    /**
     * Ligne du référentiel d'une nature à 2 chiffres (vide : la ligne sans nature), ou null si elle n'y est pas.
     *
     * @param list<Nature> $natures lignes actives
     */
    public static function ligneNature(?int $nature, array $natures): ?Nature
    {
        foreach ($natures as $n) {
            if ($nature === null ? $n->estNatureVide() : \in_array(sprintf('%02d', $nature), $n->getNatures(), true)) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Ligne SROT d'une nature à 2 chiffres ou vide : code, ou motif hors SROT ; null si la nature n'est
     * pas dans le référentiel (à classer).
     *
     * @param list<Nature> $natures
     *
     * @return array{code_srot: ?string, motif: ?string}|null
     */
    public static function ligneSrot(?int $nature, string $exercice, array $natures): ?array
    {
        $ligne = self::ligneNature($nature, $natures);

        return $ligne === null ? null : ['code_srot' => $ligne->code($exercice), 'motif' => $ligne->code($exercice) === null ? $ligne->motif($exercice) : null];
    }

    /**
     * Titre budgétaire pour l'exécution.
     *
     * @param list<Nature> $natures
     */
    public static function titreBudgetaire(?string $codeSrot, int $titre, ?int $nature, array $natures): int
    {
        if ($codeSrot === null || $codeSrot === '') {
            return 0;
        }
        if ($titre !== 0) {
            return $titre;
        }

        return self::estNatureCourte($nature) ? (self::ligneNature($nature, $natures)?->getTitreBudgetaire() ?? 0) : 0;
    }

    public static function disponibiliteRetenue(mixed $disponibilite): bool
    {
        return \in_array(strtoupper(trim((string) ($disponibilite ?? ''))), self::DISPONIBILITES_RETENUES, true);
    }

    // ------------------------------------------------------------------ tables du moteur

    /**
     * Table TITRE_AB : grandes natures → titre (CDEL : mode crédit délégué).
     *
     * @param list<Titre> $grille
     */
    public static function tableTitre(array $grille): TableDecision
    {
        $regles = [];
        $autre = null;
        $priorite = 100;
        foreach ($grille as $ligne) {
            if ($ligne->estAutre()) {
                $autre = $ligne;
                continue;
            }
            $gnat = implode('|', $ligne->getGrandesNatures());
            if ($ligne->getTitreAvance() === $ligne->getTitreCreditDelegue()) {
                $regles[] = new RegleDecision($priorite, VarianteRegle::TOUTES, ['GNAT' => $gnat, 'TITRE' => (string) $ligne->getTitreAvance()], null);
            } else {
                $regles[] = new RegleDecision($priorite, VarianteRegle::TOUTES, ['CDEL' => 'vrai', 'GNAT' => $gnat, 'TITRE' => (string) $ligne->getTitreCreditDelegue()], 'Crédits délégués');
                $regles[] = new RegleDecision($priorite + 5, VarianteRegle::TOUTES, ['CDEL' => 'faux', 'GNAT' => $gnat, 'TITRE' => (string) $ligne->getTitreAvance()], 'Avances au budget');
            }
            $priorite += 10;
        }
        if ($autre !== null && $autre->getTitreAvance() !== $autre->getTitreCreditDelegue()) {
            $regles[] = new RegleDecision(890, VarianteRegle::TOUTES, ['CDEL' => 'vrai', 'TITRE' => (string) $autre->getTitreCreditDelegue()], 'Autre grande nature');
        }
        $regles[] = new RegleDecision(900, VarianteRegle::TOUTES, ['TITRE' => (string) ($autre?->getTitreAvance() ?? 0)], 'Autre grande nature');

        return new TableDecision(self::TABLE_TITRE, [
            new DefinitionColonne('NAT', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 1),
            new DefinitionColonne('CDEL', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::BOOLEEN, null, 2),
            new DefinitionColonne('GNAT', RoleColonneReferentiel::DERIVEE, TypeColonneReferentiel::ENTIER, sprintf('ent(NAT/%d)', self::DIVISEUR_GRANDE_NATURE), 3),
            new DefinitionColonne('TITRE', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::ENTIER, null, 4),
        ], $regles);
    }

    /**
     * Table ABCD : opération d'ordre, puis par nature à 2 chiffres et exercice de l'avance (paramètre
     * @annee2), sinon rien (nature vide ou absente du référentiel).
     *
     * @param list<Nature> $natures lignes actives
     */
    public static function tableAbcd(array $natures): TableDecision
    {
        $regles = [new RegleDecision(10, VarianteRegle::TOUTES, ['C_NOP' => '!'.implode('|', self::DISPONIBILITES_RETENUES), 'CODE' => self::SORTIE_VIDE], self::MOTIF_OPERATION_ORDRE)];
        $priorite = 100;
        foreach ($natures as $n) {
            if ($n->estNatureVide()) {
                continue;
            }
            foreach ([Nature::EXERCICE => 'vrai', Nature::ANTERIEURE => 'faux'] as $exercice => $booleen) {
                $regles[] = new RegleDecision($priorite, VarianteRegle::TOUTES, [
                    'C_NAT' => implode('|', $n->getNatures()),
                    'AVANCE_EXERCICE' => $booleen,
                    'CODE' => $n->code($exercice) ?? self::SORTIE_VIDE,
                ], $n->code($exercice) === null ? $n->motif($exercice) : null);
                $priorite += 5;
            }
        }
        $regles[] = new RegleDecision(900, VarianteRegle::TOUTES, ['CODE' => self::SORTIE_VIDE], 'Nature absente ou à classer');

        return new TableDecision(self::TABLE_ABCD, [
            new DefinitionColonne('C_IT', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 1),
            new DefinitionColonne('C_NOP', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 2),
            new DefinitionColonne('C_NAT', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 3),
            new DefinitionColonne('AVANCE_EXERCICE', RoleColonneReferentiel::DERIVEE, TypeColonneReferentiel::BOOLEEN, 'egal(droite(C_IT,2),@annee2)', 4),
            new DefinitionColonne('CODE', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::TEXTE, null, 5),
        ], $regles);
    }

    /**
     * Table TITRE_AVANCES : 0 sans ligne SROT, le titre s'il est connu, sinon celui de la nature à 2 chiffres.
     *
     * @param list<Nature> $natures lignes actives
     */
    public static function tableTitreBudgetaire(array $natures): TableDecision
    {
        $regles = [
            new RegleDecision(10, VarianteRegle::TOUTES, ['CODE_RENSEIGNE' => 'faux', 'TITRE_BUD' => '0'], 'Pas de ligne SROT'),
            new RegleDecision(20, VarianteRegle::TOUTES, ['TITRE' => '!0', 'TITRE_BUD' => '=TITRE'], 'Titre déjà connu'),
        ];
        $priorite = 100;
        foreach ($natures as $n) {
            if (!$n->estNatureVide() && $n->getTitreBudgetaire() !== 0) {
                $regles[] = new RegleDecision($priorite, VarianteRegle::TOUTES, ['C_NAT' => implode('|', $n->getNatures()), 'TITRE_BUD' => (string) $n->getTitreBudgetaire()], null);
                $priorite += 10;
            }
        }
        $regles[] = new RegleDecision(900, VarianteRegle::TOUTES, ['TITRE_BUD' => '0'], 'Défaut');

        return new TableDecision(self::TABLE_TITRE_BUDGETAIRE, [
            new DefinitionColonne('C_NAT', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 1),
            new DefinitionColonne('CODE', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::TEXTE, null, 2),
            new DefinitionColonne('TITRE', RoleColonneReferentiel::ENTREE, TypeColonneReferentiel::ENTIER, null, 3),
            new DefinitionColonne('CODE_RENSEIGNE', RoleColonneReferentiel::DERIVEE, TypeColonneReferentiel::BOOLEEN, 'superieur(longueur(CODE),0)', 4),
            new DefinitionColonne('TITRE_BUD', RoleColonneReferentiel::SORTIE, TypeColonneReferentiel::ENTIER, null, 5),
        ], $regles);
    }
}
