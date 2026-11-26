<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\EventSubscriber\SofSyncActiviteSubscriber;
use App\Module\ServiceOperationsFinancieres\Repository\SofSyncActiviteRepository;
use App\Module\ServiceOperationsFinancieres\Service\SofSyncActiviteTracker;
use App\Shared\Entite\Utilisateur;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class SofSyncActiviteSubscriberTest extends TestCase
{
    private SofSyncActiviteRepository&MockObject $repo;
    private SofSyncActiviteSubscriber $subscriber;
    private Security&MockObject $security;

    protected function setUp(): void
    {
        $this->repo = $this->createMock(SofSyncActiviteRepository::class);
        $clock = $this->createMock(ClockInterface::class);
        $clock->method('now')->willReturn(new \DateTimeImmutable('2025-11-25 12:00:00+01:00'));
        $tracker = new SofSyncActiviteTracker($this->repo, $clock, new NullLogger(), 60);
        $this->security = $this->createMock(Security::class);
        $this->subscriber = new SofSyncActiviteSubscriber(
            $tracker,
            $this->security,
            new NullLogger(),
        );
    }

    public function testRouteMetierAvecHeaderEnregistre(): void
    {
        $user = $this->createMock(Utilisateur::class);
        $user->method('getId')->willReturn(3);
        $this->security->method('getUser')->willReturn($user);

        $this->repo->expects(self::exactly(2))
            ->method('upsertThrottled')
            ->willReturn(true);

        $request = Request::create(
            '/api/v1/sof/recettes/douanieres/rapprochement',
            'GET',
            server: [
                'HTTP_X_SOF_SYNC_PRESETS' => 'ig-douanes,ig-rusid',
                'HTTP_X_SOF_DATE_DEBUT' => '2025-11-01',
                'HTTP_X_SOF_DATE_FIN' => '2025-11-21',
            ],
        );
        $request->attributes->set('_route', 'sof_rapprochement_douanes');

        $event = new RequestEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
        $this->subscriber->onKernelRequest($event);
    }

    public function testConsulterNEnregistrePas(): void
    {
        $user = $this->createMock(Utilisateur::class);
        $this->security->method('getUser')->willReturn($user);
        $this->repo->expects(self::never())->method('upsertThrottled');

        $request = Request::create(
            '/api/v1/sof/extractions/consulter',
            'POST',
            server: [
                'HTTP_X_SOF_SYNC_PRESETS' => 'ig-douanes',
                'HTTP_X_SOF_DATE_DEBUT' => '2025-11-01',
                'HTTP_X_SOF_DATE_FIN' => '2025-11-21',
            ],
        );
        $request->attributes->set('_route', 'sof_extractions_consulter');

        $event = new RequestEvent(
            $this->createMock(HttpKernelInterface::class),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );
        $this->subscriber->onKernelRequest($event);
    }
}
