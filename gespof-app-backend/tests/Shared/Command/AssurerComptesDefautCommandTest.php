<?php

declare(strict_types=1);

namespace App\Tests\Shared\Command;

use App\Shared\Command\AssurerComptesDefautCommand;
use App\Shared\Config\AppConfig;
use App\Shared\Entite\Utilisateur;
use App\Shared\Repository\UtilisateurRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AssurerComptesDefautCommandTest extends TestCase
{
    private UtilisateurRepository&MockObject $repository;
    private EntityManagerInterface&MockObject $em;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(UtilisateurRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
    }

    public function testNeCreeRienSiTousLesComptesExistentEtNeFaitQuUneRequete(): void
    {
        $existants = array_map(
            static fn (string $m): Utilisateur => (new Utilisateur())->setMatricule($m)->setEmail($m.'@gespof.local'),
            ['999070G', '999070', '999070B', '999071', '999071B', '999072', '999072B'],
        );
        $this->repository->expects(self::once())->method('trouverParMatriculesOuEmails')->willReturn($existants);
        $this->em->expects(self::never())->method('persist');
        $this->em->expects(self::never())->method('flush');

        $testeur = $this->testeur(new AppConfig('/projet', 'dev', 'http://localhost', '.*', 'secret'));

        self::assertSame(Command::SUCCESS, $testeur->execute([]));
        self::assertStringContainsString('existent déjà', $testeur->getDisplay());
    }

    public function testCreeLesComptesManquantsEnUnSeulFlush(): void
    {
        $existants = [(new Utilisateur())->setMatricule('999070G')->setEmail('999070G@gespof.local')];
        $this->repository->method('trouverParMatriculesOuEmails')->willReturn($existants);
        $this->em->expects(self::exactly(6))->method('persist')->with(self::isInstanceOf(Utilisateur::class));
        $this->em->expects(self::once())->method('flush');

        $testeur = $this->testeur(new AppConfig('/projet', 'dev', 'http://localhost', '.*', 'secret'));

        self::assertSame(Command::SUCCESS, $testeur->execute([]));
        self::assertStringContainsString('6 compte(s) par défaut créé(s)', $testeur->getDisplay());
    }

    public function testSimulationNEcritRien(): void
    {
        $this->repository->method('trouverParMatriculesOuEmails')->willReturn([]);
        $this->em->expects(self::never())->method('persist');
        $this->em->expects(self::never())->method('flush');

        $testeur = $this->testeur(new AppConfig('/projet', 'dev', 'http://localhost', '.*', ''));

        self::assertSame(Command::SUCCESS, $testeur->execute(['--dry-run' => true]));
        self::assertStringContainsString('7 compte(s) à créer', $testeur->getDisplay());
    }

    public function testEchoueSansMotDePasseConfigure(): void
    {
        $this->repository->method('trouverParMatriculesOuEmails')->willReturn([]);
        $this->em->expects(self::never())->method('flush');

        $testeur = $this->testeur(new AppConfig('/projet', 'dev', 'http://localhost', '.*', ''));

        self::assertSame(Command::FAILURE, $testeur->execute([]));
        self::assertStringContainsString('GESPOF_COMPTES_DEFAUT_MOT_DE_PASSE', $testeur->getDisplay());
    }

    public function testRefuseEnProdSansAutorisationExplicite(): void
    {
        $this->repository->expects(self::never())->method('trouverParMatriculesOuEmails');

        $testeur = $this->testeur(new AppConfig('/projet', 'prod', 'http://localhost', '.*', 'secret', false));

        self::assertSame(Command::FAILURE, $testeur->execute([]));
    }

    private function testeur(AppConfig $config): CommandTester
    {
        $hasher = $this->createStub(UserPasswordHasherInterface::class);
        $hasher->method('hashPassword')->willReturn('hash-factice');

        return new CommandTester(new AssurerComptesDefautCommand($this->repository, $this->em, $hasher, $config));
    }
}
