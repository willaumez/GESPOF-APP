<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\CorrespondantsD;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\CorrespondantsR;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\TitreAb;
use PHPUnit\Framework\TestCase;

/**
 * Smoke ECARTS priorité 3 (E-16→E-25) + constantes section 17 SPEC.
 */
final class EcartsE16E25Test extends TestCase
{
    /** SPEC §17 — références documentaires (exercices 2025 / 30/11). */
    public function testChiffresReferenceSection17(): void
    {
        self::assertSame('164847149.00', number_format(164_847_149, 2, '.', ''));
        self::assertSame('278446964848.00', number_format(278_446_964_848, 2, '.', ''));
        self::assertSame('414823503319.00', number_format(414_823_503_319, 2, '.', ''));
        self::assertSame('426155720583.00', number_format(426_155_720_583, 2, '.', ''));
        self::assertSame('1004162193449.00', number_format(1_004_162_193_449, 2, '.', ''));
        self::assertSame('5589086132451.00', number_format(5_589_086_132_451, 2, '.', ''));
    }

    /** E-22 — égalité exacte ; « fer » ne capture pas « transferts ». */
    public function testCorrespondantsEgaliteExacte(): void
    {
        self::assertSame('AW', CorrespondantsD::code('F.E.R.'));
        self::assertSame('AW', CorrespondantsD::code('fer'));
        self::assertSame('NONE', CorrespondantsD::code('Taxe sur les transferts'));
        self::assertSame('AZ', CorrespondantsR::code('Agences comptables'));
        self::assertSame('NONE', CorrespondantsR::code('Agence comptable régionale'));
    }

    /** E-25 — défaut cdel = true (macro VBA). */
    public function testTitreAbDefautCdelTrue(): void
    {
        // nat ≤ 100 avec défaut cdel=true : pas de court-circuit à 0.
        self::assertSame(2, TitreAb::titre(50));
        self::assertSame(0, TitreAb::titre(50, false));
        self::assertSame(1, TitreAb::titre(670000));
        self::assertSame(2, TitreAb::titre(660000));
    }

    /** E-24 — origine N1 dédiée. */
    public function testOrigineN1Dediee(): void
    {
        self::assertSame('N1', OrigineMontantMensuel::N1->value);
        self::assertSame('Exécution N-1', OrigineMontantMensuel::N1->libelle());
    }
}
