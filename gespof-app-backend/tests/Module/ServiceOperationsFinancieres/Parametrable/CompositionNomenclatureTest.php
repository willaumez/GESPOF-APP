<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use PHPUnit\Framework\TestCase;

/**
 * 16 totaux recettes + 13 totaux dépenses × 12 mois = 348 contrôles (RD Model 2025).
 */
final class CompositionNomenclatureTest extends TestCase
{
    private const LISTES = __DIR__.'/../../../../resources/sof/parametrable/listes';

    /** Un total placé au-dessus de ses composants (ligne 13 = 15 + 52 + 79) les attend. */
    public function testTotaliserCalculeUnAgregatApresSesComposants(): void
    {
        $montants = CompositionNomenclature::totaliser(
            [3 => '+103(L4)', 13 => '+L15 +200(L79)', 15 => '+300(L17) -400(L23)', 80 => '+L3 +L13', 90 => '+L91', 91 => '+L90'],
            [4 => '10', 17 => '30', 23 => '5', 79 => '2'],
        );

        self::assertSame('25.00', $montants[15]);
        self::assertSame('27.00', $montants[13]);
        self::assertSame('37.00', $montants[80]);
        self::assertSame('0.00', $montants[90], 'Référence circulaire : pas de boucle.');
    }

    public function testCompositionRecettesEtDepensesSur12Mois(): void
    {
        $recettes = $this->chargerNomenclature(self::LISTES.'/10-nomenclature-srot-recettes.csv');
        $depenses = $this->chargerNomenclature(self::LISTES.'/11-nomenclature-srot-depenses.csv');
        $valeurs = $this->chargerValeurs(self::LISTES.'/50-valeurs-rd-model-2025.csv');

        $totauxRecettes = array_filter(
            $recettes,
            static fn (array $r): bool => \in_array($r['type'], ['AGREGAT', 'TOTAL'], true) && $r['composition'] !== '',
        );
        $totauxDepenses = array_filter(
            $depenses,
            static fn (array $r): bool => \in_array($r['type'], ['AGREGAT', 'TOTAL'], true) && $r['composition'] !== '',
        );

        self::assertGreaterThanOrEqual(16, \count($totauxRecettes), 'au moins 16 totaux recettes');
        self::assertGreaterThanOrEqual(13, \count($totauxDepenses), 'au moins 13 totaux dépenses');

        $controles = 0;
        $ecarts = [];

        foreach (['RECETTE' => $totauxRecettes, 'DEPENSE' => $totauxDepenses] as $sens => $totaux) {
            foreach ($totaux as $ligneRd => $meta) {
                for ($m = 1; $m <= 12; ++$m) {
                    $attendu = $valeurs[$sens][$ligneRd][$m] ?? null;
                    if ($attendu === null) {
                        continue;
                    }
                    $calcule = CompositionNomenclature::evaluer(
                        $meta['composition'],
                        $this->montantsMois($valeurs[$sens], $m),
                        6,
                    );
                    ++$controles;
                    if (!CompositionNomenclature::egauxATolerance($calcule, $attendu, 6)) {
                        $ecarts[] = sprintf(
                            '%s L%d M%d : calcule=%s attendu=%s',
                            $sens,
                            $ligneRd,
                            $m,
                            $calcule,
                            $attendu,
                        );
                    }
                }
            }
        }

        self::assertSame([], $ecarts, implode("\n", array_slice($ecarts, 0, 20)));
        self::assertSame(348, $controles, '348 contrôles attendus (29 totaux × 12 mois)');
    }

    public function testParserCompositionSignee(): void
    {
        $terms = CompositionNomenclature::parser('+103(L4) +211(L5) -400(L23) +L15');
        self::assertSame([
            ['signe' => 1, 'ligne' => 4],
            ['signe' => 1, 'ligne' => 5],
            ['signe' => -1, 'ligne' => 23],
            ['signe' => 1, 'ligne' => 15],
        ], $terms);
    }

    /**
     * @return array<int, array{type: string, composition: string}>
     */
    private function chargerNomenclature(string $chemin): array
    {
        $out = [];
        foreach ($this->lireCsv($chemin) as $row) {
            $ligneRd = (int) ($row['ligne_rd'] ?? 0);
            $type = mb_strtoupper(trim((string) ($row['type'] ?? '')));
            if ($ligneRd < 1 || $type === 'NOTE') {
                continue;
            }
            $out[$ligneRd] = [
                'type' => $type,
                'composition' => trim((string) ($row['composition'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @return array{RECETTE: array<int, array<int, string>>, DEPENSE: array<int, array<int, string>>}
     */
    private function chargerValeurs(string $chemin): array
    {
        $out = ['RECETTE' => [], 'DEPENSE' => []];
        foreach ($this->lireCsv($chemin) as $row) {
            $sens = mb_strtoupper(trim((string) ($row['sens'] ?? '')));
            $ligneRd = (int) ($row['ligne_rd'] ?? 0);
            if (!isset($out[$sens]) || $ligneRd < 1) {
                continue;
            }
            for ($m = 1; $m <= 12; ++$m) {
                $cle = 'm'.$m;
                $out[$sens][$ligneRd][$m] = CompositionNomenclature::normaliserMontant($row[$cle] ?? '0', 6);
            }
        }

        return $out;
    }

    /**
     * @param array<int, array<int, string>> $parLigne
     *
     * @return array<int, string>
     */
    private function montantsMois(array $parLigne, int $mois): array
    {
        $out = [];
        foreach ($parLigne as $ligneRd => $moisVals) {
            $out[$ligneRd] = $moisVals[$mois] ?? '0.00';
        }

        return $out;
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function lireCsv(string $chemin): array
    {
        self::assertFileExists($chemin);
        $fh = fopen($chemin, 'rb');
        self::assertNotFalse($fh);
        $entetes = fgetcsv($fh, 0, ';', '"', '\\');
        self::assertIsArray($entetes);
        $entetes = array_map(static fn ($h) => mb_strtolower(trim((string) $h)), $entetes);
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $assoc = [];
            foreach ($entetes as $i => $h) {
                $assoc[$h] = isset($row[$i]) ? (string) $row[$i] : null;
            }
            $out[] = $assoc;
        }
        fclose($fh);

        return $out;
    }
}
