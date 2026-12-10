<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use PHPUnit\Framework\TestCase;

final class ComptesExtractionProviderMotifsTest extends TestCase
{
    public function testMotifsDepuisBase(): void
    {
        $tva = new CompteExtraction(FamilleCompteExtraction::TVA, '4781-99', 'TVA custom', '82');
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturnCallback(
            static function (FamilleCompteExtraction $f) use ($tva): array {
                return $f === FamilleCompteExtraction::TVA ? [$tva] : [];
            },
        );
        $provider = new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class));

        self::assertSame(['4781-99'], $provider->motifsCompte(FamilleCompteExtraction::TVA));
        self::assertSame('4781-99', $provider->motifCompte(FamilleCompteExtraction::TVA));
        self::assertSame('82', $provider->natureTva());
        self::assertSame([82], $provider->naturesTva());
    }

    public function testMotifsRepliSeedSiVide(): void
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturn([]);
        $provider = new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class));

        self::assertSame(['4781-31'], $provider->motifsCompte(FamilleCompteExtraction::TVA));
        self::assertSame('4701-5%', $provider->motifCompte(FamilleCompteExtraction::AVANCES, 'ETAT'));
        self::assertSame('4706-1%', $provider->motifCompte(FamilleCompteExtraction::AVANCES, 'POSTE'));
        self::assertSame(['4742-%'], $provider->motifsCompte(FamilleCompteExtraction::CREDITS_DELEGUES));
        self::assertNotEmpty($provider->motifsCompte(FamilleCompteExtraction::MOUVEMENTS_FONDS));
    }

    public function testRegistryLitMotifsProvider(): void
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturnCallback(
            static function (FamilleCompteExtraction $f): array {
                return match ($f) {
                    FamilleCompteExtraction::TVA => [
                        new CompteExtraction(FamilleCompteExtraction::TVA, '4781-40', 'TVA X', '90'),
                    ],
                    FamilleCompteExtraction::CREDITS_DELEGUES => [
                        new CompteExtraction(FamilleCompteExtraction::CREDITS_DELEGUES, '4742-99%', 'CDEL'),
                    ],
                    default => [],
                };
            },
        );
        $provider = new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class));
        $registry = new \App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry($provider);

        $tva = $registry->trouver('ig-tva');
        self::assertNotNull($tva);
        self::assertSame(['4781-40'], $tva->comptes);
        self::assertSame([90], $tva->natures);

        $cdel = $registry->trouver('ig-cdel-4742');
        self::assertNotNull($cdel);
        self::assertSame(['4742-99%'], $cdel->comptes);
    }
}
