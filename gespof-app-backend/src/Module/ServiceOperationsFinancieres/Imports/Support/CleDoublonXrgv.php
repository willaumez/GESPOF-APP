<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Support;

/**
 * Clé de doublon XRGV sur 20 colonnes (SPEC §4 / ECARTS E-20 / lot 5).
 */
final class CleDoublonXrgv
{
    /** @var list<string> */
    public const COLONNES = [
        'type', 'type_1', 'categ', 'ex', 'dat_regl', 'ordonnance', 'n_regl',
        'd_emis', 'min', 'mission', 'prog', 'action', 'titre', 'bop', 'uo',
        'nat', 'matric', 'nom', 'm_regl', 'd_eche',
    ];

    /**
     * @param array<string, mixed> $ligne
     */
    public static function calculer(array $ligne): ?string
    {
        $parts = [];
        $vide = true;
        foreach (self::COLONNES as $col) {
            $valeur = $ligne[$col] ?? null;
            if ($valeur instanceof \DateTimeInterface) {
                $valeur = $valeur->format('Y-m-d');
            } elseif ($col === 'dat_regl' && isset($ligne['dat_regl_obj']) && $ligne['dat_regl_obj'] instanceof \DateTimeInterface) {
                $valeur = $ligne['dat_regl_obj']->format('Y-m-d');
            } elseif ($col === 'd_emis' && isset($ligne['d_emis_obj']) && $ligne['d_emis_obj'] instanceof \DateTimeInterface) {
                $valeur = $ligne['d_emis_obj']->format('Y-m-d');
            } elseif ($col === 'd_eche' && isset($ligne['d_eche_obj']) && $ligne['d_eche_obj'] instanceof \DateTimeInterface) {
                $valeur = $ligne['d_eche_obj']->format('Y-m-d');
            }
            $texte = mb_strtoupper(trim((string) ($valeur ?? '')));
            if ($texte !== '') {
                $vide = false;
            }
            $parts[] = $texte;
        }

        return $vide ? null : implode('|', $parts);
    }
}
