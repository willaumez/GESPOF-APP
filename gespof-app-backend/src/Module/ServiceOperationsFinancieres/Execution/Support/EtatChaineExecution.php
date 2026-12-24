<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

/**
 * État d'une chaîne dépenses lue par l'exécution (avances au budget, crédits délégués) : le bloc
 * cumule janvier au mois affiché, donc chaque mois doit être calculé. Un mois non calculé (lot
 * absent ou calcul pas lancé) donne un bloc incomplet : l'exécution le dit au lieu d'afficher 0. Pur.
 */
final class EtatChaineExecution
{
    public const CODE_CONTROLE = 'CHAINE_NON_CALCULEE';

    private const MOIS = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    /**
     * @param list<int> $moisNonCalcules mois de 1 au mois affiché sans calcul
     *
     * @return array{cle: string, libelle: string, calcule: bool, mois_non_calcules: list<int>, lien: string, message: ?string}
     */
    public static function etat(string $cle, string $libelle, string $lien, array $moisNonCalcules, int $annee): array
    {
        $mois = array_values(array_unique(array_map('intval', $moisNonCalcules)));
        sort($mois);

        return [
            'cle' => $cle,
            'libelle' => $libelle,
            'calcule' => $mois === [],
            'mois_non_calcules' => $mois,
            'lien' => $lien,
            'message' => $mois === [] ? null : sprintf('%s : chaîne non calculée pour %s %d. Le bloc ne compte pas ces mois.', $libelle, self::listeMois($mois), $annee),
        ];
    }

    /**
     * Mois de 1 à $mois absents de la liste des mois calculés.
     *
     * @param list<int> $moisCalcules
     *
     * @return list<int>
     */
    public static function moisNonCalcules(array $moisCalcules, int $mois): array
    {
        return array_values(array_diff(range(1, max(1, $mois)), array_map('intval', $moisCalcules)));
    }

    /**
     * Contrôle de l'exécution pour une chaîne non calculée ; null si elle l'est.
     *
     * @param array{cle: string, calcule: bool, lien: string, message: ?string} $etat
     *
     * @return array{code: string, niveau: string, message: string, detail: array{chaine: string, lien: string}}|null
     */
    public static function controle(array $etat): ?array
    {
        if ($etat['calcule'] || $etat['message'] === null) {
            return null;
        }

        return [
            'code' => self::CODE_CONTROLE,
            'niveau' => 'AVERTISSEMENT',
            'message' => $etat['message'].' Lancez le calcul dans Traitement du mois.',
            'detail' => ['chaine' => $etat['cle'], 'lien' => $etat['lien']],
        ];
    }

    /**
     * @param list<int> $mois
     */
    private static function listeMois(array $mois): string
    {
        $noms = array_map(static fn (int $m): string => self::MOIS[$m] ?? (string) $m, $mois);
        if (\count($noms) === 1) {
            return $noms[0];
        }
        $dernier = array_pop($noms);

        return implode(', ', $noms).' et '.$dernier;
    }
}
