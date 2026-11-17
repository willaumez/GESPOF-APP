<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\CategoriePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RecettePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Enum\SectionRecette;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * ECARTS E-23 — RecettePetroliere concrète (unicité société × catégorie × date).
 */
final class ReferentielBudgetairePersistanceTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get('doctrine')->getManager();
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        $this->em->close();
        parent::tearDown();
    }

    public function testPersistanceRacineEtEnfantCalculeLeNiveau(): void
    {
        $suffixe = substr(bin2hex(random_bytes(3)), 0, 6);
        $codeRacine = 'R'.$suffixe;
        $codeEnfant = 'E'.$suffixe;

        $racine = new RubriqueRecette($codeRacine, 'Racine test', SectionRecette::PETROLE, null, true);
        $enfant = new RubriqueRecette($codeEnfant, 'Enfant test', SectionRecette::PETROLE, $racine);

        $this->em->persist($racine);
        $this->em->persist($enfant);
        $this->em->flush();
        $this->em->clear();

        $racineRelue = $this->em->find(RubriqueRecette::class, $codeRacine);
        $enfantRelu = $this->em->find(RubriqueRecette::class, $codeEnfant);

        self::assertInstanceOf(RubriqueRecette::class, $racineRelue);
        self::assertInstanceOf(RubriqueRecette::class, $enfantRelu);
        self::assertSame(1, $racineRelue->getNiveau());
        self::assertTrue($racineRelue->estRacine());
        self::assertSame(2, $enfantRelu->getNiveau());
        self::assertSame($codeRacine, $enfantRelu->getParent()?->getCode());
    }

    public function testInsertionDupliqueeRecettePetroliereEstRejetee(): void
    {
        $suffixe = substr(bin2hex(random_bytes(3)), 0, 6);
        $annee = 1900 + random_int(0, 99);
        $exercice = new Exercice($annee, '0.00');
        $societe = new SocietePetroliere('S'.$suffixe, 'Société '.$suffixe);
        $categorie = new CategoriePetroliere('Cat '.$suffixe);
        $date = new \DateTimeImmutable(sprintf('%04d-03-15', $annee));

        $this->em->persist($exercice);
        $this->em->persist($societe);
        $this->em->persist($categorie);
        $this->em->persist(new RecettePetroliere($exercice, $societe, $categorie, $date, '10.00'));
        $this->em->flush();

        $this->em->persist(new RecettePetroliere($exercice, $societe, $categorie, $date, '20.00'));

        try {
            $this->em->flush();
            self::fail('Une duplication (société, catégorie, date) aurait dû être rejetée.');
        } catch (UniqueConstraintViolationException) {
            $this->addToAssertionCount(1);
        }
    }
}
