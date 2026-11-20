<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Service\ComptesExtractionProvider;
use App\Module\ServiceOperationsFinancieres\Support\ComptesExtractionSeed;
use App\Module\ServiceOperationsFinancieres\Support\ComptesPetroleReferentiel;
use PHPUnit\Framework\TestCase;

/**
 * Référentiel comptes d'extraction — non-régression seed / repli (§6.3).
 */
final class CompteExtractionReferentielTest extends TestCase
{
    public function testSeedPetroleAligneSurFeuilles(): void
    {
        $seed = ComptesExtractionSeed::petrole();
        self::assertCount(15, $seed);
        self::assertCount(15, ComptesPetroleReferentiel::FEUILLES);
        foreach (ComptesPetroleReferentiel::FEUILLES as $i => $attendu) {
            self::assertSame($attendu['compte'], $seed[$i]['compte']);
            self::assertSame($attendu['nature'], $seed[$i]['nature']);
            self::assertSame(FamilleCompteExtraction::PETROLE, $seed[$i]['famille']);
        }
    }

    public function testProviderPetroleRepliSansTable(): void
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willThrowException(new \RuntimeException('table absente'));
        $codes = $this->createMock(CodeBeacRepository::class);

        $provider = new ComptesExtractionProvider($repo, $codes);
        $feuilles = $provider->feuillesPetrole(new \DateTimeImmutable());
        self::assertCount(15, $feuilles);
        self::assertSame('1812-201', $feuilles[0]['compte']);
    }

    public function testSeedCodesBeacNonVide(): void
    {
        $codes = ComptesExtractionSeed::codesBeac();
        self::assertNotEmpty($codes);
        $is = null;
        foreach ($codes as $c) {
            if ($c['code'] === 'IS') {
                $is = $c['type'];
                break;
            }
        }
        self::assertSame(ComptesPetroleReferentiel::typeDepuisCodeBeac('IS')?->value, $is);
    }
}
