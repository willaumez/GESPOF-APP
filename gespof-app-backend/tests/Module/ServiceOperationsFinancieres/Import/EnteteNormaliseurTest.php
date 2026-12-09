<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Format\EnteteNormaliseur;
use PHPUnit\Framework\TestCase;

final class EnteteNormaliseurTest extends TestCase
{
    public function testEcheanceVariants(): void
    {
        self::assertSame('ECHEANCE', EnteteNormaliseur::normaliser('ECHÉANCE'));
        self::assertSame('ECHEANCE', EnteteNormaliseur::normaliser('Echeance'));
        self::assertSame('ECHEANCE', EnteteNormaliseur::normaliser('ECHEANCE'));
    }

    public function testEspacesEtDegre(): void
    {
        self::assertSame('N_AD', EnteteNormaliseur::normaliser('N° AD'));
        self::assertSame('DATE_DE_VALEUR', EnteteNormaliseur::normaliser('DATE DE VALEUR'));
        self::assertSame('RESTE_A_PAYER', EnteteNormaliseur::normaliser('RESTE À PAYER'));
    }
}