<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteCorrespondant;

/**
 * Ligne SROT d'un compte de correspondant, d'après le référentiel. Pur : ne lit ni n'écrit rien.
 *
 *  - le compte exact l'emporte sur une racine qui le couvre ;
 *  - la ligne particulière du compte l'emporte sur celle de la catégorie ;
 *  - une catégorie se compare par libellé exact, casse et accents compris (décision E-22).
 *
 * @phpstan-type CategorieRef array{id: int, libelle: string, R: ?string, D: ?string, motif_R: ?string, motif_D: ?string, actif: bool}
 * @phpstan-type CompteRef array{compte: string, libelle: string, inclut: bool, categorie: string, R: ?string, D: ?string, motif: ?string, actif: bool}
 * @phpstan-type RacineRef array{racine: string, categorie: ?string, actif: bool}
 * @phpstan-type ReferentielCorrespondants array{
 *   categories: array<array-key, CategorieRef>, comptes: array<string, CompteRef>, racines: array<array-key, RacineRef>
 * }
 * @phpstan-type Resolution array{statut: string, ligne: ?string, motif: ?string, exception: bool, categorie: ?string}
 */
final class ResolutionCorrespondant
{
    public const LIGNE = 'LIGNE';
    public const HORS_SROT = 'HORS_SROT';
    public const INCONNU = 'INCONNU';

    /** @var array<string, CompteRef> racines actives, de la plus longue à la plus courte */
    private readonly array $racinesDeComptes;

    /** @var array<string, list<array{priorite: int, categorie: string, comptes: list<string>, ligne: ?string, motif: ?string}>> */
    private array $regles = [];

    /**
     * @param ReferentielCorrespondants $referentiel
     */
    public function __construct(private readonly array $referentiel)
    {
        $racines = array_filter($referentiel['comptes'], static fn (array $c): bool => $c['actif'] && $c['inclut']);
        uksort($racines, static fn (string $a, string $b): int => strlen($b) <=> strlen($a) ?: strcmp($a, $b));
        $this->racinesDeComptes = $racines;
    }

    /**
     * Compte actif du référentiel qui couvre ce compte Oracle, ou null.
     *
     * @return CompteRef|null
     */
    public function compte(string $cIt): ?array
    {
        $exact = $this->referentiel['comptes'][$cIt] ?? null;
        if ($exact !== null && $exact['actif']) {
            return $exact;
        }
        foreach ($this->racinesDeComptes as $racine => $c) {
            if (str_starts_with($cIt, $racine)) {
                return $c;
            }
        }

        return null;
    }

    /** Catégorie proposée par la racine surveillée d'un compte inconnu, si elle est encore active. */
    public function categorieProposee(string $cIt): ?string
    {
        $racine = $this->referentiel['racines'][substr($cIt, 0, 4)] ?? null;
        $categorie = $racine !== null && $racine['actif'] ? $racine['categorie'] : null;

        return $categorie !== null && ($this->referentiel['categories'][$categorie]['actif'] ?? false) ? $categorie : null;
    }

    /**
     * Ligne SROT dans un sens. $categorie : celle d'une ligne du fichier DSI ; à défaut, celle du
     * compte dans le référentiel.
     *
     * @param 'R'|'D' $sens
     *
     * @return Resolution
     */
    public function resoudre(string $sens, string $cIt, ?string $categorie = null): array
    {
        $compte = $cIt !== '' ? $this->compte($cIt) : null;
        $libelle = $categorie !== null && $categorie !== '' ? $categorie : ($compte['categorie'] ?? null);

        $particuliere = $compte[$sens] ?? null;
        if ($particuliere !== null) {
            return $particuliere === CompteCorrespondant::HORS_SROT
                ? $this->resultat(self::HORS_SROT, null, $compte['motif'], true, $libelle)
                : $this->resultat(self::LIGNE, $particuliere, null, true, $libelle);
        }
        $c = $libelle !== null ? ($this->referentiel['categories'][$libelle] ?? null) : null;
        if ($c === null || !$c['actif']) {
            return $this->resultat(self::INCONNU, null, null, false, $libelle);
        }

        return $c[$sens] !== null
            ? $this->resultat(self::LIGNE, $c[$sens], null, false, $libelle)
            : $this->resultat(self::HORS_SROT, null, $c['motif_'.$sens], false, $libelle);
    }

    /**
     * Le référentiel d'un sens en règles, dans l'ordre d'application : lignes particulières des
     * comptes, puis catégories. Sert à la page « Règles de fléchage » et à sa trace.
     *
     * @param 'R'|'D' $sens
     *
     * @return list<array{priorite: int, categorie: string, comptes: list<string>, ligne: ?string, motif: ?string}>
     */
    public function regles(string $sens): array
    {
        if (isset($this->regles[$sens])) {
            return $this->regles[$sens];
        }
        $regles = [];
        foreach ($this->referentiel['comptes'] as $c) {
            if (!$c['actif'] || $c[$sens] === null) {
                continue;
            }
            $horsSrot = $c[$sens] === CompteCorrespondant::HORS_SROT;
            $cle = $c['categorie'].'|'.$c[$sens].'|'.($horsSrot ? $c['motif'] : '');
            $regles[$cle] ??= [
                'categorie' => $c['categorie'], 'comptes' => [], 'ligne' => $horsSrot ? null : $c[$sens], 'motif' => $horsSrot ? $c['motif'] : null,
            ];
            $regles[$cle]['comptes'][] = $c['compte'];
        }
        foreach ($this->referentiel['categories'] as $c) {
            if ($c['actif']) {
                $regles[] = ['categorie' => $c['libelle'], 'comptes' => [], 'ligne' => $c[$sens], 'motif' => $c[$sens] === null ? $c['motif_'.$sens] : null];
            }
        }
        $out = [];
        foreach (array_values($regles) as $i => $r) {
            $out[] = ['priorite' => 10 * ($i + 1)] + $r;
        }

        return $this->regles[$sens] = $out;
    }

    /**
     * @return Resolution
     */
    private function resultat(string $statut, ?string $ligne, ?string $motif, bool $exception, ?string $categorie): array
    {
        return ['statut' => $statut, 'ligne' => $ligne, 'motif' => $motif, 'exception' => $exception, 'categorie' => $categorie];
    }
}
