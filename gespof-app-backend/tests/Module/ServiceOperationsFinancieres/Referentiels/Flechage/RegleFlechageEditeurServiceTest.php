<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\RegleFlechageBrouillonController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageEditeurService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\TablesFlechageLecteur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Éditeur guidé : écrit dans le brouillon des tables de décision, refuse une destination hors
 * nomenclature, liste les modifications en phrases, publie toutes les tables ensemble.
 */
final class RegleFlechageEditeurServiceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private RegleFlechageEditeurService $editeur;

    private \DateTimeImmutable $date;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
        NomenclatureSrotJeuDeDonnees::creer($this->em);
        // Brouillons laissés par d'autres essais : hors sujet ici.
        $this->editeur = self::getContainer()->get(RegleFlechageEditeurService::class);
        $this->editeur->annuler(null);
        $this->date = new \DateTimeImmutable('2025-06-30');
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        $this->em->close();
        parent::tearDown();
    }

    public function testLeChefSeulEcritLeBrouillon(): void
    {
        $classe = new \ReflectionClass(RegleFlechageBrouillonController::class);
        self::assertSame('ROLE_CHEF_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
    }

    public function testUneDestinationAbsenteDeLaNomenclatureEstRefusee(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage("n'existe pas dans la Nomenclature SROT");

        $this->editeur->ajouter(['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => 'ZZZ'], $this->date, null);
    }

    public function testUneLigneProvisoireOuUnRegroupementEstRefuse(): void
    {
        foreach (['DEP-G04' => 'code SROT définitif', 'G1' => 'code SROT définitif', 'J' => 'ligne de détail', 'DEP-G11' => "n'existe pas"] as $code => $message) {
            try {
                $this->editeur->ajouter(['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => $code], $this->date, null);
                self::fail($code.' accepté');
            } catch (DonneesInvalidesException $e) {
                self::assertStringContainsString($message, $e->getMessage(), $code);
            }
        }
    }

    public function testAjouterPlaceLaRegleDansLeBrouillonEtLaDecritEnPhrase(): void
    {
        $res = $this->editeur->ajouter([
            'type' => 'REGLEMENTS',
            'exercice' => 'exercice',
            'titre' => 3,
            'natures' => ['mode' => 'commencant', 'valeurs' => '6131'],
            'code' => 'X',
            'note' => 'Locations',
        ], $this->date, null);

        self::assertSame(
            "Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 6131",
            $res['regle']['phrase'],
        );
        self::assertSame('X', $res['regle']['code']);
        self::assertSame('Locations', $res['regle']['libelle_code']);
        self::assertStringContainsString('nature commençant par 611', (string) $res['placee_avant']['phrase']);
        self::assertSame(1, $res['etat']['brouillon']['modifications']);

        // En vigueur : inchangé tant que rien n'est publié.
        $tables = self::getContainer()->get(TablesFlechageLecteur::class);
        $vue = $tables->vue('REGLEMENTS', $this->date, false);
        self::assertNotNull($vue['brouillon']);
        self::assertSame(StatutVersionReferentiel::PUBLIEE, $vue['en_vigueur']?->getStatut());

        $liste = $this->editeur->lister($this->date)['brouillon'];
        self::assertSame(1, $liste['nombre']);
        self::assertSame(
            "Ajout : Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 6131 → X · Locations",
            $liste['modifications'][0]['phrase'],
        );
        self::assertSame('2025-07-01', $liste['date_effet_proposee']);

        // Une seconde règle identique est refusée.
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('existe déjà');
        $this->editeur->ajouter([
            'type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 3,
            'natures' => ['mode' => 'commencant', 'valeurs' => '6131'], 'code' => 'Y',
        ], $this->date, null);
    }

    public function testChangerDeLigneEtDeNotePuisRetirer(): void
    {
        $res = $this->editeur->modifier('ABCD', '00110', ['code' => 'AP', 'note' => 'Essai'], $this->date, null);
        self::assertSame('AP', $res['regle']['code']);
        self::assertSame('Essai', $res['regle']['note']);

        $brouillon = $this->brouillon('ABCD');
        $ligne = self::getContainer()->get(ReferentielLigneRepository::class)->findOneParCle($brouillon, '00110');
        self::assertSame('AP', $ligne?->getValeurs()['CODE']);
        self::assertSame('Essai', $ligne?->getMotif());

        $modifs = $this->editeur->lister($this->date)['brouillon']['modifications'];
        self::assertStringStartsWith('Changement : Avances au budget', $modifs[0]['phrase']);

        // Une règle publiée ne se retire pas.
        try {
            $this->editeur->retirer('ABCD', '00110', $this->date, null);
            self::fail('Règle publiée retirée');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('ajoutées', $e->getMessage());
        }

        // Une règle ajoutée se retire ; le brouillon revenu à l'identique est abandonné.
        $ajout = $this->editeur->ajouter(['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => 'AO'], $this->date, null);
        $this->editeur->modifier('ABCD', '00110', ['code' => 'X', 'note' => ''], $this->date, null);
        $this->editeur->retirer('ABCD', (string) $ajout['regle']['cle'], $this->date, null);
        self::assertNull($this->editeur->lister($this->date)['brouillon']);
    }

    public function testLesCorrespondantsSeModifientDansLeurReferentiel(): void
    {
        foreach ([
            fn () => $this->editeur->ajouter(['type' => 'CORR_DEPENSES', 'categorie' => 'Fonds de Garantie', 'code' => 'AO'], $this->date, null),
            fn () => $this->editeur->simuler(['saisie' => ['type' => 'CORR_RECETTES', 'categorie' => 'X', 'code' => 'AAA']], $this->date),
            fn () => $this->editeur->modifier('CORR_DEPENSES', '00130', ['code' => 'AP'], $this->date, null),
        ] as $action) {
            try {
                $action();
                self::fail('Règle de correspondant acceptée');
            } catch (DonneesInvalidesException $e) {
                self::assertStringContainsString('Référentiels › Correspondants', $e->getMessage());
            }
        }
    }

    public function testCreditsDelegues_SeuleLaLigneSrotChange(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('deux règles fixes');

        $this->editeur->ajouter(['type' => 'CDEL_CODE', 'code' => 'AI'], $this->date, null);
    }

    public function testLaPublicationEstAtomiqueSurPlusieursTables(): void
    {
        $this->editeur->ajouter(['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => 'AO'], $this->date, null);
        $avances = $this->brouillon('ABCD');
        $idAvances = $avances->getId();

        // Seconde « table » invalide (une version déjà publiée) : rien n'est publié.
        $publiee = self::getContainer()->get(ReferentielVersionRepository::class)
            ->dernierePubliee(self::getContainer()->get(ReferentielRepository::class)->findOneByCode('CDEL_CODE'));
        self::assertNotNull($publiee);
        try {
            self::getContainer()->get(ReferentielVersionService::class)->publierEnsemble(
                [$avances, $publiee],
                new \DateTimeImmutable('2025-07-01'),
                null,
                'Essai',
            );
            self::fail('Publication acceptée');
        } catch (DonneesInvalidesException) {
        }

        $relu = $this->em->find(ReferentielVersion::class, $idAvances);
        self::assertSame(StatutVersionReferentiel::BROUILLON, $relu?->getStatut());

        // Publication réelle : tous les brouillons ensemble, même date d'effet.
        $this->editeur->modifier('REGLEMENTS', '00370', ['code' => 'Y'], $this->date, null);
        $res = $this->editeur->publier('2025-07-01', 'Nature 48 rangée en AO', null);
        self::assertSame('2025-07-01', $res['date_effet']);
        self::assertEqualsCanonicalizing(['ABCD', 'REGLEMENTS'], array_column($res['publie'], 'table'));
        self::assertNull($this->editeur->lister($this->date)['brouillon']);

        $tables = self::getContainer()->get(TablesFlechageLecteur::class);
        $vue = $tables->vue('ABCD', new \DateTimeImmutable('2025-07-01'), false);
        self::assertSame('2025-07-01', $vue['en_vigueur']?->getDateEffet()->format('Y-m-d'));
        $priorites = array_map(static fn ($r): int => $r->priorite, $vue['table']->regles);
        foreach ($priorites as $p) {
            self::assertSame(0, $p % 10, 'Renumérotée de 10 en 10 à la publication');
        }
    }

    public function testPublierExigeUnMotifEtUneDate(): void
    {
        $this->editeur->ajouter(['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => 'AO'], $this->date, null);

        try {
            $this->editeur->publier('2025-07-01', '  ', null);
            self::fail('Sans motif');
        } catch (DonneesInvalidesException $e) {
            self::assertStringContainsString('motif', $e->getMessage());
        }
        $this->expectException(DonneesInvalidesException::class);
        $this->editeur->publier('01/07/2025', 'Motif', null);
    }

    private function brouillon(string $code): ReferentielVersion
    {
        $b = self::getContainer()->get(TablesFlechageLecteur::class)->brouillons()[$code] ?? null;
        self::assertInstanceOf(ReferentielVersion::class, $b);

        return $b;
    }
}
