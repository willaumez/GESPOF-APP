<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\CatalogueListesSof;
use PHPUnit\Framework\TestCase;

final class CatalogueListesSofTest extends TestCase
{
    public function testCatalogueCouvreLesReferentielsLot3(): void
    {
        $codes = array_map(static fn (array $d): string => $d['code'], CatalogueListesSof::tous());
        self::assertContains('PARAMETRES_EXERCICE', $codes);
        self::assertContains('NOMENCLATURE_RECETTES', $codes);
        self::assertContains('COMPTES_EXTRACTION', $codes);
        self::assertContains('TAUX_AFFECTATION', $codes);
        self::assertContains('FICHE_DEPOTS_LIGNES', $codes);
        self::assertNotContains('EXEC_TITRES', $codes);
        self::assertNotContains('EXEC_NATURES_REGLES', $codes);
        self::assertNotContains('EXEC_CATEGORIES_REGLES', $codes);
        self::assertCount(18, $codes);
    }

    public function testNaturesListeOuModeleGrille(): void
    {
        foreach (CatalogueListesSof::tous() as $def) {
            self::assertContains(
                $def['nature'],
                [NatureReferentiel::LISTE, NatureReferentiel::MODELE_GRILLE],
                $def['code'],
            );
            self::assertNotEmpty($def['colonnes_cle'], $def['code']);
            self::assertNotEmpty($def['colonnes'], $def['code']);
        }
    }

    public function testCodesDepensesProposesAuNombreDe9(): void
    {
        self::assertCount(9, CatalogueListesSof::CODES_DEPENSES_PROPOSES);
    }
}
