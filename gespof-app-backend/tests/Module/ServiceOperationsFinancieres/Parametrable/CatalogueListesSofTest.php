<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\CatalogueListesSof;
use PHPUnit\Framework\TestCase;

final class CatalogueListesSofTest extends TestCase
{
    public function testCatalogueCouvreLesReferentielsLot3EtExecV3(): void
    {
        $codes = array_map(static fn (array $d): string => $d['code'], CatalogueListesSof::tous());
        self::assertContains('PARAMETRES_EXERCICE', $codes);
        self::assertContains('NOMENCLATURE_RECETTES', $codes);
        self::assertContains('COMPTES_EXTRACTION', $codes);
        self::assertContains('TAUX_AFFECTATION', $codes);
        self::assertContains('FICHE_DEPOTS_LIGNES', $codes);
        self::assertContains('EXEC_TITRES', $codes);
        self::assertContains('EXEC_GRANDES_NATURES', $codes);
        self::assertContains('EXEC_MISSIONS', $codes);
        self::assertContains('EXEC_IMPUTATIONS_MANUELLES', $codes);
        self::assertContains('EXEC_BLOCS', $codes);
        self::assertContains('EXEC_NATURES_REGLES', $codes);
        self::assertContains('EXEC_CATEGORIES_REGLES', $codes);
        self::assertNotContains('EXEC_COLONNES', $codes);
        self::assertNotContains('EXEC_CONTROLES', $codes);
        self::assertCount(25, $codes);
    }

    public function testExecTitresPossedeTypeDepense(): void
    {
        $def = null;
        foreach (CatalogueListesSof::tous() as $d) {
            if ($d['code'] === 'EXEC_TITRES') {
                $def = $d;
                break;
            }
        }
        self::assertNotNull($def);
        $codesCols = array_map(static fn (array $c): string => $c['code'], $def['colonnes']);
        self::assertContains('TYPE_DEPENSE', $codesCols);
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
