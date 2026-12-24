<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesService;
use App\Module\ServiceOperationsFinancieres\Execution\Support\EtatChaineExecution;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Exécution des dépenses et chaînes non calculées (avances, crédits délégués) : le bloc dit quels
 * mois manquent, avec le lien vers Traitement du mois, au lieu d'afficher 0 sans rien dire.
 */
final class EtatChaineExecutionTest extends KernelTestCase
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

    public function testEtatEtControleDUneChaine(): void
    {
        self::assertSame([2, 3], EtatChaineExecution::moisNonCalcules([1], 3));
        self::assertSame([], EtatChaineExecution::moisNonCalcules([1, 2, 3, 4], 3));

        $calculee = EtatChaineExecution::etat('cdel', 'Crédits délégués', '/sof/depenses/credits-delegues/traitement', [], 2025);
        self::assertTrue($calculee['calcule']);
        self::assertNull($calculee['message']);
        self::assertNull(EtatChaineExecution::controle($calculee));

        $incomplete = EtatChaineExecution::etat('avances', 'Avances au budget', '/sof/depenses/avances/traitement', [3, 2, 3], 2025);
        self::assertFalse($incomplete['calcule']);
        self::assertSame([2, 3], $incomplete['mois_non_calcules']);
        self::assertSame('Avances au budget : chaîne non calculée pour février et mars 2025. Le bloc ne compte pas ces mois.', $incomplete['message']);
        $controle = EtatChaineExecution::controle($incomplete);
        self::assertNotNull($controle);
        self::assertSame(['CHAINE_NON_CALCULEE', 'AVERTISSEMENT'], [$controle['code'], $controle['niveau']]);
        self::assertSame(['chaine' => 'avances', 'lien' => '/sof/depenses/avances/traitement'], $controle['detail']);
    }

    public function testLesBlocsDUnExerciceSansChaineCalculeeLeDisent(): void
    {
        $service = self::getContainer()->get(ExecutionDepensesService::class);
        $blocs = (new \ReflectionMethod($service, 'construireBlocs'))->invoke($service, 2032, 3, null);

        foreach (['avances' => '/sof/depenses/avances/traitement', 'cdel' => '/sof/depenses/credits-delegues/traitement'] as $nom => $lien) {
            self::assertSame('0.00', $blocs[$nom]['ex'], $nom);
            self::assertFalse($blocs[$nom]['chaine']['calcule'], $nom);
            self::assertSame([1, 2, 3], $blocs[$nom]['chaine']['mois_non_calcules'], $nom);
            self::assertSame($lien, $blocs[$nom]['chaine']['lien'], $nom);
        }

        $resultat = (new \ReflectionMethod($service, 'avecEtatDesChaines'))->invoke(null, $blocs, ['controles' => []]);
        self::assertSame(['avances', 'cdel'], array_column($resultat['chaines'], 'cle'));
        self::assertSame(['CHAINE_NON_CALCULEE', 'CHAINE_NON_CALCULEE'], array_column($resultat['controles'], 'code'));
        self::assertStringContainsString('janvier, février et mars 2032', $resultat['controles'][1]['message']);
    }
}
