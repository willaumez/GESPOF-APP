<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Tables CDEL_EXERCICE et CDEL_CODE (transaction annulée) : le moteur les construit à partir du
 * référentiel « Crédits délégués », plus à partir de leurs versions paramétrables. Supprimer ces
 * versions ne change rien ; modifier le référentiel change le résultat.
 */
final class TablesCreditsDeleguesTest extends KernelTestCase
{
    private Connection $connexion;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLeMoteurNeLitPlusLesVersionsParametrables(): void
    {
        $avant = $this->resultats();
        self::assertSame(
            ['courant' => ['AI', null], 'arriéré' => ['D1', null], 'n° non conforme' => ['D1', null], 'opération d’ordre' => ['NONE', 'Opération d’ordre']],
            $avant,
        );

        $supprimees = $this->connexion->executeStatement(
            "DELETE FROM sof_referentiel_version WHERE referentiel_id IN (SELECT id FROM sof_referentiel WHERE code IN ('CDEL_EXERCICE', 'CDEL_CODE'))",
        );
        self::assertGreaterThan(0, $supprimees, 'Les versions paramétrables existent en base.');
        $this->viderCaches();

        self::assertSame($avant, $this->resultats());
    }

    public function testLeReferentielDecide(): void
    {
        $this->connexion->executeStatement("UPDATE sof_cdel_regle_ligne SET code_srot = 'AJ' WHERE exercice = 'COURANT'");
        $this->viderCaches();

        self::assertSame('AJ', $this->resultats()['courant'][0]);
    }

    /**
     * @return array<string, array{0: string, 1: ?string}> cas → code et motif
     */
    private function resultats(): array
    {
        $flechage = self::getContainer()->get(FlechageDeterministeService::class);
        $date = new \DateTimeImmutable('2025-06-15');
        $cas = [
            'courant' => ['c_ref1' => '2529000019', 'c_nop' => 'B'],
            'arriéré' => ['c_ref1' => '2430640027', 'c_nop' => 'N'],
            'n° non conforme' => ['c_ref1' => '330400092', 'c_nop' => 'B'],
            'opération d’ordre' => ['c_ref1' => '2529000019', 'c_nop' => 'R'],
        ];
        $out = [];
        foreach ($cas as $nom => $entrees) {
            $res = $flechage->flecher(DomaineFlechage::CREDIT_DELEGUE, $entrees + ['c_ref2' => '0049  Nat:631301', 'prefixe_ad' => 25], $date);
            $out[$nom] = [(string) $res['code'], $res['motif'] ?? null];
        }

        return $out;
    }

    private function viderCaches(): void
    {
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        self::getContainer()->get(FlechageDeterministeService::class)->reset();
    }
}
