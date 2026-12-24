<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageEditeurService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\ExempleCasFlechage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Effet d'une modification (brief §4.4) : rejouer des cas avec la table avant et après, sans
 * rien enregistrer ; testeur sur le brouillon.
 */
final class SimulationFlechageTest extends KernelTestCase
{
    private ?EntityManagerInterface $em = null;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function tearDown(): void
    {
        if ($this->em !== null && $this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
            $this->em->close();
        }
        parent::tearDown();
    }

    public function testLaRegle6131VersXFaitPasserExactementLaNature613100DeZAX(): void
    {
        $csv = LecteurCsvParametrable::depuisRacineProjet();
        $avant = $csv->compilerTable('REGLEMENTS');
        $apres = RegleFlechageEditeurService::avecRegle(
            $avant,
            ['TYPE' => '', 'TITRE' => '3', 'NAT4' => '6131', 'CODE' => 'X'],
            null,
        );

        // Cas générés : chaque titre, exercice et antérieur, une nature par début cité dans les
        // règles, plus des natures courantes.
        $natures = ['611205', '612100', '613100', '619000', '605100', '645100', '631000', '646000', '648000', '645400', '669000', '663000', '661103', '661500', '660000', '670000'];
        $changent = [];
        foreach (['EX', 'ANT'] as $type) {
            foreach (['1', '2', '3', '4', '5', '6'] as $titre) {
                foreach ($natures as $nature) {
                    $entrees = ['CATEG' => 'REG', 'TYPE' => $type, 'TITRE' => $titre, 'NAT' => $nature, 'MDR' => '120'];
                    $a = $avant->appliquer($entrees, VarianteRegle::COMPAT)->sorties['CODE'] ?? '';
                    $b = $apres->appliquer($entrees, VarianteRegle::COMPAT)->sorties['CODE'] ?? '';
                    if ($a !== $b) {
                        $changent[] = ExempleCasFlechage::texte('REGLEMENTS', $entrees).' : '.$a.' → '.$b;
                    }
                }
            }
        }

        self::assertSame(['exercice, titre 3, nature 613100 : Z → X'], $changent);
    }

    public function testSimulerAvantEnregistrementPuisEffetDuBrouillon(): void
    {
        self::markTestSkipped('Plus aucune table ne se modifie dans « Règles de fléchage » depuis le référentiel « Avances au budget » (ABCD, TITRE_AB, TITRE_AVANCES) : sort de l’éditeur à décider à l’étape D.');
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
        NomenclatureSrotJeuDeDonnees::creer($this->em);
        $editeur = self::getContainer()->get(RegleFlechageEditeurService::class);
        $editeur->annuler(null);
        $date = new \DateTimeImmutable('2025-06-30');

        $saisie = ['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '48', 'code' => 'AO'];

        // Aperçu seul, même avant le choix de la ligne SROT.
        $apercu = $editeur->simuler(['saisie' => ['code' => ''] + $saisie, 'effet' => false], $date);
        self::assertSame("Avances au budget de l'exercice, nature IG 48", $apercu['phrase']);
        self::assertStringContainsString('nature IG 31 ou 33', (string) $apercu['placee_avant']['phrase']);
        self::assertArrayNotHasKey('effet', $apercu);

        // Effet d'une saisie : aucun cas de test n'a la nature 48.
        $res = $editeur->simuler(['saisie' => $saisie], $date);
        self::assertSame('ABCD', $res['effet']['par_type'][0]['table']);
        self::assertGreaterThan(0, $res['effet']['par_type'][0]['cas_test']['total']);
        self::assertTrue($res['effet']['sans_effet']);
        // Rien d'écrit.
        self::assertNull($editeur->lister($date)['brouillon']);

        // Écran « Vérifier et publier » : effet de tout le brouillon contre la version en vigueur.
        $editeur->modifier('ABCD', '00110', ['code' => 'V'], $date, null);
        $verif = $editeur->simuler([], $date);
        $cas = $verif['effet']['par_type'][0]['cas_test'];
        self::assertSame('ABCD', $verif['effet']['par_type'][0]['table']);
        self::assertGreaterThan(0, $cas['changent']);
        foreach ($cas['exemples'] as $e) {
            self::assertStringContainsString('nature IG 51', $e['texte']);
            self::assertSame(['X', 'V'], [$e['avant'], $e['apres']]);
        }
        self::assertFalse($verif['effet']['sans_effet']);
    }

    public function testUneRegleDejaCouverteNAPasDEffet(): void
    {
        self::markTestSkipped('Plus aucune table ne se modifie dans « Règles de fléchage » depuis le référentiel « Avances au budget » (ABCD, TITRE_AB, TITRE_AVANCES) : sort de l’éditeur à décider à l’étape D.');
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
        NomenclatureSrotJeuDeDonnees::creer($this->em);
        $editeur = self::getContainer()->get(RegleFlechageEditeurService::class);
        $editeur->annuler(null);

        // « nature IG 54 → Z » est déjà couverte par la règle des natures 54, 55, 57… → Z.
        $res = $editeur->simuler(['saisie' => [
            'type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '54', 'code' => 'Z',
        ]], new \DateTimeImmutable('2025-06-30'));

        self::assertSame(0, $res['effet']['par_type'][0]['cas_test']['changent']);
        self::assertTrue($res['effet']['sans_effet']);
    }

    public function testLeTesteurPorteSurLeBrouillonSiDemande(): void
    {
        self::markTestSkipped('Plus aucune table ne se modifie dans « Règles de fléchage » depuis le référentiel « Avances au budget » (ABCD, TITRE_AB, TITRE_AVANCES) : sort de l’éditeur à décider à l’étape D.');
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->beginTransaction();
        NomenclatureSrotJeuDeDonnees::creer($this->em);
        $editeur = self::getContainer()->get(RegleFlechageEditeurService::class);
        $editeur->annuler(null);
        $editeur->modifier('ABCD', '00110', ['code' => 'V'], new \DateTimeImmutable('2025-06-30'), null);

        $service = self::getContainer()->get(RegleFlechageService::class);
        $test = ['domaine' => 'avance', 'entrees' => ['compte' => '4701-25', 'c_nop' => 'N', 'nature' => 51, 'annee' => 2025], 'date' => '2025-06-30'];

        self::assertSame('X', $service->tester($test)['code']);
        $brouillon = $service->tester($test + ['brouillon' => true]);
        self::assertSame('V', $brouillon['code']);
        self::assertSame(110, $brouillon['meta']['regle_code']);
    }
}
