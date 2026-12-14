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
    public function testDouanes34Petrole15EtCode300(): void
    {
        self::assertCount(34, CompteDouaneFixtures::listerDefaut());
        self::assertCount(15, ComptesExtractionSeed::petrole());
        self::assertCount(15, ComptesPetroleReferentiel::FEUILLES);
        self::assertCount(15, ComptesPetroleReferentiel::feuillesActives());
        self::assertSame(['300'], SrotAgregats::codesDouanes());
    }

    public function testCodesBeacInitialises(): void
    {
        self::assertGreaterThanOrEqual(10, count(ComptesExtractionSeed::codesBeac()));
    }

    public function testRmpGazEtVenteGazCodesSrot(): void
    {
        // RMP Gaz rattache au type RMP (261) ; Vente État gaz → PIPES (266).
        self::assertSame('261', ComptesPetroleReferentiel::codeSrotPourTypeCsv('RMP Gaz'));
        self::assertSame('266', ComptesPetroleReferentiel::codeSrotPourTypeCsv('Vente Gaz'));
        self::assertSame('261', ComptesPetroleReferentiel::codeSrotPourTypeCsv('RMP'));
        self::assertSame('264', ComptesPetroleReferentiel::codeSrotPourTypeCsv('Discount et Boni'));
    }
}
