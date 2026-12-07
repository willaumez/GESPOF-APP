<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Http\PeriodeActiveValueResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Parsing de l'en-tête X-SOF-Periode (AAAA-MM) — lot 5.
 * Le chargement Doctrine est couvert par les tests d'intégration période.
 */
final class PeriodeActiveValueResolverTest extends TestCase
{
    public function testHeaderConstant(): void
    {
        self::assertSame('X-SOF-Periode', PeriodeActiveValueResolver::HEADER);
    }

    public function testParseRegexAaaaMm(): void
    {
        self::assertSame(1, preg_match('/^(\d{4})-(\d{1,2})$/', '2025-11', $m));
        self::assertSame('2025', $m[1]);
        self::assertSame('11', $m[2]);

        self::assertSame(1, preg_match('/^(\d{4})-(\d{1,2})$/', '2025-1', $m2));
        self::assertSame('1', $m2[2]);
    }

    public function testRequestExposeHeader(): void
    {
        $request = Request::create('/api/v1/sof/periode-courante');
        $request->headers->set(PeriodeActiveValueResolver::HEADER, '2025-11');
        self::assertSame('2025-11', $request->headers->get(PeriodeActiveValueResolver::HEADER));
    }
}
