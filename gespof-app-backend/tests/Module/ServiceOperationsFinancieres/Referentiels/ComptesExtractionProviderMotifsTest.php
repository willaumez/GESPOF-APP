<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielTvaRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class ComptesExtractionProviderMotifsTest extends TestCase
{
    /** TVA : lignes « Règlements IG » du référentiel des remboursements, sauf « sans nature ». */
    public function testLaTvaVientDeSonReferentiel(): void
    {
        $provider = $this->avecTva([['4781-99', '82'], ['4781-99', '']]);

        self::assertSame(['4781-99'], $provider->motifsCompte(FamilleCompteExtraction::TVA));
        self::assertSame('4781-99', $provider->motifCompte(FamilleCompteExtraction::TVA));
        self::assertSame('82', $provider->natureTva());
        self::assertSame([82], $provider->naturesTva());
        self::assertSame([], $this->avecTva([])->motifsCompte(FamilleCompteExtraction::TVA), 'Pas de compte par défaut.');
    }

    public function testMotifsRepliSeedSiVide(): void
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturn([]);
        $provider = new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class));

        self::assertSame('4701-5%', $provider->motifCompte(FamilleCompteExtraction::AVANCES, 'ETAT'));
        self::assertSame('4706-1%', $provider->motifCompte(FamilleCompteExtraction::AVANCES, 'POSTE'));
        self::assertSame(['4742-%'], $provider->motifsCompte(FamilleCompteExtraction::CREDITS_DELEGUES));
        self::assertNotEmpty($provider->motifsCompte(FamilleCompteExtraction::MOUVEMENTS_FONDS));
    }

    public function testRegistryLitMotifsProvider(): void
    {
        $provider = $this->avecTva([['4781-40', '90']], [
            new CompteExtraction(FamilleCompteExtraction::CREDITS_DELEGUES, '4742-99%', 'CDEL'),
        ]);
        $registry = new \App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry($provider);

        $tva = $registry->trouver('ig-tva');
        self::assertNotNull($tva);
        self::assertSame(['4781-40'], $tva->comptes);
        self::assertSame([90], $tva->natures);

        $cdel = $registry->trouver('ig-cdel-4742');
        self::assertNotNull($cdel);
        self::assertSame(['4742-99%'], $cdel->comptes);
    }

    /**
     * @param list<array{string, string}> $lignes        compte et nature des lignes « Règlements IG » actives
     * @param list<CompteExtraction>      $creditsDelegues
     */
    private function avecTva(array $lignes, array $creditsDelegues = []): ComptesExtractionProvider
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturnCallback(
            static fn (FamilleCompteExtraction $f): array => $f === FamilleCompteExtraction::CREDITS_DELEGUES ? $creditsDelegues : [],
        );
        $connexion = $this->createMock(Connection::class);
        $connexion->method('fetchAllAssociative')->willReturn(array_map(static fn (array $l): array => [
            'compte' => $l[0], 'table_nature' => $l[1] !== '' ? '52' : '', 'nature' => $l[1], 'role' => 'REGLEMENTS_IG', 'disponibilites' => 'NB',
        ], $lignes));

        return new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class), null, new ReferentielTvaRepository($connexion));
    }
}
