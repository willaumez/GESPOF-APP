<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

/**
 * Normalisation des en-têtes Excel (§2) : majuscules, sans accent, espaces et ° → _.
 */
final class EnteteNormaliseur
{
    public static function normaliser(string $libelle): string
    {
        $s = mb_strtoupper(trim($libelle), 'UTF-8');
        $s = str_replace(['°', 'º'], '_', $s);
        $s = self::retirerAccents($s);
        $s = preg_replace('/[^A-Z0-9]+/', '_', $s) ?? $s;
        $s = preg_replace('/_+/', '_', $s) ?? $s;

        return trim($s, '_');
    }

    private static function retirerAccents(string $s): string
    {
        return strtr($s, [
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'Æ' => 'AE',
            'Ç' => 'C',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ñ' => 'N',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ý' => 'Y',
            'Œ' => 'OE',
            'à' => 'A', 'á' => 'A', 'â' => 'A', 'ã' => 'A', 'ä' => 'A', 'å' => 'A',
            'ç' => 'C',
            'è' => 'E', 'é' => 'E', 'ê' => 'E', 'ë' => 'E',
            'ì' => 'I', 'í' => 'I', 'î' => 'I', 'ï' => 'I',
            'ñ' => 'N',
            'ò' => 'O', 'ó' => 'O', 'ô' => 'O', 'õ' => 'O', 'ö' => 'O', 'ø' => 'O',
            'ù' => 'U', 'ú' => 'U', 'û' => 'U', 'ü' => 'U',
            'ý' => 'Y', 'ÿ' => 'Y',
        ]);
    }
}