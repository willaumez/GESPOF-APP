<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RecalageDateEffetFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Lecture des règles à la date de l'opération (P3) et première date d'effet (P4), dans une
 * transaction annulée à la fin.
 */
final class FlechageDateVersionTest extends KernelTestCase
{
    /** Règlement antérieur, titre 2, NAT 661901 → B (testé avant NAT3 = 661). */
    private const REGLEMENT_B = ['categorie' => 'REG', 'type' => 'ANT', 'titre' => 2, 'nature' => 661901, 'mdr' => 101];

    private EntityManagerInterface $em;
    private FlechageDeterministeService $flechage;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->em->beginTransaction();
        $this->flechage = self::getContainer()->get(FlechageDeterministeService::class);
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        $this->em->close();
        parent::tearDown();
    }

    public function testUneOperationEstFlecheeAvecLaVersionEnVigueurASaDate(): void
    {
        $ref = self::getContainer()->get(ReferentielRepository::class)->findOneByCode('REGLEMENTS');
        self::assertNotNull($ref);
        $v1 = $this->flecher(new \DateTimeImmutable('2025-06-30'))['meta']['version'];

        // v2 identique à v1 (aucun écart de non-régression), en vigueur au 1er juillet.
        $versions = self::getContainer()->get(ReferentielVersionService::class);
        $brouillon = $versions->creerBrouillon($ref, new \DateTimeImmutable('2025-07-01'));
        $v2 = $versions->publier($brouillon)->getNumero();
        $this->viderCaches();

        self::assertSame($v1, $this->flecher(new \DateTimeImmutable('2025-06-30'))['meta']['version'], 'Juin : version précédente.');
        $juillet = $this->flecher(new \DateTimeImmutable('2025-07-15'));
        self::assertSame($v2, $juillet['meta']['version'], 'Juillet : nouvelle version.');
        self::assertSame('B', $juillet['code']);
        self::assertSame('2025-07-15', $juillet['meta']['date_reference']);
    }

    public function testExercice2024SansPuisAvecRecalageDeLaDateDEffet(): void
    {
        $date2024 = new \DateTimeImmutable('2024-06-15');
        $this->em->persist(new Exercice(2024, '0.00'));
        $this->em->flush();
        $plusAncien = (int) $this->em->getConnection()->fetchOne('SELECT MIN(annee) FROM sof_exercice');
        self::assertLessThanOrEqual(2024, $plusAncien);

        // Avant : la première version prend effet en 2025, aucune version n'est en vigueur en 2024.
        // Les règles viennent du référentiel « Règlements sur ordonnances », qui n'est pas daté :
        // l'opération est classée quand même.
        $this->em->getConnection()->executeStatement(RecalageDateEffetFlechage::SQL_RETABLIR);
        $this->viderCaches();
        $avant = $this->flecher($date2024);
        self::assertSame('B', $avant['code']);
        self::assertNull($avant['meta']['version']);

        // Recalage (migration) : idempotent.
        $modifiees = $this->em->getConnection()->executeStatement(RecalageDateEffetFlechage::SQL_RECALER);
        self::assertGreaterThan(0, $modifiees);
        self::assertSame(0, $this->em->getConnection()->executeStatement(RecalageDateEffetFlechage::SQL_RECALER));
        $this->viderCaches();

        $apres = $this->flecher($date2024);
        self::assertSame('B', $apres['code']);
        self::assertNotNull($apres['meta']['version']);
        self::assertSame(
            sprintf('%d-01-01', $plusAncien),
            RecalageDateEffetFlechage::dateEffetInitiale($plusAncien)->format('Y-m-d'),
        );
    }

    /**
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecher(\DateTimeImmutable $date): array
    {
        return $this->flechage->flecher(DomaineFlechage::REGLEMENT, self::REGLEMENT_B, $date);
    }

    private function viderCaches(): void
    {
        $this->em->clear();
        self::getContainer()->get(ReferentielLecteur::class)->reset();
        self::getContainer()->get(FlechageParametrableService::class)->reset();
        $this->flechage->reset();
    }
}
