<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\DataFixtures\CompteDouaneFixtures;
use App\Module\ServiceOperationsFinancieres\Support\ComptesExtractionSeed;
use App\Module\ServiceOperationsFinancieres\Support\ComptesPetroleReferentiel;
use App\Module\ServiceOperationsFinancieres\Support\SrotAgregats;
use PHPUnit\Framework\TestCase;

/** Comptages seed référentiel comptes d'extraction (SPEC §6.3). */
final class CompteExtractionSeedComptagesTest extends TestCase
{
    public function testDouanes34Petrole15EtCode300(): void
    {
        self::assertCount(34, CompteDouaneFixtures::listerDefaut());
        self::assertCount(15, ComptesExtractionSeed::petrole());
        self::assertCount(15, ComptesPetroleReferentiel::FEUILLES);
        self::assertSame(['300'], SrotAgregats::codesDouanes());
    }

    public function testCodesBeacInitialises(): void
    {
        self::assertGreaterThanOrEqual(10, count(ComptesExtractionSeed::codesBeac()));
    }
}