<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Import;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Support\EcritureLotParPaquets;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Écriture d'un lot par paquets : un import qui échoue à mi-chemin, après plusieurs paquets déjà
 * insérés, laisse l'ancien lot actif et n'écrit rien. Transaction annulée à la fin.
 */
final class EcritureLotParPaquetsTest extends KernelTestCase
{
    private const SOURCE = 'ig-avances-4701';

    private EntityManagerInterface $em;
    private Connection $connexion;
    private EcritureLotParPaquets $ecriture;
    private Periode $periode;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connexion = $this->em->getConnection();
        $this->connexion->beginTransaction();
        $this->ecriture = self::getContainer()->get(EcritureLotParPaquets::class);

        $exercice = $this->em->getRepository(Exercice::class)->findOneBy(['annee' => 2032]) ?? new Exercice(2032, '0.00');
        $this->em->persist($exercice);
        $this->periode = $this->em->getRepository(Periode::class)->findOneBy(['exercice' => $exercice, 'mois' => 1]) ?? new Periode($exercice, 1);
        $this->em->persist($this->periode);
        $this->em->flush();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testUnImportInterrompuLaisseLAncienLotActif(): void
    {
        $ancien = $this->importer($this->lignes(3));
        $operationsAvant = $this->operations();

        try {
            // 2 500 lignes lues (un paquet de 2 000 déjà inséré), puis le fichier devient illisible.
            $this->importer($this->lignes(2500, echecApres: 2500));
            self::fail('L’import interrompu devait échouer.');
        } catch (\RuntimeException $e) {
            self::assertSame('Fichier illisible à la ligne 2501.', $e->getMessage());
        }
        $this->em->clear();

        self::assertSame([[$ancien['lot_id'], 'ACTIF', 3]], $this->lotsDeLaSource());
        self::assertSame($operationsAvant, $this->operations(), 'Aucune ligne du lot interrompu ne reste.');
    }

    public function testUnImportCompletRemplaceLAncienLot(): void
    {
        $ancien = $this->importer($this->lignes(3));
        $nouveau = $this->importer($this->lignes(2500));
        $this->em->clear();

        self::assertNotSame($ancien['lot_id'], $nouveau['lot_id']);
        self::assertSame([[$nouveau['lot_id'], 'ACTIF', 2500]], $this->lotsDeLaSource());
        self::assertSame(2500, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_ig_operation WHERE lot_id = :l', ['l' => $nouveau['lot_id']]));
    }

    /**
     * @param iterable<array<string, mixed>> $lignes
     *
     * @return array{lot_id: int, nb_lignes: int}
     */
    private function importer(iterable $lignes): array
    {
        $lot = new LotImport($this->periode, FormatImport::F1, ['source' => self::SOURCE]);

        return $this->ecriture->ecrire(
            $lot,
            self::SOURCE,
            $lignes,
            function (int $lotId, array $paquet): int {
                foreach ($paquet as $ligne) {
                    $this->connexion->insert('sof_ig_operation', ['lot_id' => $lotId, 'm_regl' => $ligne['montant']]);
                }

                return \count($paquet);
            },
            static fn (int $n): array => ['montant_total' => sprintf('%d.00', $n * 10)],
        );
    }

    /**
     * @return \Generator<int, array{montant: string}>
     */
    private function lignes(int $nombre, ?int $echecApres = null): \Generator
    {
        for ($i = 1; $i <= $nombre; ++$i) {
            yield $i => ['montant' => '10.00'];
        }
        if ($echecApres !== null) {
            throw new \RuntimeException(sprintf('Fichier illisible à la ligne %d.', $echecApres + 1));
        }
    }

    /**
     * @return list<array{0: int, 1: string, 2: int}>
     */
    private function lotsDeLaSource(): array
    {
        return array_map(
            static fn (array $l): array => [(int) $l['id'], (string) $l['statut'], (int) $l['nb_lignes']],
            $this->connexion->fetchAllAssociative(
                "SELECT id, statut, nb_lignes FROM sof_lot_import WHERE periode_id = :p AND parametres->>'source' = :s ORDER BY id",
                ['p' => $this->periode->getId(), 's' => self::SOURCE],
            ),
        );
    }

    private function operations(): int
    {
        return (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_ig_operation');
    }
}
