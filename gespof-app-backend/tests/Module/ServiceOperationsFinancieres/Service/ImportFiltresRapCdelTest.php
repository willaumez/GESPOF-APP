<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\DcCdelService;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\DcRapService;
use PHPUnit\Framework\TestCase;

final class ImportFiltresRapCdelTest extends TestCase
{
    public function testRapNegatifConserveALImport(): void
    {
        self::assertSame('-1500.50', DcRapService::conserverMontantRap('-1500.50'));
        self::assertSame('-0.01', DcRapService::conserverMontantRap(-0.01));
    }

    public function testF6FiltreRapStrictementPositif(): void
    {
        self::assertNotNull(DcCdelService::filtrerRapPositif(['rap' => '10.00']));
        self::assertNull(DcCdelService::filtrerRapPositif(['rap' => '0.00']));
        self::assertNull(DcCdelService::filtrerRapPositif(['rap' => '-1.00']));
        self::assertTrue(LigneImportUtilitaire::cdelRapPositif('0.01'));
        self::assertFalse(LigneImportUtilitaire::cdelRapPositif('0.00'));
    }
}