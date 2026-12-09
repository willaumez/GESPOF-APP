<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Imports\Support\CleDoublonXrgv;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Mappe les lignes Oracle XRGV / XLOP (clés majuscules) vers le format canonique
 * du calcul d'exécution — SPEC-EXECUTION-DEPENSES §2.2.
 */
final class ExecutionDepensesOracleMapper
{
    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    public static function normaliserXrgv(array $ligne): array
    {
        self::exigerColonnes($ligne, 'XRGV', ['ORDONNANCE', 'M_REGL', 'TITRE']);

        $datRegl = LigneImportUtilitaire::parserDate(
            LigneImportUtilitaire::cellule($ligne, 'DAT_REGL'),
        );
        $dEmis = LigneImportUtilitaire::parserDate(
            LigneImportUtilitaire::cellule($ligne, 'D_EMIS'),
        );
        $dEche = LigneImportUtilitaire::parserDate(
            LigneImportUtilitaire::cellule($ligne, 'D_ECHE'),
        );

        $out = [
            'type' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TYPE')) ?? '',
            'type_1' => LigneImportUtilitaire::texte(
                LigneImportUtilitaire::cellule($ligne, 'TYPE_1')
                    ?? LigneImportUtilitaire::cellule($ligne, 'TYPE1'),
            ) ?? '',
            'categ' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'CATEG')) ?? '',
            'ex' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'EX')) ?? '',
            'dat_regl' => $datRegl?->format('Y-m-d'),
            'dat_regl_obj' => $datRegl,
            'ordonnance' => trim((string) LigneImportUtilitaire::texte(
                LigneImportUtilitaire::cellule($ligne, 'ORDONNANCE'),
                64,
            )),
            'n_regl' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'N_REGL')) ?? '',
            'd_emis' => $dEmis?->format('Y-m-d'),
            'd_emis_obj' => $dEmis,
            'min' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MIN')) ?? '',
            'mission' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MISSION')) ?? '',
            'l_mis' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'L_MIS')) ?? '',
            'prog' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'PROG')) ?? '',
            'l_prog' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'L_PROG')) ?? '',
            'action' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'ACTION')) ?? '',
            'titre' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TITRE')) ?? '',
            'bop' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'BOP')) ?? '',
            'uo' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'UO')) ?? '',
            'nat' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NAT')) ?? '',
            'nature' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NATURE')) ?? '',
            'matric' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MATRIC')) ?? '',
            'nom' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NOM')) ?? '',
            'm_regl' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_REGL')),
            'd_eche' => $dEche?->format('Y-m-d'),
            'd_eche_obj' => $dEche,
        ];
        $out['cle_doublon'] = CleDoublonXrgv::calculer($out);

        return $out;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    public static function normaliserXlop(array $ligne): array
    {
        self::exigerColonnes($ligne, 'XLOP', ['ORDONNANCE', 'M_BRUT', 'TIT', 'EX']);

        $echeance = LigneImportUtilitaire::parserDate(
            LigneImportUtilitaire::cellule($ligne, 'ECHEANCE')
                ?? LigneImportUtilitaire::cellule($ligne, 'D_ECHE'),
        );
        $dEmis = LigneImportUtilitaire::parserDate(
            LigneImportUtilitaire::cellule($ligne, 'D_EMIS'),
        );

        // SPEC §2.2 : TIT = code titre ; TITRE = libellé. MISSION/PROGRAMME = libellés XLOP.
        return [
            'ordonnance' => trim((string) LigneImportUtilitaire::texte(
                LigneImportUtilitaire::cellule($ligne, 'ORDONNANCE')
                    ?? LigneImportUtilitaire::cellule($ligne, 'N_ORDO'),
                64,
            )),
            'ex' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'EX')) ?? '',
            'n_lig' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'N_LIG')) ?? '',
            'd_emis' => $dEmis?->format('Y-m-d'),
            'echeance' => $echeance?->format('Y-m-d'),
            'type' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TYPE')) ?? '',
            'mis' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MIS')) ?? '',
            'prog' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'PROG')) ?? '',
            'mission' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MISSION')) ?? '',
            'programme' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'PROGRAMME')) ?? '',
            'tit' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TIT')) ?? '',
            'titre' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TIT')) ?? '',
            'nat' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NAT')) ?? '',
            'm_brut' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_BRUT')),
            'm_net' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_NET')),
            'm_regl' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_REGL')),
            'm_rap' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_RAP')),
            'nom' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NOM')) ?? '',
            'orig' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'ORIG')) ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     * @param list<string>         $obligatoires
     */
    private static function exigerColonnes(array $ligne, string $source, array $obligatoires): void
    {
        $absentes = [];
        foreach ($obligatoires as $col) {
            $trouve = false;
            $u = strtoupper($col);
            foreach ($ligne as $k => $_) {
                if (strtoupper((string) $k) === $u) {
                    $trouve = true;
                    break;
                }
            }
            // XLOP : ORDONNANCE ou N_ORDO
            if (!$trouve && $col === 'ORDONNANCE') {
                foreach ($ligne as $k => $_) {
                    if (strtoupper((string) $k) === 'N_ORDO') {
                        $trouve = true;
                        break;
                    }
                }
            }
            if (!$trouve) {
                $absentes[] = $col;
            }
        }
        if ($absentes !== []) {
            throw new DonneesInvalidesException(sprintf(
                'Extraction %s : colonne(s) obligatoire(s) absente(s) : %s. Vérifier le mapping Oracle (§2.2).',
                $source,
                implode(', ', $absentes),
            ));
        }
    }
}
