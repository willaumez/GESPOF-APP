<?php

declare(strict_types=1);

namespace App\Tests\Shared\Service;

use App\Shared\Config\AppConfig;
use App\Shared\Entite\SessionConnexion;
use App\Shared\Entite\Utilisateur;
use App\Shared\Enum\MotifDeconnexion;
use App\Shared\Enum\RoleAcces;
use App\Shared\Repository\SessionConnexionRepository;
use App\Shared\Service\AuditConnexionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Cache « session JWT ouverte » : une seule lecture SQL par session et par TTL,
 * invalidée dès qu'une session de l'utilisateur est fermée.
 */
final class AuditConnexionServiceCacheTest extends TestCase
{
    private SessionConnexionRepository&MockObject $repository;
    private Utilisateur $utilisateur;
    private SessionConnexion $session;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SessionConnexionRepository::class);

        $this->utilisateur = (new Utilisateur())->setMatricule('999072')->setEmail('999072@gespof.local');
        $this->utilisateur->setRolesAcces([RoleAcces::AGENT_SOF]);
        (new \ReflectionProperty(Utilisateur::class, 'id'))->setValue($this->utilisateur, 7);

        $this->session = (new SessionConnexion())->setUtilisateur($this->utilisateur);
    }

    public function testUneSeuleLectureSqlTantQueLeCacheEstValide(): void
    {
        $this->repository->expects(self::once())->method('findByUuid')->willReturn($this->session);
        $service = $this->service(30);

        self::assertTrue($service->sessionEstActive($this->session->getUuid()));
        self::assertTrue($service->sessionEstActive($this->session->getUuid()));
        self::assertTrue($service->sessionEstActive($this->session->getUuid()));
    }

    public function testDeconnexionInvalideLeCache(): void
    {
        $this->repository->method('findByUuid')->willReturn($this->session);
        $service = $this->service(30);

        self::assertTrue($service->sessionEstActive($this->session->getUuid()));

        $service->cloturerSession($this->utilisateur, $this->session->getUuid(), MotifDeconnexion::DECONNEXION);

        self::assertFalse($service->sessionEstActive($this->session->getUuid()));
    }

    public function testNouvelleConnexionAilleursInvalideLesSessionsDeLUtilisateur(): void
    {
        $lectures = 0;
        $this->repository->method('findByUuid')->willReturnCallback(function () use (&$lectures): SessionConnexion {
            ++$lectures;

            return $this->session;
        });
        // Simule la fermeture SQL faite par cloturerOuvertesParUtilisateur().
        $this->repository->expects(self::once())->method('cloturerOuvertesParUtilisateur')
            ->willReturnCallback(function (): int {
                $this->session->cloturer(new \DateTimeImmutable(), MotifDeconnexion::NOUVELLE_CONNEXION);

                return 1;
            });
        $service = $this->service(30);

        self::assertTrue($service->sessionEstActive($this->session->getUuid()));
        self::assertSame(1, $lectures);

        $service->rattacherOuOuvrir($this->utilisateur, null, new \DateTimeImmutable('+1 hour'), true);

        self::assertFalse($service->sessionEstActive($this->session->getUuid()));
        self::assertSame(2, $lectures);
    }

    public function testTtlZeroDesactiveLeCache(): void
    {
        $this->repository->expects(self::exactly(2))->method('findByUuid')->willReturn($this->session);
        $service = $this->service(0);

        $service->sessionEstActive($this->session->getUuid());
        $service->sessionEstActive($this->session->getUuid());
    }

    public function testSessionInconnueEstRefusee(): void
    {
        $this->repository->method('findByUuid')->willReturn(null);

        self::assertFalse($this->service(30)->sessionEstActive('00000000-0000-4000-8000-000000000000'));
    }

    private function service(int $ttl): AuditConnexionService
    {
        return new AuditConnexionService(
            $this->repository,
            new RequestStack(),
            new TagAwareAdapter(new ArrayAdapter()),
            new AppConfig('/projet', 'test', 'http://localhost', '.*', '', false, $ttl),
        );
    }
}
