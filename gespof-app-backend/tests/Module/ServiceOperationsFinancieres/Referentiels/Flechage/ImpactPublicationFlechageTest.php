<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageSnapshot;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneFlechee;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ImpactFlechageLecteur;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Publication d'une version de règles (P7) : pages invalidées à partir de la date d'effet,
 * périodes non clôturées fléchées avec l'ancienne version listées pour « Recalculer ».
 * Transaction annulée à la fin.
 */
final class ImpactPublicationFlechageTest extends KernelTestCase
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

    public function testPublierInvalideLesPagesEtListeLesPeriodesARecalculer(): void
    {
        self::markTestSkipped('Plus aucune table ne se modifie dans « Règles de fléchage » depuis le référentiel « Avances au budget » (ABCD, TITRE_AB, TITRE_AVANCES) : sort de l’éditeur à décider à l’étape D.');
        $exercice = $this->em->getRepository(Exercice::class)->findOneBy(['annee' => 2025]) ?? new Exercice(2025, '0.00');
        $this->em->persist($exercice);
        $septembre = new Periode($exercice, 9);
        $octobre = new Periode($exercice, 10, StatutPeriode::VALIDEE);
        $this->em->persist($septembre);
        $this->em->persist($octobre);
        foreach ([$septembre, $octobre] as $periode) {
            $this->em->persist(new LigneFlechee('dep_auto_avances', 'test-'.$periode->getMois(), $periode, SensMontantCompte::DEPENSE, 'B', $periode->getMois(), '100.00', null, 'TITRE_AVANCES', 1, 210));
        }
        $avant = new PageSnapshot(SofPageOracleCatalogue::DEPENSES_AVANCES, new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-06-30'));
        $apres = new PageSnapshot(SofPageOracleCatalogue::DEPENSES_AVANCES, new \DateTimeImmutable('2025-01-01'), new \DateTimeImmutable('2025-09-30'));
        $this->em->persist($avant);
        $this->em->persist($apres);
        $this->em->flush();
        $idAvant = $avant->getId();
        $idApres = $apres->getId();

        $impact = self::getContainer()->get(ImpactFlechageLecteur::class);
        self::assertNotContains($septembre->getId(), $this->periodesImpactees($impact->impact('TITRE_AVANCES')), 'Avant publication : à jour.');

        // v2 (copie de v1) en vigueur au 1er juillet.
        $ref = self::getContainer()->get(ReferentielRepository::class)->findOneByCode('TITRE_AVANCES');
        self::assertNotNull($ref);
        $versions = self::getContainer()->get(ReferentielVersionService::class);
        $v2 = $versions->publier($versions->creerBrouillon($ref, new \DateTimeImmutable('2025-07-01')))->getNumero();
        $this->em->clear();

        // Pages : celle qui finit après la date d'effet est retirée, l'autre reste.
        self::assertNotNull($this->em->find(PageSnapshot::class, $idAvant));
        self::assertNull($this->em->find(PageSnapshot::class, $idApres));

        // Impact : septembre (ouvert) à recalculer, octobre (validé) jamais.
        $resultat = $impact->impact('TITRE_AVANCES');
        self::assertContains($septembre->getId(), $this->periodesImpactees($resultat));
        self::assertNotContains($octobre->getId(), $this->periodesImpactees($resultat));
        $sept = array_values(array_filter(
            $resultat['periodes'],
            static fn (array $p): bool => $p['periode']['id'] === $septembre->getId(),
        ))[0];
        self::assertSame(
            ['source_table' => 'dep_auto_avances', 'page' => 'avances', 'table' => 'TITRE_AVANCES', 'version_appliquee' => 1, 'version_en_vigueur' => $v2, 'lignes' => 1],
            $sept['pages'][0],
        );
    }

    public function testUneTableInconnueEstRefusee(): void
    {
        $this->expectExceptionMessage('Table de fléchage inconnue');
        self::getContainer()->get(ImpactFlechageLecteur::class)->impact('PAS_UNE_TABLE');
    }

    /**
     * @param array<string, mixed> $resultat
     *
     * @return list<int>
     */
    private function periodesImpactees(array $resultat): array
    {
        return array_map(static fn (array $p): int => (int) $p['periode']['id'], $resultat['periodes']);
    }
}
