<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Enum\SectionRecette;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueRecetteRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielBudgetaireService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ArbreRubriquesCalcul;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Déplacement et réordonnancement de la nomenclature (PUT …/{code}/deplacer, …/reordonner),
 * dans une transaction annulée à la fin.
 */
final class ReferentielDeplacementTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private ReferentielBudgetaireService $service;
    private RubriqueRecetteRepository $repository;
    private string $s;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->em->beginTransaction();
        $this->service = self::getContainer()->get(ReferentielBudgetaireService::class);
        $this->repository = self::getContainer()->get(RubriqueRecetteRepository::class);
        $this->s = strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));

        // R ─┬─ A ── A1      S
        //    └─ B
        $r = new RubriqueRecette('R'.$this->s, 'Racine R', SectionRecette::PETROLE, null, true, 9001);
        $a = new RubriqueRecette('A'.$this->s, 'A', SectionRecette::PETROLE, $r, false, 9002);
        $a1 = new RubriqueRecette('Z'.$this->s, 'A1', SectionRecette::PETROLE, $a, false, 9003);
        $b = new RubriqueRecette('B'.$this->s, 'B', SectionRecette::PETROLE, $r, false, 9004);
        $s = new RubriqueRecette('S'.$this->s, 'Racine S', SectionRecette::EMPRUNT, null, true, 9005);
        foreach ([$r, $a, $a1, $b, $s] as $rubrique) {
            $this->em->persist($rubrique);
        }
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        $this->em->close();
        parent::tearDown();
    }

    public function testDeplacerSousUneAutreRacineRecalculeLeNiveauDuSousArbre(): void
    {
        $retour = $this->service->deplacerRubriqueRecette('A'.$this->s, 'S'.$this->s, 0);

        self::assertSame('S'.$this->s, $retour['parent_code']);
        self::assertSame(2, $retour['niveau']);

        $this->em->clear();
        $a1 = $this->repository->findByCode('Z'.$this->s);
        self::assertInstanceOf(RubriqueRecette::class, $a1);
        self::assertSame(3, $a1->getNiveau(), 'La sous-rubrique suit son parent.');
        self::assertSame('A'.$this->s, $a1->getParent()?->getCode());
        self::assertSame(SectionRecette::PETROLE, $a1->getParent()?->getSection(), 'La section ne change pas.');
        $this->assertOrdreGlobalCoherent();
    }

    public function testPlacerUneRubriqueSousSaPropreSousRubriqueEstRefuse(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('sous-rubriques');

        $this->service->deplacerRubriqueRecette('R'.$this->s, 'Z'.$this->s, 0);
    }

    public function testRemonterALaRacine(): void
    {
        $retour = $this->service->deplacerRubriqueRecette('Z'.$this->s, null, 0);

        self::assertNull($retour['parent_code']);
        self::assertSame(1, $retour['niveau']);
        self::assertTrue($retour['est_racine']);
        $this->assertOrdreGlobalCoherent();
    }

    public function testReordonnerLesFreresGardeLOrdreGlobalDeLArbre(): void
    {
        $retour = $this->service->reordonnerRubriquesRecettes('R'.$this->s, ['B'.$this->s, 'A'.$this->s]);

        self::assertSame(['B'.$this->s, 'A'.$this->s], array_column($retour, 'code'));
        self::assertLessThan($retour[1]['ordre'], $retour[0]['ordre']);
        $this->assertOrdreGlobalCoherent();
    }

    public function testUneCreationOuUnOrdreSaisiGardentLOrdreGlobalDeLArbre(): void
    {
        $creee = $this->service->creerRubriqueRecette([
            'code' => 'N'.$this->s,
            'libelle' => 'Nouvelle',
            'parent_code' => 'A'.$this->s,
        ]);
        self::assertSame(3, $creee['niveau']);
        $this->assertOrdreGlobalCoherent();

        // Ordre saisi à la main : il range la rubrique parmi ses frères (B avant A).
        $this->service->enregistrerRubriqueRecette('B'.$this->s, ['ordre' => 0]);
        $this->assertOrdreGlobalCoherent();
        $b = $this->repository->findByCode('B'.$this->s);
        $a = $this->repository->findByCode('A'.$this->s);
        self::assertLessThan($a?->getOrdre(), $b?->getOrdre());
    }

    /** Liste à plat triée par ordre = parcours en profondeur de l'arbre, niveaux justes. */
    private function assertOrdreGlobalCoherent(): void
    {
        $this->em->clear();
        $rubriques = $this->repository->listerAPlat();
        $plan = ArbreRubriquesCalcul::numeroter(array_map(
            static fn (RubriqueRecette $r): array => ['code' => $r->getCode(), 'parent' => $r->getParent()?->getCode()],
            $rubriques,
        ));
        foreach ($rubriques as $r) {
            self::assertSame($plan[$r->getCode()]['ordre'], $r->getOrdre(), 'ordre de '.$r->getCode());
            self::assertSame($plan[$r->getCode()]['niveau'], $r->getNiveau(), 'niveau de '.$r->getCode());
        }
    }
}
