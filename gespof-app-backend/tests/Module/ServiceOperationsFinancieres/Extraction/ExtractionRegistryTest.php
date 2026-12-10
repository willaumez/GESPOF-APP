<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Extraction;

use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\CategorieExtraction;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\SourceExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use PHPUnit\Framework\TestCase;

final class ExtractionRegistryTest extends TestCase
{
    private ExtractionRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new ExtractionRegistry();
    }

    public function testCompte29Definitions(): void
    {
        self::assertCount(29, $this->registry->toutes());
    }

    public function testRepartitionParCategorie(): void
    {
        $counts = [
            CategorieExtraction::RECETTES->value => 0,
            CategorieExtraction::DEPENSES->value => 0,
            CategorieExtraction::AUTRES->value => 0,
        ];
        foreach ($this->registry->toutes() as $def) {
            ++$counts[$def->categorie->value];
        }

        self::assertSame(10, $counts[CategorieExtraction::RECETTES->value]);
        self::assertSame(11, $counts[CategorieExtraction::DEPENSES->value]);
        self::assertSame(8, $counts[CategorieExtraction::AUTRES->value]);
    }

    public function testCodesUniques(): void
    {
        $codes = array_map(static fn ($d) => $d->code, $this->registry->toutes());
        self::assertSame(count($codes), count(array_unique($codes)));
    }

    public function testGroupesPresentDansCategories(): void
    {
        $groupesConnus = [];
        foreach ($this->registry->categories() as $cat) {
            foreach ($cat['groupes'] as $g) {
                $groupesConnus[$g['id']] = true;
            }
        }
        foreach ($this->registry->toutes() as $def) {
            self::assertArrayHasKey(
                $def->groupe,
                $groupesConnus,
                sprintf('Groupe « %s » absent de categories() pour %s', $def->groupe, $def->code),
            );
        }
    }

    public function testOrdreExtractionExclutFichiers(): void
    {
        foreach ($this->registry->ordreExtraction() as $code) {
            $def = $this->registry->trouver($code);
            self::assertNotNull($def);
            self::assertNotSame(SourceExtraction::FICHIER, $def->source);
            self::assertTrue($def->disponible);
            self::assertFalse($def->depotExcelUniquement);
        }
    }

    public function testOrdreExtractionParCategorieRecettes(): void
    {
        $codes = $this->registry->ordreExtraction(CategorieExtraction::RECETTES);
        foreach ($codes as $code) {
            $def = $this->registry->trouver($code);
            self::assertSame(CategorieExtraction::RECETTES, $def?->categorie);
        }
        self::assertNotContains('dc-xrgv', $codes);
        self::assertContains('ig-douanes', $codes);
    }

    public function testPetroleComptesDepuisProvider(): void
    {
        $provider = $this->createMock(ComptesExtractionProvider::class);
        $provider->method('couplesPetrole')->willReturn([
            ['compte' => '4751-101', 'nature' => '2', 'libelle' => 'Profit Oil'],
            ['compte' => '1812-201', 'nature' => null, 'libelle' => 'Transfert'],
        ]);

        $registry = new ExtractionRegistry($provider);
        $def = $registry->trouver('ig-petrole-comptes');
        self::assertNotNull($def);
        self::assertSame('Recettes pétrolières par compte (1 couple)', $def->libelle);
        self::assertCount(1, $def->couplesCompteNature);
        self::assertSame('4751-101', $def->couplesCompteNature[0]['compte']);
        self::assertSame(2, $def->couplesCompteNature[0]['nature']);
    }
}
