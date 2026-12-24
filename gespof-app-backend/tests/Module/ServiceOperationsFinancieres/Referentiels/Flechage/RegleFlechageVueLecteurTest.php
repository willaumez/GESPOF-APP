<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Referentiels\Service\RegleFlechageVueLecteur;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Page « Règles de fléchage » simple : arbre de la nomenclature avec les règles par ligne,
 * règles par type d'opération, réglages avancés, phrases d'une version.
 */
final class RegleFlechageVueLecteurTest extends KernelTestCase
{
    private RegleFlechageVueLecteur $vue;

    private EntityManagerInterface $em;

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
        $this->vue = self::getContainer()->get(RegleFlechageVueLecteur::class);
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        parent::tearDown();
    }

    public function testArbreDesDepensesAvecLesReglesParLigne(): void
    {
        $arbre = $this->vue->arbre('D', new \DateTimeImmutable('2025-06-15'), false);

        self::assertSame('D', $arbre['sens']);
        // Aucune table ne se modifie plus ici (toutes tenues par un référentiel) : pas de version en vigueur.
        self::assertNull($arbre['etat']['version']);
        $lignes = [];
        $this->aplatir($arbre['noeuds'], $lignes);

        // « Locations » : règles des règlements (titre 3, nature 612) et des avances (nature IG 51).
        self::assertArrayHasKey('X', $lignes);
        self::assertSame('Locations', $lignes['X']['libelle']);
        self::assertTrue($lignes['X']['choisissable']);
        $types = array_column($lignes['X']['regles'], 'table');
        self::assertContains('REGLEMENTS', $types);
        self::assertContains('ABCD', $types);
        foreach ($lignes['X']['regles'] as $r) {
            self::assertFalse($r['exclusion']);
            self::assertSame('X', $r['code']);
        }

        // Regroupement non choisissable ; ligne provisoire « — » ; ligne « Dont » de détail ;
        // une ligne qui n'a que des lignes de détail reste une ligne.
        self::assertTrue($lignes['DEP-G11']['groupe']);
        self::assertFalse($lignes['DEP-G11']['choisissable']);
        self::assertTrue($lignes['DEP-G04']['provisoire']);
        self::assertFalse($lignes['DEP-G04']['choisissable']);
        self::assertTrue($lignes['G1']['provisoire']);
        self::assertTrue($lignes['J']['detail']);
        self::assertFalse($lignes['I']['groupe']);
        self::assertTrue($lignes['I']['choisissable']);
        self::assertArrayNotHasKey('DEP-G19', $lignes);
        self::assertSame(['Depenses Sur Exercice', 'C. Biens et services'], $lignes['X']['chemin']);
    }

    public function testArbreDesRecettesLimiteAuxLignesFlechees(): void
    {
        $arbre = $this->vue->arbre('R', new \DateTimeImmutable('2025-06-15'), false);

        self::assertNotNull($arbre['note']);
        $lignes = [];
        $this->aplatir($arbre['noeuds'], $lignes);
        self::assertArrayHasKey('AAA', $lignes);
        self::assertNotEmpty($lignes['AAA']['regles']);
    }

    public function testParTypeExclusionsPuisReglesNumerotees(): void
    {
        $vue = $this->vue->parType('D', new \DateTimeImmutable('2025-06-15'), false);

        self::assertSame(['REGLEMENTS', 'ABCD', 'CDEL_CODE', 'CORR_DEPENSES'], array_column($vue['types'], 'type'));
        $reglements = $vue['types'][0];
        self::assertNotEmpty($reglements['exclusions']);
        foreach ($reglements['exclusions'] as $e) {
            self::assertTrue($e['exclusion']);
            self::assertNotSame('', (string) $e['raison']);
        }
        self::assertSame(range(1, \count($reglements['regles'])), array_column($reglements['regles'], 'ordre'));
        // Variante active seulement : 340 (COMPAT) ou 341 (CORRIGEE), pas les deux.
        $priorites = array_column($reglements['regles'], 'priorite');
        self::assertFalse(\in_array(340, $priorites, true) && \in_array(341, $priorites, true));

        self::assertNotNull($vue['reglages']);
        self::assertSame(['TITRE_AB', 'TITRE_AVANCES', 'CDEL_EXERCICE'], array_column($vue['reglages']['tables'], 'table'));
        self::assertCount(6, $vue['titres']);

        $recettes = $this->vue->parType('R', new \DateTimeImmutable('2025-06-15'), false);
        self::assertSame(['CORR_RECETTES'], array_column($recettes['types'], 'type'));
        self::assertNull($recettes['reglages']);
    }

    public function testPhrasesDUneVersion(): void
    {
        $phrases = $this->vue->phrases('cdel_code', null, new \DateTimeImmutable('2025-06-15'));

        self::assertSame('CDEL_CODE', $phrases['table']);
        self::assertSame('Crédits délégués', $phrases['libelle']);
        self::assertSame(
            ["Crédits délégués qui sont des opérations d'ordre (ni N ni B)", "Crédits délégués d'un exercice antérieur", "Crédits délégués de l'exercice (n° d'AD de l'année)"],
            array_column($phrases['regles'], 'phrase'),
        );
    }

    /**
     * @param list<array<string, mixed>>          $noeuds
     * @param array<string, array<string, mixed>> $out
     */
    private function aplatir(array $noeuds, array &$out): void
    {
        foreach ($noeuds as $n) {
            $out[(string) $n['code']] = $n;
            $this->aplatir($n['enfants'], $out);
        }
    }
}
