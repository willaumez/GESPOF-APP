<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\RegleFlechageController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Controller\ReferentielParametrableController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageService;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * API de la page « Règles de fléchage » : onglets lus en base, testeur par domaine avec trace,
 * valeurs connues, contrôle d'accès.
 */
final class RegleFlechageServiceTest extends KernelTestCase
{
    private RegleFlechageService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->service = self::getContainer()->get(RegleFlechageService::class);
    }

    public function testDomainesParOngletAvecTablesColonnesVersionEtReglesTriees(): void
    {
        $vue = $this->service->domaines('2025-06-15', null);

        self::assertSame('2025-06-15', $vue['date']);
        self::assertContains($vue['variante']['variante'], ['COMPAT', 'CORRIGEE']);
        self::assertSame(['corr', 'av', 'ord', 'cd'], array_column($vue['domaines'], 'onglet'));

        $parOnglet = array_column($vue['domaines'], null, 'onglet');
        self::assertSame(['CORRESPONDANTS_RECETTES', 'CORRESPONDANTS_DEPENSES'], array_column($parOnglet['corr']['chaines'], 'code'));
        self::assertSame(['TITRE_AB', 'ABCD', 'REGLEMENTS', 'TITRE_AVANCES'], array_column($parOnglet['av']['tables'], 'code'));
        self::assertSame(['CDEL_EXERCICE', 'CDEL_CODE', 'TITRE_AB'], array_column($parOnglet['cd']['tables'], 'code'));
        self::assertTrue($parOnglet['cd']['chaines'][0]['etapes'][0]['avant_chaine']);
        self::assertSame('C_NAT < 100', $parOnglet['av']['chaines'][0]['etapes'][1]['condition']);

        $reglements = $parOnglet['ord']['tables'][0];
        self::assertSame('REGLEMENTS', $reglements['code']);
        self::assertNotNull($reglements['version_en_vigueur']);
        self::assertContains('NAT3', array_column($reglements['colonnes'], 'code'));
        $priorites = array_column($reglements['lignes'], 'priorite');
        $triees = $priorites;
        sort($triees);
        self::assertSame($triees, $priorites);
        self::assertArrayHasKey('depenses', $vue['libelles_codes']);
    }

    public function testLeTesteurExigeLeDomaine(): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage('domaine est obligatoire');

        $this->service->tester(['categorie' => 'Assurance Maladie CNAMGS']);
    }

    public function testLeTesteurRenvoieCodeVarianteEtTraceParEtape(): void
    {
        $res = $this->service->tester([
            'domaine' => 'corresp_depense',
            'entrees' => ['categorie' => 'Assurance Maladie CNAMGS', 'compte' => '4711-12'],
            'date' => '2025-06-15',
        ]);

        self::assertSame('AL', $res['code']);
        self::assertSame('2025-06-15', $res['date']);
        self::assertNotEmpty($res['trace']);
        self::assertSame('CORR_DEPENSES', $res['trace'][0]['table']);
        self::assertNull($res['trace'][0]['version'], 'Référentiel « Correspondants » : pas de version.');
        self::assertNotNull($res['trace'][0]['priorite']);

        $cd = $this->service->tester([
            'domaine' => 'credit_delegue',
            'entrees' => ['c_ref1' => '2501234567', 'c_ref2' => '611101', 'c_nop' => 'N', 'prefixe_ad' => 25],
            'date' => '2025-06-15',
        ]);
        self::assertSame('AI', $cd['code']);
        self::assertSame(['CDEL_EXERCICE', 'CDEL_CODE', 'TITRE_AB'], array_column($cd['trace'], 'table'));
        self::assertSame('courant', $cd['type_exercice']);
    }

    public function testLesEtapesIgnoreesFigurentDansLaTraceAvecLeurCondition(): void
    {
        $res = $this->service->tester([
            'domaine' => 'avance',
            'entrees' => ['compte' => '4701-25', 'c_nop' => 'N', 'nature' => 51, 'annee' => 2025],
            'date' => '2025-06-15',
        ]);

        $ignorees = array_values(array_filter($res['trace'], static fn (array $e): bool => !empty($e['ignoree'])));
        self::assertSame('REGLEMENTS', $ignorees[0]['table']);
        self::assertSame('C_NAT >= 100', $ignorees[0]['condition']);
        self::assertSame('X', $res['code']);
        self::assertSame(3, $res['titre_bud']);
    }

    public function testValeursConnuesDesRegles(): void
    {
        // Catégories citées par les règles en vigueur (la base de test n'a pas le schéma à jour
        // des mouvements de correspondants : le complément « dernier lot » n'est pas lu ici).
        $lecteur = self::getContainer()->get(RegleFlechageLecteur::class);
        $categories = $lecteur->valeursCitees(DomaineFlechage::CORRESP_DEPENSE, 'CATEGORIE', new \DateTimeImmutable('2025-06-15'));
        self::assertContains('Assurance Maladie CNAMGS', $categories);

        $duReferentiel = array_column($this->service->valeurs('C_IT', 'corresp_depense', '2025-06-15')['valeurs'], 'valeur');
        self::assertContains('4663-278', $duReferentiel);

        $res = $this->service->valeurs('CATEG', 'reglement', '2025-06-15');
        self::assertSame(['REG', 'TPG'], array_column($res['valeurs'], 'valeur'));
        self::assertTrue($res['valeurs'][0]['dans_regles']);
        self::assertFalse($res['valeurs'][0]['dans_lot']);
    }

    public function testUnAgentLitEtTesteSeulLeChefCreeEtPublieUnBrouillon(): void
    {
        $classe = new \ReflectionClass(RegleFlechageController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach ($classe->getMethods() as $m) {
            self::assertSame([], $m->getAttributes(IsGranted::class), $m->getName().' : lecture et test ouverts aux agents.');
        }

        $param = new \ReflectionClass(ReferentielParametrableController::class);
        foreach (['creerVersion', 'publier'] as $nom) {
            if (!$param->hasMethod($nom)) {
                continue;
            }
            $attr = $param->getMethod($nom)->getAttributes(IsGranted::class);
            self::assertSame('ROLE_CHEF_SOF', $attr[0]->newInstance()->attribute ?? null, $nom);
        }
    }
}
