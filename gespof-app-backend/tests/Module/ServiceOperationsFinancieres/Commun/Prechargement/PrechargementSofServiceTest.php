<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Prechargement;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\SynchronisationAutomatiquePageService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\PeriodeService;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\EventListener\PrechargementConnexionListener;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurLecturesOracle;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurTraitementsMois;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\EtatPrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\OrdrePrechargement;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use App\Module\ServiceOperationsFinancieres\Message\PrechargerLectureOracleMessage;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use App\Shared\Config\AppConfig;
use App\Shared\Entite\Utilisateur;
use App\Shared\Repository\SessionConnexionRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;
use Symfony\Component\Messenger\Stamp\TransportNamesStamp;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Chaîne de préchargement entretenue par les connexions : arrêt sans utilisateur, envoi en
 * parallèle (un message par page et par lecture), reprogrammation différée, pas de doublon.
 */
final class PrechargementSofServiceTest extends TestCase
{
    private const DEBUT = '2022-03-01';
    private const FIN = '2022-03-31';

    private MockClock $horloge;
    private InMemoryStore $verrous;
    private SessionConnexionRepository&MockObject $sessions;
    private PeriodeRepository&MockObject $periodes;
    private int $sessionsActives = 1;
    private bool $moisExiste = true;
    private StatutPeriode $statut = StatutPeriode::OUVERTE;
    /** @var list<Envelope> */
    private array $envois = [];
    private ArrayAdapter $poolEtat;

    protected function setUp(): void
    {
        $this->horloge = new MockClock('2026-12-08 10:00:00');
        $this->verrous = new InMemoryStore();
        $this->poolEtat = new ArrayAdapter();
        $this->sessions = $this->createMock(SessionConnexionRepository::class);
        $this->sessions->method('compterActivesParRoles')->willReturnCallback(fn (): int => $this->sessionsActives);
        $this->periodes = $this->createMock(PeriodeRepository::class);
        $this->periodes->method('trouver')->willReturnCallback(fn (): ?Periode => $this->moisExiste ? $this->periode() : null);
        $this->periodes->method('find')->willReturnCallback(fn (): Periode => $this->periode());
    }

    public function testSansUtilisateurConnecteLaChaineSArreteSansRienEnvoyer(): void
    {
        $this->sessionsActives = 0;
        $service = $this->service();

        $resultat = $service->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::MANUEL));

        self::assertSame('arrete', $resultat['statut']);
        self::assertSame([], $this->envois);
        self::assertSame('arretee', $this->etat()->chaine()['statut']);
    }

    public function testUnCycleEnvoieChaquePageEtChaqueLectureEtSeReprogramme(): void
    {
        $resultat = $this->service()->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));

        $nbPages = \count(SofPageOracleCatalogue::tous());
        $nbLectures = \count(PrechargeurLecturesOracle::CIBLES);
        self::assertSame('ok', $resultat['statut']);
        $nbTraitements = \count(PrechargeurTraitementsMois::CIBLES);
        self::assertSame($nbPages + $nbLectures + $nbTraitements, $resultat['envoyes']);
        self::assertCount($nbPages, $this->messages(SynchroniserPageSofMessage::class));
        self::assertCount($nbLectures + $nbTraitements, $this->messages(PrechargerLectureOracleMessage::class));

        $differes = $this->cyclesDifferes();
        self::assertCount(1, $differes);
        self::assertSame(1_800_000, $differes[0]->last(DelayStamp::class)?->getDelay());
        $chaine = $this->etat()->chaine();
        self::assertSame('active', $chaine['statut']);
        self::assertSame($chaine['id'], $differes[0]->getMessage()->chaineId);
        self::assertSame($this->horloge->now()->getTimestamp() + 1800, $chaine['prochain']);
    }

    public function testLesRecettesPartentAvantLesDepenses(): void
    {
        $this->service()->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));

        $codes = [];
        foreach ($this->envois as $e) {
            $m = $e->getMessage();
            if (!$m instanceof CyclePrechargementSofMessage) {
                $codes[] = $m instanceof SynchroniserPageSofMessage ? $m->pageCode : $m->cible;
            }
        }
        self::assertSame(['traitement-douanes', 'traitement-petrole', 'traitement-fiscal', 'traitement-tva'], \array_slice($codes, 0, 4));
        self::assertSame(array_column(OrdrePrechargement::UNITES, 'code'), $codes);
    }

    public function testLOrdreContientChaqueChargementUneFois(): void
    {
        $attendus = [...array_keys(SofPageOracleCatalogue::tous()), ...PrechargeurLecturesOracle::CIBLES, ...PrechargeurTraitementsMois::CIBLES];
        self::assertEqualsCanonicalizing($attendus, array_column(OrdrePrechargement::UNITES, 'code'));
    }

    public function testLeFiscalAttendLaFinDuPetrole(): void
    {
        $service = $this->service();
        $service->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));
        $fiscal = array_values(array_filter($this->messages(PrechargerLectureOracleMessage::class), static fn ($m): bool => $m->cible === PrechargeurTraitementsMois::FISCAL))[0];
        $this->envois = [];

        $service->prechargerLecture($fiscal);
        self::assertCount(1, $this->envois);
        self::assertSame($fiscal, $this->envois[0]->getMessage());
        self::assertSame(15000, $this->envois[0]->last(DelayStamp::class)?->getDelay());

        // Pétrole terminé : le fiscal ne se remet plus en file.
        $this->etat()->terminerUnite(EtatPrechargement::cleUnite('traitement', PrechargeurTraitementsMois::PETROLE, self::DEBUT, self::FIN), ['statut' => 'enregistre', 'le' => 1]);
        $this->sessionsActives = 0;
        $this->envois = [];
        $service->prechargerLecture($fiscal);
        self::assertSame([], $this->envois);
    }

    public function testSansMoisEnBaseRienNEstChargeNiALaConnexionNiALaConsultation(): void
    {
        $service = $this->service();
        $this->moisExiste = false;

        $service->noterPlage(7, self::DEBUT, self::FIN);
        self::assertSame([], $this->envois, 'Consulter une période absente ne charge rien.');
        $service->surConnexion(7);
        $resultat = $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);
        self::assertSame(0, $resultat['envoyes']);

        // Le mois est ouvert : la même plage se charge aussitôt, sans attendre 30 min.
        $this->moisExiste = true;
        $this->envois = [];
        $service->noterPlage(7, self::DEBUT, self::FIN);
        self::assertCount(1, $this->messages(CyclePrechargementSofMessage::class));
    }

    public function testUnePlagePartielleNExtraitPasLeMois(): void
    {
        $this->service()->executerCycle(new CyclePrechargementSofMessage('2022-03-01', '2022-03-15', CyclePrechargementSofMessage::CONNEXION));

        $cibles = array_column($this->messages(PrechargerLectureOracleMessage::class), 'cible');
        self::assertSame([], array_intersect(PrechargeurTraitementsMois::CIBLES, $cibles));
    }

    public function testUnePeriodeValideeNePrechargeQueLesLecturesOracle(): void
    {
        $this->statut = StatutPeriode::VALIDEE;

        $this->service()->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));

        self::assertSame([], $this->messages(SynchroniserPageSofMessage::class));
        self::assertCount(\count(PrechargeurLecturesOracle::CIBLES), $this->messages(PrechargerLectureOracleMessage::class));
    }

    public function testUneConnexionPendantUneChaineVivanteNEnDemarrePasUneAutre(): void
    {
        $service = $this->service();
        $service->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));
        $service->executerCycle(new CyclePrechargementSofMessage('2022-02-01', '2022-02-28', CyclePrechargementSofMessage::CONNEXION));

        self::assertCount(1, $this->cyclesDifferes());
    }

    public function testLeCycleDifferePoursuitLaChaineSansRenvoyerCeQuiEstEnFile(): void
    {
        $service = $this->service();
        $service->surConnexion(7);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);
        $differe = $this->cyclesDifferes()[0]->getMessage();
        $this->envois = [];

        $this->horloge->sleep(1800);
        $resultat = $service->executerCycle($differe);

        // Les pages du premier cycle n'ont pas encore été traitées (toujours en file) : rien n'est renvoyé.
        self::assertSame(0, $resultat['envoyes']);
        self::assertCount(1, $this->cyclesDifferes(), 'La chaîne doit se reprogrammer.');
        self::assertSame($differe->chaineId, $this->cyclesDifferes()[0]->getMessage()->chaineId);
    }

    public function testLeCycleAutomatiqueRelanceToutCeQuiEstTermineMemeRecemment(): void
    {
        $service = $this->service();
        $service->surConnexion(7);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);
        $differe = $this->cyclesDifferes()[0]->getMessage();
        $envoyes = \count(OrdrePrechargement::UNITES);

        // Tout se termine 5 min avant le cycle suivant (par exemple après un changement de plage).
        $this->horloge->sleep(1500);
        foreach (OrdrePrechargement::UNITES as ['type' => $type, 'code' => $code]) {
            $this->etat()->terminerUnite(EtatPrechargement::cleUnite($type, $code, self::DEBUT, self::FIN), ['statut' => 'a_jour', 'le' => $this->horloge->now()->getTimestamp()]);
        }
        $this->envois = [];
        $this->horloge->sleep(300);

        self::assertSame($envoyes, $service->executerCycle($differe)['envoyes'], 'Toutes les 30 min, tout repart.');

        // Une connexion, elle, garde ce qui vient d'être chargé.
        foreach (OrdrePrechargement::UNITES as ['type' => $type, 'code' => $code]) {
            $this->etat()->terminerUnite(EtatPrechargement::cleUnite($type, $code, self::DEBUT, self::FIN), ['statut' => 'a_jour', 'le' => $this->horloge->now()->getTimestamp()]);
        }
        self::assertSame(0, $service->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION))['envoyes']);
    }

    public function testUnMessageDUneAncienneChaineEstIgnore(): void
    {
        $service = $this->service();
        $service->executerCycle(new CyclePrechargementSofMessage(self::DEBUT, self::FIN, CyclePrechargementSofMessage::CONNEXION));
        $this->envois = [];

        $resultat = $service->executerCycle(new CyclePrechargementSofMessage(null, null, CyclePrechargementSofMessage::CYCLE, 'ancienne'));

        self::assertSame('ignore', $resultat['statut']);
        self::assertSame([], $this->envois);
    }

    public function testUneNouvellePlageEstPrechargeeUneSeuleFois(): void
    {
        $service = $this->service();

        $service->noterPlage(7, '2022-02-01', '2022-02-28');
        $service->noterPlage(7, '2022-02-01', '2022-02-28');

        $cycles = $this->messages(CyclePrechargementSofMessage::class);
        self::assertCount(1, $cycles);
        self::assertSame(CyclePrechargementSofMessage::NOUVELLE_PLAGE, $cycles[0]->declencheur);
        self::assertSame('2022-02-01', $cycles[0]->debut);
    }

    public function testLaPlageChoisiePasseParLaFilePrioritaireEtLeCycleAutomatiqueNon(): void
    {
        $service = $this->service();
        $service->noterPlage(7, self::DEBUT, self::FIN);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);

        foreach ($this->envois as $envoi) {
            $prioritaire = $envoi->last(TransportNamesStamp::class)?->getTransportNames() === [PrechargementSofService::FILE_PRIORITAIRE];
            self::assertSame($envoi->last(DelayStamp::class) === null, $prioritaire, $envoi->getMessage()::class);
        }
    }

    public function testRevenirSurUnMoisRepriseCeQuiAEteSaute(): void
    {
        $service = $this->service();
        $service->noterPlage(7, self::DEBUT, self::FIN);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);
        // Déconnexion pendant le chargement : tout est sauté.
        $this->sessionsActives = 0;
        foreach ($this->messages(SynchroniserPageSofMessage::class) as $m) {
            $service->synchroniserPage($m);
        }
        $this->sessionsActives = 1;
        $service->noterPlage(7, '2022-02-01', '2022-02-28');
        $this->horloge->sleep(120);
        $this->envois = [];

        $service->noterPlage(7, self::DEBUT, self::FIN);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);

        self::assertCount(\count(SofPageOracleCatalogue::tous()), $this->messages(SynchroniserPageSofMessage::class));
    }

    public function testChangerEncoreDeMoisRenvoieLAncienDansLaFileNormale(): void
    {
        $service = $this->service();
        $service->noterPlage(7, self::DEBUT, self::FIN);
        $service->executerCycle($this->messages(CyclePrechargementSofMessage::class)[0]);
        $enAttente = $this->messages(SynchroniserPageSofMessage::class)[0];
        $service->noterPlage(7, '2022-02-01', '2022-02-28');
        $this->envois = [];

        $service->synchroniserPage($enAttente);

        self::assertCount(1, $this->envois);
        self::assertNull($this->envois[0]->last(TransportNamesStamp::class));
        self::assertSame($enAttente->pageCode, $this->envois[0]->getMessage()->pageCode);
        self::assertNull($this->envois[0]->getMessage()->utilisateurId);
    }

    public function testLaConnexionPrechargeLaDernierePlageDeLUtilisateur(): void
    {
        $service = $this->service();
        $service->noterPlage(7, '2022-02-01', '2022-02-28');
        $this->envois = [];

        $service->surConnexion(7);

        $cycles = $this->messages(CyclePrechargementSofMessage::class);
        self::assertCount(1, $cycles);
        self::assertSame(CyclePrechargementSofMessage::CONNEXION, $cycles[0]->declencheur);
        self::assertSame(['2022-02-01', '2022-02-28'], [$cycles[0]->debut, $cycles[0]->fin]);
    }

    public function testSansHistoriqueLaConnexionPrechargeLaPeriodeEnCours(): void
    {
        $this->service()->surConnexion(8);

        $cycle = $this->messages(CyclePrechargementSofMessage::class)[0];
        self::assertSame(['2022-03-01', '2022-03-31'], [$cycle->debut, $cycle->fin]);
    }

    public function testLeListenerNeReagitQuALaConnexionDUnUtilisateurSof(): void
    {
        $autorisations = $this->createMock(AccessDecisionManagerInterface::class);
        $autorisations->method('decide')->willReturn(true);
        $listener = new PrechargementConnexionListener($this->service(), $autorisations, new NullLogger());

        // Le pare-feu JWT émet LoginSuccessEvent à chaque requête : ignoré.
        $listener($this->evenementConnexion('api'));
        self::assertSame([], $this->envois);

        $listener($this->evenementConnexion('gsr_login'));
        self::assertCount(1, $this->messages(CyclePrechargementSofMessage::class));
    }

    private function evenementConnexion(string $pareFeu): LoginSuccessEvent
    {
        $utilisateur = (new \ReflectionClass(Utilisateur::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(Utilisateur::class, 'id'))->setValue($utilisateur, 7);
        $jeton = new UsernamePasswordToken($utilisateur, $pareFeu, ['ROLE_AGENT_SOF']);

        return new LoginSuccessEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('999072B', static fn () => $utilisateur)),
            $jeton,
            new Request(),
            null,
            $pareFeu,
        );
    }

    private function periode(): Periode
    {
        $periode = new Periode(new Exercice(2022), 3, $this->statut);
        (new \ReflectionProperty(Periode::class, 'id'))->setValue($periode, 4);

        return $periode;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return list<T>
     */
    private function messages(string $classe): array
    {
        return array_values(array_filter(
            array_map(static fn (Envelope $e): object => $e->getMessage(), $this->envois),
            static fn (object $m): bool => $m instanceof $classe,
        ));
    }

    /**
     * @return list<Envelope>
     */
    private function cyclesDifferes(): array
    {
        return array_values(array_filter(
            $this->envois,
            static fn (Envelope $e): bool => $e->getMessage() instanceof CyclePrechargementSofMessage && $e->last(DelayStamp::class) !== null,
        ));
    }

    private function etat(): EtatPrechargement
    {
        return new EtatPrechargement($this->poolEtat, new LockFactory($this->verrous));
    }

    private function service(): PrechargementSofService
    {
        $sansConstructeur = static fn (string $classe): object => (new \ReflectionClass($classe))->newInstanceWithoutConstructor();
        $config = new AppConfig('/projet', 'test', 'http://localhost', '.*');
        $bus = $this->createMock(MessageBusInterface::class);
        $bus->method('dispatch')->willReturnCallback(function (object $message, array $stamps = []): Envelope {
            $envelope = Envelope::wrap($message, $stamps);
            $this->envois[] = $envelope;

            return $envelope;
        });
        $periodeService = $this->createStub(PeriodeService::class);
        $periodeService->method('periodeCourante')->willReturn(['periode_id' => 4]);

        return new PrechargementSofService(
            $config,
            $this->etat(),
            $bus,
            $this->sessions,
            $this->periodes,
            $periodeService,
            $sansConstructeur(SynchronisationAutomatiquePageService::class),
            $sansConstructeur(PrechargeurLecturesOracle::class),
            $sansConstructeur(PrechargeurTraitementsMois::class),
            new AnnulationChargements($this->poolEtat),
            $this->createStub(PageActualisationRepository::class),
            new SofOracleLignesCache(new TagAwareAdapter(new ArrayAdapter()), new LockFactory($this->verrous), $config, $this->horloge, new NullLogger()),
            new LockFactory($this->verrous),
            $this->horloge,
            new NullLogger(),
        );
    }
}
