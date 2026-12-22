<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Prechargement;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ChargementAnnuleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\AnnulateurChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\FilesChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\WorkerVivantMiddleware;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\EtatPrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\SuiviChargementsCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Message\ActualiserPageMessage;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use App\Module\ServiceOperationsFinancieres\Message\PrechargerLectureOracleMessage;
use App\Module\ServiceOperationsFinancieres\Message\ProduireEtatBrutRapMessage;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use App\Shared\Config\AppConfig;
use App\Shared\Repository\SessionConnexionRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

final class AnnulateurChargementsTest extends TestCase
{
    private const DEBUT = '2023-01-01';
    private const FIN = '2023-01-31';

    public function testRetireCeQuiAttendEtGardeCycleProductionEtTravailEnCours(): void
    {
        [$retires, $etatJob, $annulationDemandee] = $this->jouer(static fn (AnnulateurChargements $a) => $a->toutAnnuler(), 'execution.rap');

        self::assertSame([1, 5, 6, 7], $retires);
        self::assertSame(PageActualisation::ETAT_ERREUR, $etatJob);
        self::assertTrue($annulationDemandee);
    }

    public function testViderLHistoriqueNeRetireQueLesChargementsAbandonnes(): void
    {
        [$retires, $etatJob, $annulationDemandee] = $this->jouer(static fn (AnnulateurChargements $a) => $a->viderHistorique(), null);

        self::assertSame([6, 7], $retires);
        self::assertSame(PageActualisation::ETAT_EN_COURS, $etatJob);
        self::assertFalse($annulationDemandee);
    }

    /**
     * @param callable(AnnulateurChargements): void $action
     * @param string|null                           $pageLiberee page en attente que l'action retire de la file
     *
     * @return array{0: list<int>, 1: string, 2: bool}
     */
    private function jouer(callable $action, ?string $pageLiberee): array
    {
        $horloge = new MockClock('2026-12-21 12:00:00');
        $pool = new ArrayAdapter();
        $etat = new EtatPrechargement($pool, new LockFactory(new InMemoryStore()));
        $etat->modifierPlages(static fn (): array => ['p' => ['debut' => self::DEBUT, 'fin' => self::FIN, 'vue_le' => 1]]);
        $cle = static fn (string $type, string $code): string => EtatPrechargement::cleUnite($type, $code, self::DEBUT, self::FIN);
        foreach ([['page', 'execution.rap'], ['traitement', 'traitement-petrole'], ['lecture', 'douanes-lot']] as [$type, $code]) {
            $etat->marquerEnFile($cle($type, $code), 1);
        }
        // Le worker du message 2 est vivant ; celui du message 7 est mort depuis une minute.
        $verrous = new InMemoryStore();
        $middleware = new WorkerVivantMiddleware(new LockFactory($verrous));
        $vivant = (new LockFactory($verrous))->createLock('sof_message:2');
        $vivant->acquire();
        $utc = static fn (int $avant): string => gmdate('Y-m-d H:i:s', $horloge->now()->getTimestamp() - $avant);
        $ligne = static fn (int $id, object $m, ?int $prisDepuis = null): array => [
            'id' => $id, 'body' => (new PhpSerializer())->encode(new Envelope($m))['body'], 'queue_name' => 'sof_prechargement',
            'available_at' => $utc(600), 'delivered_at' => $prisDepuis !== null ? $utc($prisDepuis) : null,
        ];
        $connexion = $this->createMock(Connection::class);
        $connexion->method('fetchAllAssociative')->willReturn([
            $ligne(1, new SynchroniserPageSofMessage('execution.rap', self::DEBUT, self::FIN, 'x')),
            $ligne(2, new PrechargerLectureOracleMessage('traitement-petrole', self::DEBUT, self::FIN, 'x'), 60),
            $ligne(3, new CyclePrechargementSofMessage(null, null, CyclePrechargementSofMessage::CYCLE, 'c')),
            $ligne(4, new ProduireEtatBrutRapMessage(1)),
            $ligne(5, new ActualiserPageMessage(9)),
            $ligne(6, new PrechargerLectureOracleMessage('douanes-rusid', self::DEBUT, self::FIN, 'x'), 4000),
            $ligne(7, new PrechargerLectureOracleMessage('traitement-fiscal', self::DEBUT, self::FIN, 'x'), 60),
        ]);
        $retires = [];
        $connexion->method('executeStatement')->willReturnCallback(static function (string $sql, array $p) use (&$retires): int {
            $retires[] = $p['id'];

            return 1;
        });
        $job = new PageActualisation('execution.rap', new \DateTimeImmutable(self::DEBUT), new \DateTimeImmutable(self::FIN));
        $jobs = $this->createStub(PageActualisationRepository::class);
        $jobs->method('find')->willReturn($job);
        $annulation = new AnnulationChargements($pool);

        $action(new AnnulateurChargements(
            new FilesChargements($connexion, $middleware, $horloge),
            $etat,
            $this->prechargement($etat, $horloge),
            (new \ReflectionClass(TraitementDiffereService::class))->newInstanceWithoutConstructor(),
            $jobs,
            $this->createStub(EntityManagerInterface::class),
            $annulation,
            $horloge,
        ));

        self::assertSame($pageLiberee === null ? 1 : null, $etat->unite($cle('page', 'execution.rap'))['en_file_depuis']);
        self::assertNull($etat->unite($cle('lecture', 'douanes-lot'))['en_file_depuis'], 'Sans message : reste d\'un worker disparu.');
        self::assertSame(1, $etat->unite($cle('traitement', 'traitement-petrole'))['en_file_depuis'], 'Encore en cours.');
        self::assertNotNull($annulation->historiqueEffaceLe());

        return [$retires, $job->getEtat(), $annulation->demandeeLe() !== null];
    }

    public function testLeVerrouNeTientQuePendantLeTraitementDuMessage(): void
    {
        $middleware = new WorkerVivantMiddleware(new LockFactory(new InMemoryStore()));
        $pendant = null;
        $suivant = $this->createStub(MiddlewareInterface::class);
        $suivant->method('handle')->willReturnCallback(static function (Envelope $e) use ($middleware, &$pendant): Envelope {
            $pendant = $middleware->estAbandonne(12, 100, 200);

            return $e;
        });
        $pile = $this->createStub(StackInterface::class);
        $pile->method('next')->willReturn($suivant);

        $middleware->handle(new Envelope(new \stdClass(), [new ReceivedStamp('sof_long'), new TransportMessageIdStamp('12')]), $pile);

        self::assertFalse($pendant, 'Worker au travail.');
        self::assertTrue($middleware->estAbandonne(12, 100, 200), 'Pris mais plus personne ne le traite.');
        self::assertFalse($middleware->estAbandonne(12, 199, 200), 'Tout juste pris : laisser le temps de poser le verrou.');
    }

    public function testUneLectureEnCoursEstJeteeEtPasMiseEnCache(): void
    {
        $annulation = new AnnulationChargements(new ArrayAdapter());
        $cache = new SofOracleLignesCache(
            new TagAwareAdapter(new ArrayAdapter()), new LockFactory(new InMemoryStore()),
            new AppConfig('/projet', 'test', 'http://localhost', '.*'), new MockClock(), new NullLogger(), $annulation,
        );
        $lectures = 0;
        $lire = static function () use (&$lectures, $annulation): array {
            // L'utilisateur clique « Tout annuler » pendant la première lecture Oracle.
            if (++$lectures === 1) {
                $annulation->demander();
            }

            return ['ligne'];
        };
        try {
            $annulation->suivre(static fn (): array => $cache->obtenir('cle', $lire));
            self::fail('Le chargement devait être annulé.');
        } catch (ChargementAnnuleException) {
        }

        // Un nouveau chargement, demandé après l'annulation, n'est pas concerné et relit Oracle.
        self::assertSame(['ligne'], $annulation->suivre(static fn (): array => $cache->obtenir('cle', $lire)));
        self::assertSame(2, $lectures);
    }

    public function testListeApresAnnulationEtHistoriqueVide(): void
    {
        $e = static fn (string $etat, ?string $depuis, ?string $fin, string $type = 'page'): array => ['etat' => $etat, 'type' => $type, 'depuis' => $depuis, 'termine_le' => $fin, 'message' => null];

        $liste = Calcul::apresAnnulation([
            $e(Calcul::OK, null, '10:00'), $e(Calcul::INTERROMPU, '10:30', null), $e(Calcul::ERREUR, null, '12:30'),
            $e(Calcul::EN_ATTENTE, '10:00', null), $e(Calcul::EN_COURS, '11:00', null), $e(Calcul::EN_COURS, '11:00', null, 'production'),
        ], '11:30', '12:00');

        self::assertSame([Calcul::ERREUR, Calcul::EN_ATTENTE, Calcul::EN_COURS, Calcul::EN_COURS], array_column($liste, 'etat'));
        self::assertStringContainsString('Annulation demandée', $liste[2]['message']);
        self::assertNull($liste[3]['message'], 'Une production n\'est pas annulée.');
    }

    private function prechargement(EtatPrechargement $etat, MockClock $horloge): PrechargementSofService
    {
        $service = (new \ReflectionClass(PrechargementSofService::class))->newInstanceWithoutConstructor();
        foreach (['etat' => $etat, 'horloge' => $horloge, 'sessions' => $this->createStub(SessionConnexionRepository::class)] as $nom => $valeur) {
            (new \ReflectionProperty(PrechargementSofService::class, $nom))->setValue($service, $valeur);
        }

        return $service;
    }
}
