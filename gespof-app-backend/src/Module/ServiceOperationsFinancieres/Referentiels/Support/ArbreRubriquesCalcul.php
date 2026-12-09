<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

/**
 * Arbre de la nomenclature (rubriques de recettes ou de dépenses) : déplacement d'une rubrique
 * (changement de parent et position parmi ses frères), réordonnancement des frères, et
 * numérotation.
 *
 * Invariant posé après chaque modification : `ordre` est le rang global de la rubrique dans le
 * parcours en profondeur (parent avant ses enfants, frères dans l'ordre d'affichage) et
 * `niveau` sa profondeur (racine = 1). Les lectures « à plat » triées par ordre
 * (RecettesFiscalesModeService, TvaRecettesService) restent ainsi dans l'ordre de l'arbre.
 *
 * Pur : testé par ArbreRubriquesCalculTest.
 *
 * Un nœud est `['code' => string, 'parent' => ?string]`. Les listes de nœuds sont données
 * dans l'ordre d'affichage actuel (ordre, code) : l'ordre relatif des frères en est tiré.
 */
final class ArbreRubriquesCalcul
{
    /** Clé des racines dans la table des enfants (aucun code n'est vide). */
    private const RACINE = '';

    /**
     * Motif du refus d'un déplacement, ou null s'il est possible.
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     */
    public static function motifRefusDeplacement(array $noeuds, string $code, ?string $nouveauParent): ?string
    {
        $parents = self::parents($noeuds);
        if (!array_key_exists($code, $parents)) {
            return sprintf('Rubrique « %s » introuvable.', $code);
        }
        if ($nouveauParent === null) {
            return null;
        }
        if (!array_key_exists($nouveauParent, $parents)) {
            return sprintf('Parent « %s » introuvable.', $nouveauParent);
        }
        if ($nouveauParent === $code) {
            return 'Une rubrique ne peut pas être son propre parent.';
        }

        // Le nouveau parent ne doit pas être une sous-rubrique de la rubrique déplacée.
        $vus = [];
        for ($courant = $parents[$nouveauParent]; $courant !== null; $courant = $parents[$courant] ?? null) {
            if ($courant === $code) {
                return sprintf('Impossible de placer « %s » sous l\'une de ses propres sous-rubriques.', $code);
            }
            if (isset($vus[$courant])) {
                break;
            }
            $vus[$courant] = true;
        }

        return null;
    }

    /**
     * Place $code sous $nouveauParent (null = racine), au rang $position parmi ses nouveaux
     * frères (0 = en premier ; au-delà du dernier = en dernier). Le sous-arbre suit la rubrique.
     * Le déplacement doit avoir été accepté par motifRefusDeplacement().
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     *
     * @return array<string, array{parent: ?string, ordre: int, niveau: int}> par code
     */
    public static function deplacer(array $noeuds, string $code, ?string $nouveauParent, int $position): array
    {
        $enfants = self::enfants($noeuds);
        foreach ($enfants as $parent => $freres) {
            $enfants[$parent] = array_values(array_filter(
                $freres,
                static fn (string $c): bool => $c !== $code,
            ));
        }

        $cle = $nouveauParent ?? self::RACINE;
        $freres = $enfants[$cle] ?? [];
        $rang = max(0, min($position, count($freres)));
        array_splice($freres, $rang, 0, [$code]);
        $enfants[$cle] = $freres;

        return self::parcourir($enfants);
    }

    /**
     * Motif du refus d'un réordonnancement, ou null : $codes doit contenir exactement les
     * frères de $parent, sans doublon.
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     * @param list<string>                               $codes
     */
    public static function motifRefusReordonnancement(array $noeuds, ?string $parent, array $codes): ?string
    {
        if ($codes === []) {
            return 'La liste des codes est vide.';
        }
        $freres = self::enfants($noeuds)[$parent ?? self::RACINE] ?? [];
        if (count($codes) !== count($freres) || count(array_unique($codes)) !== count($codes)) {
            return 'La liste doit contenir exactement tous les frères, sans doublon.';
        }
        foreach ($codes as $c) {
            if (!in_array($c, $freres, true)) {
                return sprintf('Le code « %s » n\'appartient pas à ce niveau.', $c);
            }
        }

        return null;
    }

    /**
     * Range les frères de $parent dans l'ordre de $codes (accepté par
     * motifRefusReordonnancement()) et renumérote tout l'arbre.
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     * @param list<string>                               $codes
     *
     * @return array<string, array{parent: ?string, ordre: int, niveau: int}>
     */
    public static function reordonner(array $noeuds, ?string $parent, array $codes): array
    {
        $enfants = self::enfants($noeuds);
        $enfants[$parent ?? self::RACINE] = array_values($codes);

        return self::parcourir($enfants);
    }

    /**
     * Numérotation de l'arbre tel quel (ordre global et niveau), sans rien déplacer.
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     *
     * @return array<string, array{parent: ?string, ordre: int, niveau: int}>
     */
    public static function numeroter(array $noeuds): array
    {
        return self::parcourir(self::enfants($noeuds));
    }

    /**
     * @param list<array{code: string, parent: ?string}> $noeuds
     *
     * @return array<string, ?string>
     */
    private static function parents(array $noeuds): array
    {
        $parents = [];
        foreach ($noeuds as $n) {
            $parents[$n['code']] = $n['parent'];
        }

        return $parents;
    }

    /**
     * Enfants de chaque parent, dans l'ordre des nœuds. Un nœud dont le parent est inconnu est
     * traité comme une racine.
     *
     * @param list<array{code: string, parent: ?string}> $noeuds
     *
     * @return array<string, list<string>>
     */
    private static function enfants(array $noeuds): array
    {
        $parents = self::parents($noeuds);
        $enfants = [self::RACINE => []];
        foreach ($noeuds as $n) {
            $p = $n['parent'];
            $cle = $p !== null && array_key_exists($p, $parents) ? $p : self::RACINE;
            $enfants[$cle][] = $n['code'];
        }

        return $enfants;
    }

    /**
     * Parcours en profondeur depuis les racines.
     *
     * @param array<string, list<string>> $enfants
     *
     * @return array<string, array{parent: ?string, ordre: int, niveau: int}>
     */
    private static function parcourir(array $enfants): array
    {
        $resultat = [];
        $ordre = 0;
        $pile = [];
        foreach (array_reverse($enfants[self::RACINE] ?? []) as $racine) {
            $pile[] = [$racine, null, 1];
        }

        while ($pile !== []) {
            [$code, $parent, $niveau] = array_pop($pile);
            if (isset($resultat[$code])) {
                continue;
            }
            $resultat[$code] = ['parent' => $parent, 'ordre' => ++$ordre, 'niveau' => $niveau];
            foreach (array_reverse($enfants[$code] ?? []) as $enfant) {
                $pile[] = [$enfant, $code, $niveau + 1];
            }
        }

        return $resultat;
    }
}
