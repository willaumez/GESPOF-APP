<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Imports\Format\DateCellule;
use App\Module\ServiceOperationsFinancieres\Imports\Format\DateIllisibleException;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Lecture d'une date d'import : jamais devinée, refusée si illisible. */
final class DateCelluleTest extends TestCase
{
    /**
     * @return iterable<string, array{0: mixed, 1: ?string, 2?: string}>
     */
    public static function lisibles(): iterable
    {
        yield 'date typée' => [new \DateTimeImmutable('2025-01-03 14:30'), '2025-01-03'];
        yield 'n° de série Excel' => [Date::PHPToExcel(new \DateTimeImmutable('2025-01-03')), '2025-01-03'];
        yield 'n° de série en texte' => [(string) Date::PHPToExcel(new \DateTimeImmutable('2025-01-03')), '2025-01-03'];
        yield 'texte j/m/aaaa' => ['03/01/2025', '2025-01-03'];
        yield 'texte sans zéros' => ['3/1/2025', '2025-01-03'];
        yield 'texte avec heure' => ['03/01/2025 10:15:00', '2025-01-03'];
        yield 'ISO' => ['2025-01-03', '2025-01-03'];
        yield 'ISO avec heure' => ['2025-01-03 00:00:00', '2025-01-03'];
        yield 'format déclaré m/j/aaaa' => ['01/03/2025', '2025-01-03', 'm/d/Y'];
        yield 'vide' => ['  ', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('lisibles')]
    public function testDateLisible(mixed $valeur, ?string $attendu, string $format = DateCellule::FORMAT_TEXTE_DEFAUT): void
    {
        self::assertSame($attendu, DateCellule::lire($valeur, $format)?->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function illisibles(): iterable
    {
        yield 'mois 13' => ['2025-13-45'];
        yield 'jour 32' => ['32/01/2025'];
        yield 'année sur deux chiffres' => ['03/01/25'];
        yield 'texte' => ['TOTAL'];
        yield 'américain non déclaré' => ['01/31/2025'];
        yield 'n° de série hors bornes' => [20250103];
    }

    #[DataProvider('illisibles')]
    public function testDateIllisible(mixed $valeur): void
    {
        try {
            DateCellule::lire($valeur);
            self::fail('Date acceptée : '.var_export($valeur, true));
        } catch (DateIllisibleException $e) {
            self::assertSame((string) $valeur, $e->valeur);
        }
    }

    public function testPremiereColonneIllisible(): void
    {
        self::assertSame(
            ['colonne' => 'D_EMIS', 'valeur' => '2025-13-45'],
            DateCellule::premiereIllisible(['dat_regl' => '03/01/2025', 'D_EMIS' => '2025-13-45'], ['DAT_REGL', 'D_EMIS']),
        );
        self::assertNull(DateCellule::premiereIllisible(['D_CPTA' => null], ['D_CPTA']));
    }
}
