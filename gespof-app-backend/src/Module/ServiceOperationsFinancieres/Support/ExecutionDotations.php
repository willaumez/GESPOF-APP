<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LoiFinances;
use App\Module\ServiceOperationsFinancieres\Enum\TypeLoiFinances;

/**
 * Dotations LF pour l'exécution des dépenses — SPEC §10.2 / E-10.
 * Une seule loi en vigueur (LFR si présente, sinon LFI) ; pas de double comptage.
 */
final class ExecutionDotations
{
    /**
     * @param list<LoiFinances> $lois
     */
    public static function loiEnVigueur(array $lois): ?LoiFinances
    {
        $lfi = null;
        foreach ($lois as $loi) {
            if ($loi->getType() === TypeLoiFinances::LFR) {
                return $loi;
            }
            if ($loi->getType() === TypeLoiFinances::LFI) {
                $lfi = $loi;
            }
        }

        return $lfi;
    }

    /**
     * @param list<LoiFinances> $lois
     *
     * @return array{
     *   par_titre_nature: array<string, string>,
     *   par_titre: array<string, string>,
     *   par_mission_prog: array<string, string>,
     *   loi_type: ?string
     * }
     */
    public static function indexer(array $lois): array
    {
        $loi = self::loiEnVigueur($lois);
        $parTitreNature = [];
        $parTitre = [];
        $parMissionProg = [];
        if ($loi === null) {
            return [
                'par_titre_nature' => $parTitreNature,
                'par_titre' => $parTitre,
                'par_mission_prog' => $parMissionProg,
                'loi_type' => null,
            ];
        }

        foreach ($loi->getDepenses() as $d) {
            $titre = self::normaliserTitre($d->getTitre());
            $gNat = ExecutionRapCalcul::grandeNature($d->getNat());
            $mt = $d->getMontant();
            $cleNat = $titre.'|'.($gNat ?? '0');
            $parTitreNature[$cleNat] = bcadd($parTitreNature[$cleNat] ?? '0.00', $mt, 2);
            $parTitre[$titre] = bcadd($parTitre[$titre] ?? '0.00', $mt, 2);

            $mission = trim((string) $d->getMission());
            $prog = trim((string) $d->getProg());
            if ($mission !== '' || $prog !== '') {
                $cleMp = ($mission !== '' ? $mission : '?').'|'.($prog !== '' ? $prog : '?');
                $parMissionProg[$cleMp] = bcadd($parMissionProg[$cleMp] ?? '0.00', $mt, 2);
            }
        }

        return [
            'par_titre_nature' => $parTitreNature,
            'par_titre' => $parTitre,
            'par_mission_prog' => $parMissionProg,
            'loi_type' => $loi->getType()->value,
        ];
    }

    public static function normaliserTitre(?string $titre): string
    {
        $t = trim((string) $titre);
        $t = ltrim($t, '0');

        return $t !== '' ? $t : '?';
    }
}
