<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Import\ControleEnTetesImport;
use App\Module\ServiceOperationsFinancieres\Import\Formats\FormatDgiMode;
use PHPUnit\Framework\TestCase;

final class ControleEnTetesImportTest extends TestCase
{
    public function testColonneObligatoireManquanteBloque(): void
    {
        $format = new FormatDgiMode();
        $service = new ControleEnTetesImport();
        $result = $service->controler($format, ['MOIS', 'MODE']);

        self::assertFalse($result['valide']);
        self::assertContains('MONTANT', $result['manquantes']);
    }
}