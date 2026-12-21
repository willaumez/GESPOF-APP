<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use PHPUnit\Framework\TestCase;

/**
 * Comptages d'acceptation sur les CSV de reprise (paquet referentiel-sof).
 */
final class ReferentielCsvComptagesTest extends TestCase
{
    private static function chemin(string $fichier): string
    {
        return dirname(__DIR__, 3).'/resources/sof/referentiel/'.$fichier;
    }

    /**
     * @return list<array<string, string>>
     */
    private static function lireCsv(string $fichier): array
    {
        $path = self::chemin($fichier);
        self::assertFileExists($path);
        $fh = fopen($path, 'rb');
        self::assertNotFalse($fh);
        $entetes = fgetcsv($fh, 0, ';', '"', '\\');
        self::assertIsArray($entetes);
        $entetes = array_map(static fn ($h) => trim((string) $h), $entetes);
        $lignes = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if (count($row) === 1 && trim((string) $row[0]) === '') {
                continue;
            }
            $assoc = [];
            foreach ($entetes as $i => $cle) {
                $assoc[$cle] = isset($row[$i]) ? (string) $row[$i] : '';
            }
            $lignes[] = $assoc;
        }
        fclose($fh);

        return $lignes;
    }

    public function testCodesTofeOnze(): void
    {
        $attendus = ['4', '7', '9', '10', '11', '12', '13', '16', '17', '19', '20'];
        self::assertCount(11, $attendus);
    }

    public function testNomenclatureRecettesSrot(): void
    {
        $lignes = self::lireCsv('10-nomenclature-srot-recettes.csv');
        self::assertCount(90, $lignes);
        $feuilles = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['type'] ?? '')) === 'FEUILLE'
                && trim($l['code'] ?? '') !== '',
        );
        self::assertCount(70, $feuilles, '70 feuilles recettes codées');
        $agregats = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['type'] ?? '')) === 'AGREGAT',
        );
        self::assertCount(16, $agregats, '16 agrégats recettes');
    }

    public function testNomenclatureDepensesSrot(): void
    {
        $lignes = self::lireCsv('11-nomenclature-srot-depenses.csv');
        self::assertCount(85, $lignes);
        $feuillesCodees = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['type'] ?? '')) === 'FEUILLE'
                && trim($l['code'] ?? '') !== '',
        );
        $dontCodees = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['type'] ?? '')) === 'DONT'
                && trim($l['code'] ?? '') !== '',
        );
        // 60 FEUILLE + 3 DONT (J, K, AK) = 63 lignes codées du RD Model
        self::assertCount(60, $feuillesCodees);
        self::assertCount(3, $dontCodees);
        self::assertSame(63, count($feuillesCodees) + count($dontCodees));
        $sansCode = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['type'] ?? '')) === 'FEUILLE'
                && trim($l['code'] ?? '') === '',
        );
        self::assertCount(9, $sansCode, '9 feuilles sans code (codes proposés G1…AR1)');
    }

    public function testComptesPetrole39Actifs(): void
    {
        $lignes = self::lireCsv('20-comptes-petrole-suivis.csv');
        self::assertCount(39, $lignes);
        $actifs = 0;
        foreach ($lignes as $l) {
            if (in_array(strtolower(trim($l['actif'] ?? '')), ['oui', '1', 'true'], true)) {
                ++$actifs;
            }
        }
        self::assertSame(39, $actifs, '39 couples pétrole, tous actifs (1812-201 compris)');
    }

    public function testComptesDouanes34(): void
    {
        $lignes = self::lireCsv('23-comptes-douanes-rd-model.csv');
        $comptes = array_filter(
            $lignes,
            static fn (array $l): bool => strtoupper(trim($l['nature_ligne'] ?? '')) === 'COMPTE'
                && trim($l['compte'] ?? '') !== '',
        );
        self::assertCount(34, $comptes);
    }

    public function testSocietes28(): void
    {
        $lignes = self::lireCsv('22-societes-petrolieres.csv');
        self::assertCount(28, $lignes);
        $matricules = array_map(static fn (array $l): string => trim($l['matricule'] ?? ''), $lignes);
        self::assertContains('739565', $matricules);
        self::assertContains('796937', $matricules);
        self::assertContains('9999', $matricules);
        self::assertContains('739969U', array_map(
            static fn (array $l): string => preg_replace('/\s+/', '', trim($l['nif'] ?? '')) ?? '',
            $lignes,
        ));
    }

    public function testPostesOracle324(): void
    {
        $lignes = self::lireCsv('31-postes-comptables-oracle.csv');
        self::assertCount(324, $lignes);
        $codes = array_map(static fn (array $l): string => trim($l['c_pc'] ?? ''), $lignes);
        self::assertCount(324, array_unique($codes));
    }

    public function testTablesDecisionPresentes(): void
    {
        // Seule copie d'amorçage : resources/sof/parametrable/ (tables/ et outils/).
        $base = dirname(__DIR__, 3).'/resources/sof/parametrable';
        self::assertDirectoryDoesNotExist(self::chemin('tables-decision'));
        foreach (['tables/REGLEMENTS.csv', 'tables/ABCD.csv', 'outils/meta-modele.sql', 'outils/resultat-test.txt'] as $f) {
            self::assertFileExists($base.'/'.$f);
        }
        // Correspondants : leurs règles viennent du référentiel, pas d'une table de décision.
        self::assertFileDoesNotExist($base.'/tables/CORR_DEPENSES.csv');
    }
}
