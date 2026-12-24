<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\AnnulationChargements;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\Exception\TraitementDiffereIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\ProgressionTraitementDiffere;
use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\TraitementDiffereService;
use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use App\Shared\Entite\Utilisateur;
use App\Shared\Enum\RoleAcces;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\Repository\UtilisateurRepository;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

final class TraitementDiffereServiceTest extends TestCase
{
    private const CHEMIN = '/api/v1/sof/recettes-douanieres/extraction/lot?date_debut=2022-01-01&date_fin=2022-03-31';

    private ArrayAdapter $cache;
    private RouterInterface&MockObject $router;
    private MessageBusInterface&MockObject $bus;
    private HttpKernelInterface&MockObject $kernel;
    private TokenStorage $tokenStorage;
    private UtilisateurRepository&MockObject $utilisateurs;
    private Utilisateur $utilisateur;
    /** @var list<ExecuterTraitementDiffereMessage> */
    private array $messages = [];
    private InMemoryStore $verrous;
    private ProgressionTraitementDiffere $progression;
    /** Racine de projet temporaire : les fichiers déposés vont dans <racine>/var/sof/traitements-differes. */
    private string $racine;

    protected function setUp(): void
    {
        $this->cache = new ArrayAdapter();
        $this->verrous = new InMemoryStore();
        $this->progression = new ProgressionTraitementDiffere();
        $this->racine = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_td_'.bin2hex(random_bytes(4));
        $this->router = $this->createMock(RouterInterface::class);
        $this->router->method('getContext')->willReturn(new RequestContext());
        $this->bus = $this->createMock(MessageBusInterface::class);
        $this->bus->method('dispatch')->willReturnCallback(function (object $m): Envelope {
            $this->messages[] = $m;

            return new Envelope($m);
        });
        $this->kernel = $this->createMock(HttpKernelInterface::class);
        $this->tokenStorage = new TokenStorage();
        $this->utilisateurs = $this->createMock(UtilisateurRepository::class);

        $this->utilisateur = $this->utilisateur(7);
        $this->utilisateurs->method('find')->willReturnCallback(fn (int $id) => $id === 7 ? $this->utilisateur : null);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->racine.'/var/sof/traitements-differes/*') ?: [] as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    public function testUnImportDeFichierEstGardeRejoueAvecLeFichierPuisEfface(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_ig_avances_budget_importer_excel']);
        $this->kernel->expects(self::once())->method('handle')->willReturnCallback(function (Request $r): JsonResponse {
            self::assertSame('POST', $r->getMethod());
            self::assertSame('/api/v1/sof/imports/ig/avances/importer-excel', $r->getPathInfo());
            self::assertSame(['compte' => '4701-5', 'periode_id' => '14'], $r->request->all());
            $fichier = $r->files->get('fichier');
            self::assertInstanceOf(UploadedFile::class, $fichier);
            self::assertSame('COMPTA.xlsx', $fichier->getClientOriginalName());
            self::assertSame('contenu du classeur', file_get_contents($fichier->getPathname()));

            return new JsonResponse(['nombre' => 2]);
        });

        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'POST', '/api/v1/sof/imports/ig/avances/importer-excel', null, new Request(), ['compte' => '4701-5', 'periode_id' => '14'], $this->depot('contenu du classeur'));
        self::assertSame(TraitementDiffereService::EN_ATTENTE, $cree['etat']);
        self::assertCount(1, $this->fichiersGardes(), 'Fichier gardé sous var/ jusqu’au traitement.');
        self::assertArrayNotHasKey('fichier', $cree, 'Le chemin du fichier ne sort pas.');

        $service->executer($cree['id']);
        $fin = $service->statut($cree['id'], $this->utilisateur);

        self::assertSame(TraitementDiffereService::OK, $fin['etat']);
        self::assertSame(2, $fin['reponse']->nombre);
        self::assertSame([], $this->fichiersGardes(), 'Fichier effacé à la fin.');
    }

    public function testUnImportEnEchecEffaceAussiLeFichier(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_ig_avances_budget_importer_excel']);
        $this->kernel->method('handle')->willReturn(new JsonResponse(['message' => 'En-têtes introuvables'], 400));

        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'POST', '/api/v1/sof/imports/ig/avances/importer-excel', null, new Request(), [], $this->depot('x'));
        $service->executer($cree['id']);
        $fin = $service->statut($cree['id'], $this->utilisateur);

        self::assertSame([TraitementDiffereService::ERREUR, 400], [$fin['etat'], $fin['statut_http']]);
        self::assertSame('En-têtes introuvables', $fin['reponse']->message);
        self::assertSame([], $this->fichiersGardes());
    }

    public function testUnFichierSeDeposeEnPostSansCorps(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_ig_avances_budget_importer_excel']);

        $this->expectException(DonneesInvalidesException::class);
        $this->service()->creer($this->utilisateur, 'GET', '/api/v1/sof/imports/ig/avances/importer-excel', null, new Request(), [], $this->depot('x'));
    }

    public function testSansWorkerLAttenteLeDitAvantDEchouer(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        self::assertSame('En file d’attente (worker Messenger)…', $service->statut($cree['id'], $this->utilisateur)['message']);

        $this->modifier($cree['id'], ['cree_le' => (new \DateTimeImmutable('-15 seconds'))->format(\DateTimeInterface::ATOM)]);
        $attente = $service->statut($cree['id'], $this->utilisateur);
        self::assertSame(TraitementDiffereService::EN_ATTENTE, $attente['etat']);
        self::assertSame(TraitementDiffereService::MESSAGE_SANS_WORKER, $attente['message']);
    }

    public function testLAvancementDeLImportEstPublieDansLeMessage(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_ig_avances_budget_importer_excel']);
        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'POST', '/api/v1/sof/imports/ig/avances/importer-excel', null, new Request(), [], $this->depot('x'));
        $this->kernel->method('handle')->willReturnCallback(function () use ($cree): JsonResponse {
            // Pendant l'import : l'écriture du lot signale les lignes lues.
            $this->progression->lignesLues(4000, 8000);
            self::assertSame('Import en cours : 4 000 lignes lues (≈ 50 % du lot précédent)…', $this->service()->statut($cree['id'], $this->utilisateur)['message']);

            return new JsonResponse([]);
        });

        $service->executer($cree['id']);

        self::assertSame('Traitement terminé.', $service->statut($cree['id'], $this->utilisateur)['message']);
        $this->progression->lignesLues(10);
        self::assertSame('Traitement terminé.', $service->statut($cree['id'], $this->utilisateur)['message'], 'Hors traitement, rien n’est publié.');
        self::assertSame('Import en cours : 1 ligne lue…', ProgressionTraitementDiffere::message(1, null));
    }

    private function depot(string $contenu): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'sof_depot_');
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, 'COMPTA.xlsx', null, null, true);
    }

    /**
     * @return list<string>
     */
    private function fichiersGardes(): array
    {
        return glob($this->racine.'/var/sof/traitements-differes/*') ?: [];
    }

    public function testRefuseUneRouteNonAutorisee(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_periodes_lister']);

        $this->expectException(DonneesInvalidesException::class);
        $this->service()->creer($this->utilisateur, 'GET', '/api/v1/sof/referentiel/periodes', null, new Request());
    }

    public function testRefuseUnCheminHorsApiSof(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->service()->creer($this->utilisateur, 'GET', 'http://ailleurs/api/v1/sof/x', null, new Request());
    }

    public function testRejoueLAppelEtRestitueLaReponseAlIdentique(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $origine = new Request();
        $origine->headers->set('X-SOF-Periode', '2022-03');
        $origine->headers->set('X-SOF-Date-Debut', '2022-01-01');

        $corpsReponse = '{"comptes":[{"compte":"4711","operations":[],"meta":{}}],"total":"12.50","nombre":3}';
        $this->kernel->expects(self::once())->method('handle')->willReturnCallback(
            function (Request $r, int $type) use ($corpsReponse): JsonResponse {
                self::assertSame(HttpKernelInterface::SUB_REQUEST, $type);
                self::assertSame('/api/v1/sof/recettes-douanieres/extraction/lot', $r->getPathInfo());
                self::assertSame('2022-01-01', $r->query->get('date_debut'));
                self::assertSame('2022-03', $r->headers->get('X-SOF-Periode'));
                self::assertSame($this->utilisateur, $this->tokenStorage->getToken()?->getUser(), 'Rejoué au nom de l\'utilisateur.');

                return JsonResponse::fromJsonString($corpsReponse);
            },
        );

        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, $origine);
        self::assertSame(TraitementDiffereService::EN_ATTENTE, $cree['etat']);
        self::assertNull($cree['reponse']);
        self::assertCount(1, $this->messages);

        $service->executer($this->messages[0]->traitementId);
        $fin = $service->statut($cree['id'], $this->utilisateur);

        self::assertSame(TraitementDiffereService::OK, $fin['etat']);
        self::assertSame(200, $fin['statut_http']);
        self::assertJsonStringEqualsJsonString($corpsReponse, (string) json_encode($fin['reponse']));
        self::assertSame('{}', json_encode($fin['reponse']->comptes[0]->meta), 'Objet vide conservé (pas transformé en []).');
        self::assertNull($this->tokenStorage->getToken(), 'Jeton retiré après le rejeu.');
    }

    public function testUnMessageRelivreNestPasRejoue(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $this->kernel->expects(self::once())->method('handle')->willReturn(new JsonResponse([]));

        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        $service->executer($cree['id']);
        $service->executer($cree['id']);
    }

    public function testErreurHttpDuControleurRestituee(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $this->kernel->method('handle')->willReturn(new JsonResponse(['message' => 'Dates invalides'], 400));

        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        $service->executer($cree['id']);
        $fin = $service->statut($cree['id'], $this->utilisateur);

        self::assertSame(TraitementDiffereService::ERREUR, $fin['etat']);
        self::assertSame(400, $fin['statut_http']);
        self::assertSame('Dates invalides', $fin['reponse']->message);
    }

    public function testUnAutreUtilisateurNeVoitPasLeTraitement(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $cree = $this->service()->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());

        $this->expectException(TraitementDiffereIntrouvableException::class);
        $this->service()->statut($cree['id'], $this->utilisateur(8));
    }

    public function testSansWorkerLeTraitementEchoueExplicitement(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());

        $item = $this->cache->getItem('traitement_'.$cree['id']);
        $donnees = $item->get();
        $donnees['cree_le'] = (new \DateTimeImmutable('-2 minutes'))->format(\DateTimeInterface::ATOM);
        $this->cache->save($item->set($donnees));

        $fin = $service->statut($cree['id'], $this->utilisateur);
        self::assertSame(TraitementDiffereService::ERREUR, $fin['etat']);
        self::assertStringContainsString('worker Messenger', (string) $fin['message']);
    }

    public function testUnTraitementDontLeWorkerADisparuEstRemplaceAussitot(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $service = $this->service();
        $mort = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        // Pris par un worker, puis processus tué : état « en cours », mais plus de verrou.
        $this->modifier($mort['id'], ['etat' => TraitementDiffereService::EN_COURS, 'debut_le' => (new \DateTimeImmutable('-10 seconds'))->format(\DateTimeInterface::ATOM)]);

        $nouveau = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());

        self::assertNotSame($mort['id'], $nouveau['id']);
        self::assertSame(TraitementDiffereService::EN_ATTENTE, $nouveau['etat']);
        self::assertCount(2, $this->messages);
        self::assertSame(TraitementDiffereService::ERREUR, $service->statut($mort['id'], $this->utilisateur)['etat']);
    }

    public function testPendantLExecutionLeMemeAppelRejointLeTraitementEnCours(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $service = $this->service();
        $cree = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        $this->kernel->expects(self::once())->method('handle')->willReturnCallback(function () use ($cree): JsonResponse {
            // Requête web pendant le travail du worker.
            $web = $this->service();
            self::assertSame($cree['id'], $web->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request())['id']);
            self::assertSame(TraitementDiffereService::EN_COURS, $web->statut($cree['id'], $this->utilisateur)['etat']);

            return new JsonResponse([]);
        });

        $service->executer($cree['id']);

        self::assertSame(TraitementDiffereService::OK, $service->statut($cree['id'], $this->utilisateur)['etat']);
        self::assertCount(1, $this->messages);
    }

    public function testAttendreDerriereUnAutreTraitementNEstPasUnePanne(): void
    {
        $this->router->method('match')->willReturn(['_route' => 'sof_recettes_douanieres_extraction_lot']);
        $service = $this->service();
        $long = $service->creer($this->utilisateur, 'GET', self::CHEMIN, null, new Request());
        $attente = $service->creer($this->utilisateur, 'GET', self::CHEMIN.'&page=2', null, new Request());
        $this->modifier($attente['id'], ['cree_le' => (new \DateTimeImmutable('-3 minutes'))->format(\DateTimeInterface::ATOM)]);
        $this->kernel->method('handle')->willReturnCallback(function () use ($attente): JsonResponse {
            self::assertSame(TraitementDiffereService::EN_ATTENTE, $this->service()->statut($attente['id'], $this->utilisateur)['etat']);

            return new JsonResponse([]);
        });

        $service->executer($long['id']);

        self::assertSame(TraitementDiffereService::ERREUR, $service->statut($attente['id'], $this->utilisateur)['etat'], 'Workers libres et toujours pas pris.');
    }

    /** @param array<string, mixed> $valeurs */
    private function modifier(string $id, array $valeurs): void
    {
        $item = $this->cache->getItem('traitement_'.$id);
        $this->cache->save($item->set([...$item->get(), ...$valeurs]));
    }

    private function service(): TraitementDiffereService
    {
        return new TraitementDiffereService(
            $this->cache,
            $this->router,
            $this->bus,
            new LockFactory($this->verrous),
            $this->kernel,
            $this->tokenStorage,
            $this->utilisateurs,
            new NullLogger(),
            new AnnulationChargements($this->cache),
            $this->progression,
            $this->racine,
        );
    }

    private function utilisateur(int $id): Utilisateur
    {
        $u = (new Utilisateur())->setMatricule('M'.$id)->setEmail('m'.$id.'@gespof.local');
        $u->setRolesAcces([RoleAcces::CHEF_SOF]);
        $u->setActif(true);
        (new \ReflectionProperty(Utilisateur::class, 'id'))->setValue($u, $id);

        return $u;
    }
}
