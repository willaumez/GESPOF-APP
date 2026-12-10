<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\CompteDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeCompteDouane;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\CompteDouaneLecteur;
use App\Module\ServiceOperationsFinancieres\Recettes\Douanes\CompteDouaneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class CompteDouaneLecteurTest extends TestCase
{
    private ComptesExtractionProvider&MockObject $provider;
    private CompteDouaneRepository&MockObject $repository;
    private CompteDouaneLecteur $lecteur;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(ComptesExtractionProvider::class);
        $this->repository = $this->createMock(CompteDouaneRepository::class);
        $this->lecteur = new CompteDouaneLecteur($this->provider, $this->repository);
    }

    public function testActifsLitExtractionEnPriorite(): void
    {
        $ref = new CompteExtraction(
            FamilleCompteExtraction::DOUANE,
            '4784-101',
            'OWENDO',
        );
        $ref->setType(TypeCompteDouane::DOUANE_A_CREDIT->value);

        $this->provider->method('actifs')
            ->with(FamilleCompteExtraction::DOUANE, self::isInstanceOf(\DateTimeInterface::class))
            ->willReturn([$ref]);
        $this->repository->expects(self::never())->method('listerActifs');

        $liste = $this->lecteur->actifs();
        self::assertCount(1, $liste);
        self::assertSame('4784-101', $liste[0]->getCompte());
        self::assertSame(TypeCompteDouane::DOUANE_A_CREDIT, $liste[0]->getType());
        self::assertSame('OWENDO', $liste[0]->getLibelleCompte());
    }

    public function testActifsRepliLegacySiExtractionVide(): void
    {
        $legacy = new CompteDouane(
            TypeCompteDouane::DOUANE_AU_COMPTANT,
            '4784-201',
            'Comptant',
        );
        $this->provider->method('actifs')->willReturn([]);
        $this->repository->method('listerActifs')->willReturn([$legacy]);

        $liste = $this->lecteur->actifs();
        self::assertSame([$legacy], $liste);
    }

    public function testTrouverDepuisExtractionIgnoreLegacy(): void
    {
        $ref = new CompteExtraction(
            FamilleCompteExtraction::DOUANE,
            '4784-113',
            'OYEM',
        );
        $ref->setType(TypeCompteDouane::DOUANE_A_CREDIT->value);

        $this->provider->method('actifs')->willReturn([$ref]);
        $this->repository->expects(self::never())->method('trouverParCompte');

        $trouve = $this->lecteur->trouver('4784-999');
        self::assertNull($trouve, 'compte absent de Extraction → null (pas de repli legacy)');

        $ok = $this->lecteur->trouver('4784-113');
        self::assertInstanceOf(CompteDouane::class, $ok);
        self::assertSame('4784-113', $ok->getCompte());
    }

    public function testHorsRusidExclutRusid(): void
    {
        $credit = new CompteExtraction(FamilleCompteExtraction::DOUANE, '4784-101', 'A');
        $credit->setType(TypeCompteDouane::DOUANE_A_CREDIT->value);
        $rusid = new CompteExtraction(FamilleCompteExtraction::DOUANE, '4663-218', 'RUSID');
        $rusid->setType(TypeCompteDouane::RUSID->value);

        $this->provider->method('actifs')->willReturn([$credit, $rusid]);

        $liste = $this->lecteur->horsRusid();
        self::assertCount(1, $liste);
        self::assertSame('4784-101', $liste[0]->getCompte());
    }

    public function testBancaireSeulementDepuisExtraction(): void
    {
        $ref = new CompteExtraction(FamilleCompteExtraction::DOUANE, '4784-101', 'A');
        $ref->setBancaireSeulement(true);
        $this->provider->method('actifs')->willReturn([$ref]);

        $vue = new CompteDouane(TypeCompteDouane::DOUANE_A_CREDIT, '4784-101', 'A');
        self::assertTrue($this->lecteur->bancaireSeulement($vue));
    }
}
