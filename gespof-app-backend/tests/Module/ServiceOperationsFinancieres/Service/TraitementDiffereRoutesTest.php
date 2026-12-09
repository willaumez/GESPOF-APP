<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\RouterInterface;

/**
 * Chaque route différable existe dans le routeur réel, sous /api/v1/sof : une faute de frappe
 * dans ROUTES_AUTORISEES rendrait le traitement différé impossible sans autre symptôme.
 */
final class TraitementDiffereRoutesTest extends KernelTestCase
{
    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    public function testLesRoutesAutoriseesExistentSousLApiSof(): void
    {
        $routes = self::getContainer()->get(RouterInterface::class)->getRouteCollection();

        foreach (TraitementDiffereService::ROUTES_AUTORISEES as $nom) {
            $route = $routes->get($nom);
            self::assertNotNull($route, "Route différable inconnue : {$nom}");
            self::assertStringStartsWith('/api/v1/sof/', $route->getPath(), $nom);
        }
        self::assertSame(
            TraitementDiffereService::ROUTES_AUTORISEES,
            array_values(array_unique(TraitementDiffereService::ROUTES_AUTORISEES)),
            'Pas de doublon',
        );
    }
}
