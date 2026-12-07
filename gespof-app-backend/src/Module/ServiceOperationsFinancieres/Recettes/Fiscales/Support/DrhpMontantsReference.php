<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

/**
 * Montants DRHP 2025 (millions FCFA) — lot 14 / CSV 51 code 200.
 * Versés en FCFA dans montant_mensuel (× 1e6).
 */
final class DrhpMontantsReference
{
    public const CODE_SROT = '200';

    /** Millions FCFA par mois 1..11 (décembre 0). */
    public const MILLIONS_2025 = [
        1 => '112577.270714',
        2 => '105034.435706',
        3 => '55318.903038',
        4 => '117565.494438',
        5 => '88076.949565',
        6 => '60176.143666',
        7 => '64575.958378',
        8 => '57596.938169',
        9 => '60953.466856',
        10 => '49393.290121',
        11 => '118952.612717',
        12 => '0',
    ];

    public const CUMUL_NOV_M = '890221.463368';

    public static function fcfa(int $mois, int $exercice = 2025): string
    {
        if ($exercice !== 2025 || $mois < 1 || $mois > 12) {
            return '0.00';
        }
        $m = self::MILLIONS_2025[$mois] ?? '0';

        return bcmul($m, '1000000', 2);
    }

    /**
     * @return array<int, string> mois → FCFA
     */
    public static function serieFcfa(int $exercice = 2025): array
    {
        $out = [];
        for ($m = 1; $m <= 12; ++$m) {
            $out[$m] = self::fcfa($m, $exercice);
        }

        return $out;
    }
}
