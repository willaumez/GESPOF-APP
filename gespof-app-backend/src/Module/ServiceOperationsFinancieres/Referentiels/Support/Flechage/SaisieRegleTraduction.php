<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

use App\Shared\Exception\DonneesInvalidesException;

/**
 * Saisie métier de l'éditeur guidé → cellules de la table de décision (brief §4.2). Les
 * erreurs sont des phrases pour l'utilisateur. Pur.
 *
 * Saisie : {type, exercice?, titre?, natures?: {mode, valeurs}, natures_ig?, categorie?,
 * compte?, code, note?}.
 */
final class SaisieRegleTraduction
{
    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{table: string, cellules: array<string, string>, code: string, note: ?string}
     */
    public static function traduire(array $saisie): array
    {
        $table = strtoupper(trim((string) ($saisie['type'] ?? '')));
        if ($table === 'CDEL_CODE') {
            throw new DonneesInvalidesException(
                "Les crédits délégués ont deux règles fixes : on peut seulement changer leur ligne SROT.",
            );
        }
        if (!VocabulaireFlechage::estTypeOperation($table)) {
            throw new DonneesInvalidesException("Choisissez le type d'opération.");
        }

        $code = trim((string) ($saisie['code'] ?? ''));
        if ($code === '') {
            throw new DonneesInvalidesException('Choisissez la ligne SROT.');
        }
        $note = trim((string) ($saisie['note'] ?? ''));

        $cellules = match ($table) {
            'REGLEMENTS' => self::reglement($saisie),
            'ABCD' => self::avance($saisie),
            default => self::correspondant($saisie, $table === 'CORR_DEPENSES'),
        };
        $cellules['CODE'] = $code;

        return [
            'table' => $table,
            'cellules' => $cellules,
            'code' => $code,
            'note' => $note !== '' ? $note : null,
        ];
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, string>
     */
    private static function reglement(array $s): array
    {
        $cellules = ['TYPE' => self::exercice($s) === 'anterieur' ? 'ANT' : ''];

        $titre = (int) ($s['titre'] ?? 0);
        if (!isset(VocabulaireFlechage::TITRES[$titre])) {
            throw new DonneesInvalidesException('Choisissez le titre budgétaire (1 à 6).');
        }
        $cellules['TITRE'] = (string) $titre;

        $natures = \is_array($s['natures'] ?? null) ? $s['natures'] : ['mode' => 'toutes'];
        $mode = (string) ($natures['mode'] ?? 'toutes');
        $valeurs = self::valeurs($natures['valeurs'] ?? []);
        if ($mode === 'commencant') {
            if ($valeurs === []) {
                throw new DonneesInvalidesException('Indiquez le début des natures (3 ou 4 chiffres).');
            }
            $longueurs = array_unique(array_map('strlen', $valeurs));
            if (\count($longueurs) !== 1 || !\in_array($longueurs[array_key_first($longueurs)], [3, 4], true)
                || !self::chiffres($valeurs)) {
                throw new DonneesInvalidesException(
                    'Le début des natures doit avoir 3 ou 4 chiffres, le même nombre pour toutes.',
                );
            }
            $cellules[\strlen($valeurs[0]) === 3 ? 'NAT3' : 'NAT4'] = implode('|', $valeurs);
        } elseif ($mode === 'exactes') {
            if ($valeurs === [] || !self::chiffres($valeurs, 6)) {
                throw new DonneesInvalidesException('Les natures exactes ont 6 chiffres.');
            }
            $cellules['NAT'] = implode('|', $valeurs);
        }

        return $cellules;
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, string>
     */
    private static function avance(array $s): array
    {
        $valeurs = self::valeurs($s['natures_ig'] ?? []);
        if ($valeurs === [] || !self::chiffres($valeurs, 2)) {
            throw new DonneesInvalidesException('La nature IG a 2 chiffres (par exemple 51 ou 54, 55).');
        }

        return [
            'AVANCE_EXERCICE' => self::exercice($s) === 'anterieur' ? 'faux' : 'vrai',
            'C_NAT' => implode('|', $valeurs),
        ];
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, string>
     */
    private static function correspondant(array $s, bool $avecCompte): array
    {
        $categorie = trim((string) ($s['categorie'] ?? ''));
        if ($categorie === '') {
            throw new DonneesInvalidesException('Choisissez ou saisissez la catégorie du correspondant.');
        }
        if (preg_match('/[|!]/', $categorie) === 1) {
            throw new DonneesInvalidesException('La catégorie ne peut pas contenir les signes | ou !.');
        }
        $cellules = ['CATEGORIE' => $categorie];

        $comptes = $avecCompte ? self::valeurs($s['compte'] ?? []) : [];
        foreach ($comptes as $compte) {
            if (preg_match('/^[0-9A-Za-z][0-9A-Za-z.\-]*$/', $compte) !== 1) {
                throw new DonneesInvalidesException(sprintf('Le compte « %s » n\'est pas valide.', $compte));
            }
        }
        if ($comptes !== []) {
            $cellules['C_IT'] = implode('|', $comptes);
        }

        return $cellules;
    }

    /**
     * @param array<string, mixed> $s
     */
    private static function exercice(array $s): string
    {
        $exercice = (string) ($s['exercice'] ?? '');
        if (!\in_array($exercice, ['exercice', 'anterieur'], true)) {
            throw new DonneesInvalidesException("Indiquez s'il s'agit de l'exercice ou d'un exercice antérieur.");
        }

        return $exercice;
    }

    /**
     * Valeurs saisies : liste ou texte séparé par des virgules, espaces ou points-virgules.
     *
     * @return list<string>
     */
    private static function valeurs(mixed $brut): array
    {
        $liste = \is_array($brut) ? $brut : preg_split('/[\s,;|]+/', (string) $brut);
        $out = [];
        foreach ($liste ?: [] as $v) {
            $v = trim((string) $v);
            if ($v !== '' && !\in_array($v, $out, true)) {
                $out[] = $v;
            }
        }

        return $out;
    }

    /**
     * @param list<string> $valeurs
     */
    private static function chiffres(array $valeurs, ?int $longueur = null): bool
    {
        foreach ($valeurs as $v) {
            if (preg_match('/^\d+$/', $v) !== 1 || ($longueur !== null && \strlen($v) !== $longueur)) {
                return false;
            }
        }

        return true;
    }
}
