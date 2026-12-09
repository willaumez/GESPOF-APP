<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Support;

/**
 * Différences de soldes — SPEC §8.2 INITIALISATION / ECARTS E-07.
 *
 * 1. (TOTAL RECETTES − TOTAL RÈGLEMENTS) − (Équilibre ressources − charges) = 0
 * 2. (TOTAL RECETTES − TOTAL RÈGLEMENTS) − (SROT B − (C+D) + F) = 0
 */
final class ControlesEquilibre
{
    /**
     * @return array{
     *   ok: bool,
     *   diff_rd_equilibre: string,
     *   diff_rd_srot: string,
     *   rd_net: string,
     *   equilibre_net: string,
     *   srot_net: string,
     *   detail: string
     * }
     */
    public static function evaluer(
        string $totalRecettes,
        string $totalReglements,
        string $equilibreRessources,
        string $equilibreCharges,
        string $srotB,
        string $srotC,
        string $srotD,
        string $srotF,
    ): array {
        $rdNet = bcsub($totalRecettes, $totalReglements, 2);
        $eqNet = bcsub($equilibreRessources, $equilibreCharges, 2);
        $srotNet = bcadd(
            bcsub(bcsub($srotB, $srotC, 2), $srotD, 2),
            $srotF,
            2,
        );

        $diff1 = bcsub($rdNet, $eqNet, 2);
        $diff2 = bcsub($rdNet, $srotNet, 2);
        $ok = bccomp($diff1, '0.00', 2) === 0 && bccomp($diff2, '0.00', 2) === 0;

        return [
            'ok' => $ok,
            'diff_rd_equilibre' => $diff1,
            'diff_rd_srot' => $diff2,
            'rd_net' => $rdNet,
            'equilibre_net' => $eqNet,
            'srot_net' => $srotNet,
            'detail' => $ok
                ? 'Différences de soldes = 0 (RD↔Équilibre et RD↔SROT).'
                : sprintf(
                    'Δ RD−Équilibre=%s · Δ RD−SROT=%s (attendu 0).',
                    $diff1,
                    $diff2,
                ),
        ];
    }

    /**
     * Identité J = G − H + I (= 0) — informative, jamais un gate de validation (§8.2).
     */
    public static function identiteJ(string $g, string $h, string $i): bool
    {
        $j = bcadd(bcsub($g, $h, 2), $i, 2);

        return bccomp($j, '0.00', 2) === 0;
    }

    /**
     * Identité E = A + B − C − D.
     */
    public static function identiteE(string $a, string $b, string $c, string $d, string $e): bool
    {
        $calcule = bcsub(bcsub(bcadd($a, $b, 2), $c, 2), $d, 2);

        return bccomp($calcule, $e, 2) === 0;
    }
}
