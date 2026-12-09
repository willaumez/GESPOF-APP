<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CodeBeacService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * GET /referentiel/codes-beac : la liste passe par CodeBeacRepository::tous()
 * (régression : appel d'une méthode inexistante listerTous(), réponse 500).
 */
final class CodeBeacServiceTest extends TestCase
{
    public function testListerSerialiseLesCodesDuRepository(): void
    {
        $repository = $this->createMock(CodeBeacRepository::class);
        $repository->expects(self::once())->method('tous')->willReturn([
            new CodeBeac('ab12', 'TRANSFERT', 'Transfert BEAC'),
            new CodeBeac('CD34', 'AUTRE'),
        ]);
        $service = new CodeBeacService(
            $repository,
            $this->createStub(EntityManagerInterface::class),
            $this->createStub(JournalAuditService::class),
        );

        self::assertSame([
            ['code' => 'AB12', 'type' => 'TRANSFERT', 'libelle' => 'Transfert BEAC'],
            ['code' => 'CD34', 'type' => 'AUTRE', 'libelle' => null],
        ], $service->lister());
    }
}
