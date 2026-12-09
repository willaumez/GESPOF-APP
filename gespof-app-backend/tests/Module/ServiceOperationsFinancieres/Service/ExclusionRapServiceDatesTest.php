<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ExclusionRap;
use App\Module\ServiceOperationsFinancieres\Execution\Service\CalculRapService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ExclusionRapRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ExclusionRapService;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * date_exclusion est mappée en DATE_MUTABLE : le service doit y écrire un \DateTime
 * (régression : un \DateTimeImmutable faisait échouer le flush, GET /referentiel/exclusions-rap en 500).
 */
final class ExclusionRapServiceDatesTest extends TestCase
{
    /** @var list<ExclusionRap> */
    private array $persistees = [];

    private function service(): ExclusionRapService
    {
        $this->persistees = [];
        $repository = $this->createStub(ExclusionRapRepository::class);
        $repository->method('lister')->willReturn([]);
        $em = $this->createStub(EntityManagerInterface::class);
        $em->method('persist')->willReturnCallback(function (object $e): void {
            if ($e instanceof ExclusionRap) {
                $this->persistees[] = $e;
            }
        });

        return new ExclusionRapService($repository, $em, $this->createStub(CalculRapService::class));
    }

    private static function convertirCommeDoctrine(ExclusionRap $e): ?string
    {
        // Même conversion que le flush : lève InvalidType si le type PHP ne convient pas.
        return Type::getType(Types::DATE_MUTABLE)->convertToDatabaseValue($e->getDateExclusion(), new PostgreSQLPlatform());
    }

    public function testNatureFixeCreeeALaLectureEstEnregistrable(): void
    {
        $this->service()->lister();

        self::assertCount(1, $this->persistees);
        self::assertSame(date('Y-m-d'), self::convertirCommeDoctrine($this->persistees[0]));
    }

    public function testCreationAvecDateFournieEstEnregistrable(): void
    {
        $this->service()->creer(['type' => 'ORDONNANCE', 'code' => 'ORD-1', 'date_exclusion' => '2022-03-15']);

        self::assertSame('2022-03-15', self::convertirCommeDoctrine($this->persistees[0]));
    }

    public function testCreationSansDateUtiliseAujourdHui(): void
    {
        $this->service()->creer(['type' => 'MDR', 'code' => 'MDR-1']);

        self::assertSame(date('Y-m-d'), self::convertirCommeDoctrine($this->persistees[0]));
    }
}
