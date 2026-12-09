<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage;

/**
 * Lignes SROT sans code définitif : elles s'affichent « — » et ne peuvent pas recevoir une
 * règle de fléchage. Pur.
 *
 * - Codes synthétiques (DEP-G…, REC-G…, D0xx, R0xx) d'une feuille : la ligne n'a pas de code
 *   dans le classeur.
 * - Codes proposés pour les lignes de dépenses sans code (SPEC §4.3), à valider par le SOF :
 *   à retirer de CODES_DEPENSE_PROPOSES quand le SOF les valide.
 */
final class CodesSrotProvisoires
{
    /**
     * Ligne RD Model (dépenses) → code proposé.
     *
     * @var array<int, string>
     */
    public const CODES_DEPENSE_PROPOSES = [
        21 => 'G1',
        30 => 'L1',
        48 => 'U1',
        63 => 'AE1',
        64 => 'AE2',
        65 => 'AE3',
        67 => 'AF1',
        72 => 'AH1',
        97 => 'AR1',
    ];

    public static function estProvisoire(string $code, bool $codeSynthetique): bool
    {
        return $codeSynthetique || \in_array($code, self::CODES_DEPENSE_PROPOSES, true);
    }
}
