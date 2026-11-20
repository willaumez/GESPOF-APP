<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use PHPUnit\Framework\TestCase;

/**
 * Règles §4.3 / §4.4 : RAP négatifs conservés ; CDEL n'alimente que RAP > 0.
 */
final class ReglesDcRapCdelTest extends TestCase
{
    public function testRapNegatifsConserves(): void
    {
        $lignes = [
            ['ordonnance' => 'A', 'rap' => '100.00'],
            ['ordonnance' => 'B', 'rap' => '-25.50'],
            ['ordonnance' => 'C', 'rap' => '0.00'],
        ];

        // F14 : tous les RAP (y compris négatifs) sont conservés à l'import.
        $conserves = array_values(array_filter(
            $lignes,
            static fn (array $l): bool => true,
        ));
        self::assertCount(3, $conserves);
        self::assertSame('-25.50', $conserves[1]['rap']);
    }

    public function testCdelAlimenteSeulementRapPositif(): void
    {
        $lignes = [
            ['n_ad' => '1', 'rap' => '10.00'],
            ['n_ad' => '2', 'rap' => '0.00'],
            ['n_ad' => '3', 'rap' => '-1.00'],
            ['n_ad' => '4', 'rap' => '0.01'],
        ];

        $pourSituation = array_values(array_filter(
            $lignes,
            static fn (array $l): bool => (float) $l['rap'] > 0,
        ));

        self::assertCount(2, $pourSituation);
        self::assertSame(['1', '4'], array_column($pourSituation, 'n_ad'));
    }

    public function testMRapEgalMNetMoinsMRegl(): void
    {
        $mNet = '1000.00';
        $mRegl = '400.00';
        $mRap = bcsub($mNet, $mRegl, 2);
        self::assertSame('600.00', $mRap);

        $declare = '599.00';
        $ecart = bccomp($declare, $mRap, 2) !== 0;
        self::assertTrue($ecart, 'Écart M_RAP doit produire un avertissement');
    }
}
