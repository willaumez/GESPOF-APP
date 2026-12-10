<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\CompletudeReferentielsService;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class CompletudeReferentielsServiceTest extends TestCase
{
    public function testMarqueLesReferentielsVides(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn(0);
        $service = new CompletudeReferentielsService($connection);

        $res = $service->obtenir();
        self::assertContains('sof-ref-nomenclature', $res['manquants']);
        self::assertContains('sof-ref-comptes', $res['manquants']);
        self::assertContains('sof-ref-postes', $res['manquants']);
        self::assertNotEmpty($res['items']);
        foreach ($res['items'] as $item) {
            if (\in_array($item['id'], $res['manquants'], true)) {
                self::assertTrue($item['manquant']);
                self::assertSame(0, $item['nombre']);
            }
        }
    }

    public function testAucunManquantSiRempli(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('fetchOne')->willReturn(12);
        $service = new CompletudeReferentielsService($connection);

        $res = $service->obtenir();
        self::assertSame([], $res['manquants']);
        foreach ($res['items'] as $item) {
            self::assertFalse($item['manquant']);
            self::assertGreaterThan(0, $item['nombre']);
        }
    }
}
