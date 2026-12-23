<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;

/**
 * Évalue les formules Imputations (SPEC §6.5 / CSV 42) pour un mois donné.
 */
final class ImputationsCalculEngine
{
    /** @var array<string, TypeGrille> */
    private const FEUILLES = [
        'dette brute' => TypeGrille::DETTE_BRUTE,
        'récap bta ota' => TypeGrille::RECAP_BTA_OTA,
        'recap bta ota' => TypeGrille::RECAP_BTA_OTA,
        'principal facilités' => TypeGrille::FACILITES,
        'principal facilites' => TypeGrille::FACILITES,
        'agios et intérets sur facilités' => TypeGrille::AGIOS,
        'agios et interets sur facilites' => TypeGrille::AGIOS,
        'agios et intérêts sur facilités' => TypeGrille::AGIOS,
        'riposte' => TypeGrille::FONDS_COVID,
        'solidarité' => TypeGrille::FONDS_COVID,
        'solidarite' => TypeGrille::FONDS_COVID,
    ];

    /**
     * @param list<array<string, mixed>> $modele
     * @param array<string, array<string, string>> $auxiliaires type->codeLigne->montant
     * @param array<int, string> $saisies ligne->montant déjà saisi (lignes CHAINE : copie de la chaîne)
     *
     * @return array<int, string> ligne -> montant FCFA
     */
    public function evaluerMois(array $modele, array $auxiliaires, array $saisies): array
    {
        /** @var array<int, string> $vals */
        $vals = [];
        foreach ($modele as $m) {
            $ligne = (int) $m['ligne'];
            $role = (string) $m['role'];
            if (ImputationsModele::estValeurFournie($role)) {
                $vals[$ligne] = $saisies[$ligne] ?? '0.00';
            } else {
                $vals[$ligne] = '0.00';
            }
        }

        // Multi-passes pour AGREGAT / CALCULEE (dépendances croisées).
        for ($pass = 0; $pass < 12; ++$pass) {
            $change = false;
            foreach ($modele as $m) {
                $ligne = (int) $m['ligne'];
                $role = (string) $m['role'];
                if (ImputationsModele::estValeurFournie($role)) {
                    continue;
                }
                $formule = $m['formule'] ?? null;
                if (!\is_string($formule) || $formule === '') {
                    continue;
                }
                $nouveau = $this->evaluerFormule($formule, $vals, $auxiliaires);
                if (bccomp($nouveau, $vals[$ligne] ?? '0.00', 2) !== 0) {
                    $vals[$ligne] = $nouveau;
                    $change = true;
                }
            }
            if (!$change) {
                break;
            }
        }

        return $vals;
    }

    /**
     * Termes d'une formule faite seulement de références à des feuilles auxiliaires
     * (« =+'Récap BTA OTA'!C3+'Récap BTA OTA'!C6 ») : signe, grille et cellule. Une formule d'une autre
     * forme (SUM, Cn, constante) ne donne aucun terme.
     *
     * @return list<array{signe: int, grille: TypeGrille, cellule: string}>
     */
    public function termesFeuilles(string $formule): array
    {
        $f = str_replace(' ', '', ltrim(ltrim($formule), '='));
        $termes = [];
        foreach (preg_split('/(?=[+-])/', $f) ?: [] as $tok) {
            if ($tok === '' || $tok === '+') {
                continue;
            }
            $signe = str_starts_with($tok, '-') ? -1 : 1;
            $tok = ltrim($tok, '+-');
            if (preg_match("/^'?([^'!]+)'?!([A-Za-z]+\\d+)$/u", $tok, $m) !== 1) {
                return [];
            }
            $grille = self::typeFeuille($m[1]);
            if (!$grille instanceof TypeGrille) {
                return [];
            }
            $termes[] = ['signe' => $signe, 'grille' => $grille, 'cellule' => strtolower($m[2])];
        }

        return $termes;
    }

    /** Grille d'une feuille du classeur (« Récap BTA OTA » → RECAP_BTA_OTA). */
    private static function typeFeuille(string $feuille): ?TypeGrille
    {
        $cleFeuille = str_replace(['é', 'è', 'ê'], 'e', mb_strtolower(trim($feuille)));
        $type = self::FEUILLES[$cleFeuille] ?? self::FEUILLES[mb_strtolower(trim($feuille))] ?? null;
        if ($type instanceof TypeGrille) {
            return $type;
        }
        // Essai sans accents déjà fait ; riposte/solidarité partagent FONDS_COVID
        foreach (self::FEUILLES as $nom => $t) {
            if (str_contains($cleFeuille, explode(' ', $nom)[0])) {
                return $t;
            }
        }

        return null;
    }

    /**
     * @param array<int, string>                    $vals
     * @param array<string, array<string, string>> $auxiliaires
     */
    private function evaluerFormule(string $formule, array $vals, array $auxiliaires): string
    {
        $f = ltrim($formule);
        if (str_starts_with($f, '=')) {
            $f = substr($f, 1);
        }
        $f = str_replace(' ', '', $f);

        // SUM(C6:C10) ou SUM(C36,C39)
        if (preg_match('/^\+?SUM\((.+)\)$/i', $f, $mm) === 1) {
            return $this->evaluerSumArgs($mm[1], $vals, $auxiliaires);
        }

        // Expression +/- termes (feuilles, Cn, constantes)
        $tokens = preg_split('/(?=[+-])/', $f) ?: [];
        $total = '0.00';
        foreach ($tokens as $tok) {
            $tok = trim($tok);
            if ($tok === '' || $tok === '+') {
                continue;
            }
            $signe = '1';
            if (str_starts_with($tok, '+')) {
                $tok = substr($tok, 1);
            } elseif (str_starts_with($tok, '-')) {
                $signe = '-1';
                $tok = substr($tok, 1);
            }
            if ($tok === '') {
                continue;
            }
            if (preg_match('/^SUM\((.+)\)$/i', $tok, $sm) === 1) {
                $v = $this->evaluerSumArgs($sm[1], $vals, $auxiliaires);
            } else {
                $v = $this->evaluerTerme($tok, $vals, $auxiliaires);
            }
            $total = bcadd($total, bcmul($signe, $v, 2), 2);
        }

        return $total;
    }

    /**
     * @param array<int, string>                    $vals
     * @param array<string, array<string, string>> $auxiliaires
     */
    private function evaluerSumArgs(string $args, array $vals, array $auxiliaires): string
    {
        $total = '0.00';
        foreach (explode(',', $args) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^C(\d+):C(\d+)$/i', $part, $r) === 1) {
                $a = (int) $r[1];
                $b = (int) $r[2];
                for ($i = min($a, $b); $i <= max($a, $b); ++$i) {
                    $total = bcadd($total, $vals[$i] ?? '0.00', 2);
                }
                continue;
            }
            $total = bcadd($total, $this->evaluerTerme($part, $vals, $auxiliaires), 2);
        }

        return $total;
    }

    /**
     * @param array<int, string>                    $vals
     * @param array<string, array<string, string>> $auxiliaires
     */
    private function evaluerTerme(string $tok, array $vals, array $auxiliaires): string
    {
        // Constante numérique
        if (is_numeric($tok)) {
            return Montant::normaliser($tok);
        }

        // Réf interne Cn
        if (preg_match('/^C(\d+)$/i', $tok, $m) === 1) {
            return $vals[(int) $m[1]] ?? '0.00';
        }

        // 'Feuille'!Cellule ou Feuille!Cellule
        if (preg_match("/^'?([^'!]+)'?!([A-Za-z]+)(\d+)$/u", $tok, $m) === 1) {
            return $this->valeurAuxiliaire($m[1], $m[2].$m[3], $auxiliaires);
        }

        return '0.00';
    }

    /**
     * @param array<string, array<string, string>> $auxiliaires
     */
    private function valeurAuxiliaire(string $feuille, string $cellule, array $auxiliaires): string
    {
        $cleFeuille = str_replace(['é', 'è', 'ê'], 'e', mb_strtolower(trim($feuille)));
        $type = self::typeFeuille($feuille);
        if (!$type instanceof TypeGrille) {
            return '0.00';
        }

        $code = strtolower($cellule);
        $map = $auxiliaires[$type->value] ?? [];

        // Riposte / Solidarité : préfixe pour désambiguïser sur FONDS_COVID
        if (str_contains($cleFeuille, 'riposte')) {
            return $map['riposte_'.$code] ?? $map[$code] ?? '0.00';
        }
        if (str_contains($cleFeuille, 'solidar')) {
            return $map['solidarite_'.$code] ?? $map[$code] ?? '0.00';
        }

        return $map[$code] ?? '0.00';
    }
}
