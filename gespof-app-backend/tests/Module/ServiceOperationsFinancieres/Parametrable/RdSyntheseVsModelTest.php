<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CompositionNomenclature;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\NomenclatureSrotLoader;
use PHPUnit\Framework\TestCase;

/**
 * Lot 8 — RD Synthèse ≈ RD Model + Reporting (offset recettes +1 / dépenses 0).
 *
 * Contrôle sur les totaux AGREGAT/TOTAL de la composition vs CSV 51.
 * Les montants de référence 51 sont en millions (comme 50).
 */
final class RdSyntheseVsModelTest extends TestCase
{
    private const LISTES = __DIR__.'/../../../../resources/sof/parametrable/listes';

    public function testNomenclatureSrotLoaderChargeFeuillesEtAgregats(): void
    {
        $recettes = NomenclatureSrotLoader::charger('RECETTE');
        $depenses = NomenclatureSrotLoader::charger('DEPENSE');
        self::assertNotEmpty($recettes);
        self::assertNotEmpty($depenses);

        $agregatsR = array_filter(
            $recettes,
            static fn (array $l): bool => \in_array($l['type'], ['AGREGAT', 'TOTAL'], true) && $l['composition'] !== '',
        );
        self::assertGreaterThanOrEqual(16, \count($agregatsR));
    }

    public function testTotauxSyntheseViaCompositionSurCsv51(): void
    {
        $valeurs = $this->chargerValeurs(self::LISTES.'/51-valeurs-rd-synthese-2025.csv');
        $ecarts = [];
        $controles = 0;

        foreach (['RECETTE', 'DEPENSE'] as $sens) {
            $nomen = NomenclatureSrotLoader::charger($sens);
            $totaux = array_filter(
                $nomen,
                static fn (array $l): bool => \in_array($l['type'], ['AGREGAT', 'TOTAL'], true) && $l['composition'] !== '',
            );
            foreach ($totaux as $meta) {
                $ligneRd = $meta['ligne_rd'];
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

        self::assertSame([], $ecarts, implode("\n", \array_slice($ecarts, 0, 20)));
        self::assertGreaterThanOrEqual(300, $controles);
    }

    /**
     * @return array<string, array<int, array<int, string>>>
     */
    private function chargerValeurs(string $chemin): array
    {
        $out = [];
        $fh = fopen($chemin, 'rb');
        self::assertNotFalse($fh);
        $header = fgetcsv($fh, 0, ';', '"', '\\');
        self::assertNotFalse($header);
        $map = [];
        foreach ($header as $i => $col) {
            $map[strtolower(trim((string) $col))] = $i;
        }
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $sens = strtoupper(trim((string) ($row[$map['sens'] ?? 0] ?? '')));
            $ligneRd = (int) ($row[$map['ligne_rd'] ?? 1] ?? 0);
            if ($ligneRd < 1 || ($sens !== 'RECETTE' && $sens !== 'DEPENSE')) {
                continue;
            }
            for ($m = 1; $m <= 12; ++$m) {
                $cle = 'm'.$m;
                $idx = $map[$cle] ?? null;
                if ($idx === null) {
                    continue;
                }
                $out[$sens][$ligneRd][$m] = CompositionNomenclature::normaliserMontant($row[$idx] ?? '0', 6);
            }
        }
        fclose($fh);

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
        foreach ($parLigne as $ligneRd => $parMois) {
            $out[$ligneRd] = $parMois[$mois] ?? '0';
        }

        return $out;
    }
}
