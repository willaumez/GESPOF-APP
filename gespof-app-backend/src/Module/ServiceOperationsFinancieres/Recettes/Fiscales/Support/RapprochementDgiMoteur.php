<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

/**
 * Règles de rapprochement DGI par nature (lot 14 B) — pure, sans versement SROT.
 *
 * @phpstan-type Operation array{
 *   n_regl?: string,
 *   c_it?: string,
 *   c_nat?: string,
 *   c_mdr?: string,
 *   c_pca?: string,
 *   montant?: string
 * }
 * @phpstan-type Correspondance array{
 *   table: string,
 *   nature: string,
 *   code_srot: string,
 *   active: bool
 * }
 */
final class RapprochementDgiMoteur
{
    public const CODE_A_REPARTIR = '200';
    public const CODE_PRECOMPTE_TVA = '185';

    /** Comptes contrôle / contentieux (exclus si option active). */
    public const COMPTES_EXCLUS_OPTION = [
        '4783-2', '4783-4', '4781-12', '4781-13', '4781-42',
    ];

    /**
     * @param list<Operation>      $operations
     * @param array<string, true>  $nReglPetrole
     * @param list<Correspondance> $correspondances
     *
     * @return list<array{code_srot: string, montant: string, motif: string}>
     */
    public static function classer(
        array $operations,
        array $nReglPetrole,
        array $correspondances,
        bool $exclureControleContentieux = true,
    ): array {
        $indexCorr = [];
        foreach ($correspondances as $c) {
            if (!$c['active']) {
                continue;
            }
            $cle = strtoupper($c['table']).'|'.strtoupper(trim($c['nature']));
            $indexCorr[$cle] = $c['code_srot'];
        }

        $out = [];
        foreach ($operations as $op) {
            $nRegl = trim((string) ($op['n_regl'] ?? ''));
            if ($nRegl !== '' && isset($nReglPetrole[$nRegl])) {
                continue; // règle 1
            }

            $compte = strtoupper(trim((string) ($op['c_it'] ?? '')));
            $compteNorm = self::normaliserCompte($compte);
            if ($exclureControleContentieux && in_array($compteNorm, self::COMPTES_EXCLUS_OPTION, true)) {
                continue; // règle 2
            }

            $mdr = trim((string) ($op['c_mdr'] ?? ''));
            $pca = trim((string) ($op['c_pca'] ?? ''));
            if (self::estPriseEnChargeTransfert($compteNorm, $mdr, $pca)) {
                continue; // règle 3
            }

            $montant = bcadd((string) ($op['montant'] ?? '0'), '0', 2);
            $nature = strtoupper(trim((string) ($op['c_nat'] ?? '')));

            // règle 5 : 1812-211 → précompte TVA Trésor
            if (str_starts_with($compteNorm, '1812-211') || $compteNorm === '1812-211') {
                $out[] = ['code_srot' => self::CODE_PRECOMPTE_TVA, 'montant' => $montant, 'motif' => '1812-211_precompte_tva'];
                continue;
            }

            // 1812-2* non pris en charge → 200
            if (preg_match('/^1812-2/', $compteNorm) === 1) {
                $out[] = ['code_srot' => self::CODE_A_REPARTIR, 'montant' => $montant, 'motif' => '1812-2_a_repartir'];
                continue;
            }

            $code = null;
            foreach (['52', '53', self::tablePourCompte($compteNorm)] as $table) {
                $cle = $table.'|'.$nature;
                if (isset($indexCorr[$cle]) && $indexCorr[$cle] !== '') {
                    $code = $indexCorr[$cle];
                    break;
                }
            }
            if ($code === null || $code === '') {
                $out[] = ['code_srot' => self::CODE_A_REPARTIR, 'montant' => $montant, 'motif' => 'nature_inconnue'];
                continue;
            }
            $out[] = ['code_srot' => $code, 'montant' => $montant, 'motif' => 'correspondance'];
        }

        return $out;
    }

    public static function estPriseEnChargeTransfert(string $compteNorm, string $mdr, string $pca): bool
    {
        if (!in_array($mdr, ['299', '399'], true)) {
            return false;
        }
        if ($pca === '' || !str_starts_with($pca, '6')) {
            return false;
        }

        return (bool) preg_match('/^(4781-1|4781-4|4783-)/', $compteNorm);
    }

    public static function normaliserCompte(string $compte): string
    {
        $c = strtoupper(str_replace(' ', '', $compte));

        return $c;
    }

    public static function tablePourCompte(string $compteNorm): string
    {
        // Heuristique tables 52 / 53 — détail dans référentiel comptes DGI.
        if (str_starts_with($compteNorm, '4781') || str_starts_with($compteNorm, '4783')) {
            return '53';
        }

        return '52';
    }

    /**
     * @return list<Correspondance>
     */
    public static function chargerCorrespondancesCsv(string $chemin): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        $actives = 0;
        $inactives = 0;
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $table = trim((string) ($row[0] ?? ''));
            $nature = trim((string) ($row[1] ?? ''));
            $code = trim((string) ($row[5] ?? ''));
            $aConfirmer = strtolower(trim((string) ($row[7] ?? 'oui')));
            $active = $aConfirmer === 'non' && $code !== '';
            if ($active) {
                ++$actives;
            } else {
                ++$inactives;
            }
            // Correction métier lot 14 : I.S SOCIETES MINIERES → 104 (pas 270)
            if (str_contains(strtoupper($nature), 'SOCIETES MINIERES') || str_contains(strtoupper($nature), 'I.S SOCIETES MINIERES')) {
                $code = '104';
            }
            $out[] = [
                'table' => $table,
                'nature' => $nature,
                'code_srot' => $code,
                'active' => $active,
                'a_confirmer' => $aConfirmer !== 'non',
            ];
        }
        fclose($fh);
        unset($actives, $inactives);

        return $out;
    }
}
