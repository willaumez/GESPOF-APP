<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\DataFixtures\CompteDouaneFixtures;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesExtractionSeed;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use PHPUnit\Framework\TestCase;

/** Comptages seed référentiel comptes d'extraction (SPEC §6). */
final class CompteExtractionSeedComptagesTest extends TestCase
{
    public function testDouanes34Petrole39EtCode300(): void
    {
        self::assertCount(34, CompteDouaneFixtures::listerDefaut());
        self::assertCount(39, ComptesExtractionSeed::petrole());
        self::assertCount(39, ComptesPetroleReferentiel::FEUILLES);
        self::assertCount(31, ComptesPetroleReferentiel::feuillesActives());
        self::assertSame(['300'], SrotAgregats::codesDouanes());
    }

    public function testCodesBeacInitialises(): void
    {
        self::assertGreaterThanOrEqual(10, count(ComptesExtractionSeed::codesBeac()));
    }

    public function testRmpGazEtVenteGazCodesSrot(): void
    {
        self::assertSame('265', ComptesPetroleReferentiel::codeSrotPourTypeCsv('RMP Gaz'));
        self::assertSame('266', ComptesPetroleReferentiel::codeSrotPourTypeCsv('Vente Gaz'));
        self::assertNull(ComptesPetroleReferentiel::codeSrotPourTypeCsv('Controle RMP'));
    }
}
