<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Correspondants;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\MontantCorrespondant as Montant;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ResolutionCorrespondant as Resolution;

/** Calculs de la chaîne des correspondants. Pur : ne lit ni n'écrit rien. */
final class TraitementCorrespondantsCalcul
{
    /**
     * Statut d'un montant :
     *  - écarté : décision de l'agent ;
     *  - retenu ou hors SROT : compte connu, selon sa ligne effective dans ce sens ;
     *  - suivi ailleurs : compte inconnu ici, mais présent dans un autre référentiel ;
     *  - à classer : compte inconnu, avec la catégorie proposée par sa racine.
     *
     * @param callable(string): list<string> $referentielsDuCompte autres référentiels qui suivent un compte
     *
     * @return array{statut: string, ligne_srot: ?string, categorie: ?string, explication: ?string}
     */
    public static function classer(Resolution $referentiel, SensMontantCompte $sens, string $compte, ?string $motifEcart, callable $referentielsDuCompte): array
    {
        $connu = $referentiel->compte($compte) !== null;
        $r = $referentiel->resoudre($sens === SensMontantCompte::RECETTE ? 'R' : 'D', $compte);
        $categorie = $r['categorie'] ?? $referentiel->categorieProposee($compte);
        if ($motifEcart !== null) {
            return self::resultat(Montant::ECARTE, null, $categorie, null);
        }
        if ($r['statut'] === Resolution::LIGNE) {
            return self::resultat(Montant::RETENU, $r['ligne'], $categorie, null);
        }
        if ($r['statut'] === Resolution::HORS_SROT) {
            return self::resultat(Montant::HORS_SROT, null, $categorie, $r['motif']);
        }
        $ailleurs = $connu ? [] : $referentielsDuCompte($compte);

        return $ailleurs !== []
            ? self::resultat(Montant::SUIVI_AILLEURS, null, null, implode(', ', $ailleurs))
            : self::resultat(Montant::A_CLASSER, null, $categorie, null);
    }

    /**
     * Mois à lire : ceux qui manquent, et le mois affiché. Un mois clôturé n'est jamais relu.
     *
     * @param array<int|string, string> $lus mois → dernier jour lu
     *
     * @return array<int, string> mois → dernier jour à lire
     */
    public static function moisALire(array $lus, int $moisCloture, \DateTimeImmutable $fin): array
    {
        $out = [];
        $affiche = (int) $fin->format('n');
        for ($m = $moisCloture + 1; $m <= $affiche; ++$m) {
            $finDeMois = new \DateTimeImmutable(sprintf('%s-%02d-01 last day of this month', $fin->format('Y'), $m));
            // Un mois déjà lu plus loin que la date affichée ne se raccourcit pas.
            $jusquau = max($m === $affiche ? $fin->format('Y-m-d') : $finDeMois->format('Y-m-d'), $lus[$m] ?? '');
            if ($m === $affiche || ($lus[$m] ?? null) !== $jusquau) {
                $out[$m] = $jusquau;
            }
        }

        return $out;
    }

    /**
     * Total extrait et somme des statuts : toujours égaux.
     *
     * @param array<string, string> $parStatut statut → montant
     *
     * @return array{extrait: string, somme: string, ecart: string, equilibre: bool}
     */
    public static function conservation(string $extrait, array $parStatut): array
    {
        $somme = '0.00';
        foreach ($parStatut as $montant) {
            $somme = bcadd($somme, $montant, 2);
        }
        $ecart = bcsub($extrait, $somme, 2);

        return ['extrait' => bcadd($extrait, '0', 2), 'somme' => $somme, 'ecart' => $ecart, 'equilibre' => bccomp($ecart, '0', 2) === 0];
    }

    /**
     * Compare les montants de la chaîne à ceux du fichier DSI, au niveau du compte du référentiel (le
     * fichier donne une racine là où Oracle donne ses sous-comptes).
     *
     * @param list<array{sens: string, compte: string, mois: int, montant: string}>                                         $chaine
     * @param list<array{sens: string, compte: string, mois: int, montant: string, categorie: ?string, libelle: ?string}> $dsi
     *
     * @return array{
     *   comptes: list<array{sens: string, compte: string, mois: int, chaine: ?string, dsi: ?string, ecart: string, presence: string}>,
     *   categories: list<array{compte: string, referentiel: ?string, dsi: string}>
     * }
     */
    public static function comparerDsi(Resolution $referentiel, array $chaine, array $dsi): array
    {
        $lignes = [];
        foreach (['chaine' => $chaine, 'dsi' => $dsi] as $cote => $montants) {
            foreach ($montants as $m) {
                $compte = $referentiel->compte($m['compte'])['compte'] ?? $m['compte'];
                $cle = $m['sens'].'|'.$compte.'|'.$m['mois'];
                $lignes[$cle] ??= ['sens' => $m['sens'], 'compte' => $compte, 'mois' => $m['mois'], 'chaine' => null, 'dsi' => null];
                $lignes[$cle][$cote] = bcadd($lignes[$cle][$cote] ?? '0.00', $m['montant'], 2);
            }
        }
        ksort($lignes);

        $categories = [];
        foreach ($dsi as $m) {
            $connue = $referentiel->compte($m['compte']);
            if ($m['categorie'] !== null && $m['categorie'] !== '' && $m['categorie'] !== ($connue['categorie'] ?? null)) {
                $compte = $connue['compte'] ?? $m['compte'];
                $categories[$compte] = ['compte' => $compte, 'referentiel' => $connue['categorie'] ?? null, 'dsi' => $m['categorie']];
            }
        }
        ksort($categories);

        return [
            'comptes' => array_map(static fn (array $l): array => $l + [
                'ecart' => bcsub($l['chaine'] ?? '0', $l['dsi'] ?? '0', 2),
                'presence' => match (true) {
                    $l['dsi'] === null => 'CHAINE',
                    $l['chaine'] === null => 'DSI',
                    default => 'LES_DEUX',
                },
            ], array_values($lignes)),
            'categories' => array_values($categories),
        ];
    }

    /**
     * @return array{statut: string, ligne_srot: ?string, categorie: ?string, explication: ?string}
     */
    private static function resultat(string $statut, ?string $ligne, ?string $categorie, ?string $explication): array
    {
        return ['statut' => $statut, 'ligne_srot' => $ligne, 'categorie' => $categorie, 'explication' => $explication];
    }
}
