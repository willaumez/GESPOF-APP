<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

/**
 * Contrôle des en-têtes Excel par rapport à un format.
 */
final class ControleEnTetesImport
{
    /**
     * @param list<string> $cellulesBrutes
     *
     * @return array{
     *   valide: bool,
     *   manquantes: list<string>,
     *   inconnues: list<string>,
     *   colonnes: list<array{attendu: string, trouve: string|null, statut: string}>,
     *   map: array<string, int>
     * }
     */
    public function controler(FormatImportDefinition $format, array $cellulesBrutes): array
    {
        $map = $this->mapperColonnes($format, $cellulesBrutes);
        $manquantes = [];
        $colonnesStatut = [];
        $groupesOptionnels = [];

        foreach ($format->colonnes() as $col) {
            $trouve = $this->trouveAlias($col, $map);
            if ($trouve === null) {
                if ($col->groupeOptionnel) {
                    $groupesOptionnels[$col->nomCanonique] = $col;
                } elseif ($col->obligatoire) {
                    $manquantes[] = $col->nomCanonique;
                }
                $colonnesStatut[] = [
                    'attendu' => $col->nomCanonique,
                    'trouve' => null,
                    'statut' => $col->obligatoire ? 'ko' : 'neu',
                ];
            } else {
                $colonnesStatut[] = [
                    'attendu' => $col->nomCanonique,
                    'trouve' => $trouve,
                    'statut' => 'ok',
                ];
            }
        }

        if ($groupesOptionnels !== []) {
            $groupes = [];
            foreach ($format->colonnes() as $col) {
                if (!$col->groupeOptionnel) {
                    continue;
                }
                $cle = implode('|', $col->tousLesNoms());
                $groupes[$cle][] = $col->nomCanonique;
            }
            foreach ($groupes as $noms) {
                $auMoinsUn = false;
                foreach ($noms as $nom) {
                    if (isset($map[$nom])) {
                        $auMoinsUn = true;
                        break;
                    }
                }
                if (!$auMoinsUn) {
                    $manquantes[] = implode(' ou ', $noms);
                }
            }
        }

        $connus = [];
        foreach ($format->colonnes() as $col) {
            foreach ($col->tousLesNoms() as $n) {
                $connus[EnteteNormaliseur::normaliser($n)] = $col->nomCanonique;
            }
        }

        $inconnues = [];
        foreach ($cellulesBrutes as $i => $raw) {
            $norm = EnteteNormaliseur::normaliser((string) $raw);
            if ($norm === '') {
                continue;
            }
            if (!isset($connus[$norm]) && !isset($map[$norm])) {
                $inconnues[] = trim((string) $raw);
            }
        }
        $inconnues = array_values(array_unique($inconnues));

        if ($format->code() === 'FICHE-COMPTE' && !isset($map['DEBIT']) && !isset($map['CREDIT'])) {
            $manquantes[] = 'DEBIT ou CREDIT';
        }

        $manquantes = array_values(array_unique($manquantes));

        return [
            'valide' => $manquantes === [],
            'manquantes' => $manquantes,
            'inconnues' => $inconnues,
            'colonnes' => $colonnesStatut,
            'map' => $map,
        ];
    }

    /**
     * @param list<string> $cellulesBrutes
     *
     * @return array<string, int>
     */
    public function mapperColonnes(FormatImportDefinition $format, array $cellulesBrutes): array
    {
        $map = [];
        foreach ($cellulesBrutes as $idx => $raw) {
            $norm = EnteteNormaliseur::normaliser((string) $raw);
            if ($norm === '') {
                continue;
            }
            foreach ($format->colonnes() as $col) {
                foreach ($col->tousLesNoms() as $candidat) {
                    if (EnteteNormaliseur::normaliser($candidat) === $norm) {
                        $map[$col->nomCanonique] = (int) $idx;
                        break 2;
                    }
                }
            }
        }

        return $map;
    }

  /**
     * @param array<string, int> $map
     */
    private function trouveAlias(ColonneDefinition $col, array $map): ?string
    {
        return isset($map[$col->nomCanonique]) ? $col->nomCanonique : null;
    }
}