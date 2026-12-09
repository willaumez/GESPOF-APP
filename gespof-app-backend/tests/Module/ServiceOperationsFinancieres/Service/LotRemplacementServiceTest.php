<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Service\LotRemplacementService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * §1 : un lot Excel XRGV ACTIF ne doit pas être remplacé par une extraction Oracle vide.
 *
 * Depuis le « snapshot unique » (commit 6d91dc13), les lots précédents de la même portée
 * sont supprimés (`EntityManager::remove`) au lieu d'être marqués REMPLACE.
 */
final class LotRemplacementServiceTest extends TestCase
{
    private LotImportRepository&MockObject $lotRepo;
    private EntityManagerInterface&MockObject $em;
    private LotRemplacementService $service;
    private Periode $periode;
    private LotImport $lotExcelActif;

    protected function setUp(): void
    {
        $this->lotRepo = $this->createMock(LotImportRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->service = new LotRemplacementService(
            $this->lotRepo,
            new ExtractionRegistry(),
            $this->em,
        );

        $exercice = new Exercice(2026);
        $this->periode = new Periode($exercice, 1);
        $this->lotExcelActif = new LotImport($this->periode, FormatImport::F2, [
            'source' => 'dc-regl',
            'origine' => 'excel',
        ]);
        $this->lotExcelActif->setNbLignes(42);
        $this->lotExcelActif->setStatut(StatutLotImport::ACTIF);
    }

    public function testExtractionOracleVideConserveLotExcelActif(): void
    {
        $this->em->expects(self::never())->method('flush');
        $this->em->expects(self::never())->method('remove');
        $this->lotRepo->expects(self::never())->method('lister');
        $this->lotRepo->expects(self::never())->method('createQueryBuilder');

        try {
            // source_lot XRGV = dc-regl (portée CUMUL exercice)
            $this->service->remplacerPrecedents($this->periode, 'dc-regl', 0);
            self::fail('DonneesInvalidesException attendue');
        } catch (DonneesInvalidesException $e) {
            self::assertSame(LotRemplacementService::MESSAGE_LOT_VIDE, $e->getMessage());
        }

        self::assertSame(StatutLotImport::ACTIF, $this->lotExcelActif->getStatut());
    }

    public function testLotNonVideRemplacePrecedentsCumul(): void
    {
        $this->mockQueryBuilderResult([$this->lotExcelActif]);
        $this->em->expects(self::once())->method('remove')->with(self::identicalTo($this->lotExcelActif));
        $this->em->expects(self::once())->method('flush');

        $this->service->remplacerPrecedents($this->periode, 'dc-regl', 10);
    }

    public function testForcerLotVideExigeMotif(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('Motif obligatoire');

        $this->service->remplacerPrecedents($this->periode, 'dc-regl', 0, true, null);
    }

    public function testForcerLotVideAvecMotifAutoriseRemplacement(): void
    {
        $this->mockQueryBuilderResult([$this->lotExcelActif]);
        $this->em->expects(self::once())->method('remove')->with(self::identicalTo($this->lotExcelActif));
        $this->em->expects(self::once())->method('flush');

        $this->service->remplacerPrecedents(
            $this->periode,
            'dc-regl',
            0,
            true,
            'Annulation volontaire du lot Excel',
        );
    }

    public function testAssertRemplacementAutoriseRefuseZeroSansForce(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage(LotRemplacementService::MESSAGE_LOT_VIDE);

        LotRemplacementService::assertRemplacementAutorise(0);
    }

    /**
     * @param list<LotImport> $lots
     */
    private function mockQueryBuilderResult(array $lots): void
    {
        $query = $this->createMock(Query::class);
        $query->method('getResult')->willReturn($lots);

        $qb = $this->createMock(QueryBuilder::class);
        $qb->method('innerJoin')->willReturnSelf();
        $qb->method('andWhere')->willReturnSelf();
        $qb->method('setParameter')->willReturnSelf();
        $qb->method('getQuery')->willReturn($query);

        $this->lotRepo->method('createQueryBuilder')->willReturn($qb);
    }
}
