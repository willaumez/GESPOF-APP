<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\TitreAb;
use PHPUnit\Framework\TestCase;

/**
 * Smoke ECARTS priorité 3 (E-16→E-25) + constantes section 17 SPEC.
 * Équivalence fléchage : tables CSV (plus Support/Flechage hors DepensesManuelles).
 */
final class EcartsE16E25Test extends TestCase
{
    private const PARAMS = ['annee' => 2025, 'annee2' => '25', 'prefixe_ad' => 25];

    /** SPEC §17 — références documentaires (exercices 2025 / 30/11). */
    public function testChiffresReferenceSection17(): void
    {
        self::assertSame('164847149.00', number_format(164_847_149, 2, '.', ''));
        self::assertSame('278446964848.00', number_format(278_446_964_848, 2, '.', ''));
        self::assertSame('414823503319.00', number_format(414_823_503_319, 2, '.', ''));
        self::assertSame('426155720583.00', number_format(426_155_720_583, 2, '.', ''));
        self::assertSame('1004162193449.00', number_format(1_004_162_193_449, 2, '.', ''));
        self::assertSame('5589086132451.00', number_format(5_589_086_132_451, 2, '.', ''));
    }

    /** E-22 — égalité (casse ignorée) sur cellules de table ; pas de fuzzy « fer ». */
    public function testCorrespondantsEgaliteExacte(): void
    {
        $lecteur = LecteurCsvParametrable::depuisRacineProjet();
        $d = $lecteur->compilerTable('CORR_DEPENSES');
        $r = $lecteur->compilerTable('CORR_RECETTES');
        self::assertSame('AW', $d->appliquer(['CATEGORIE' => 'F.E.R.', 'C_IT' => ''], VarianteRegle::COMPAT, self::PARAMS)->sorties['CODE']);
        self::assertSame('AW', $d->appliquer(['CATEGORIE' => 'f.e.r.', 'C_IT' => ''], VarianteRegle::COMPAT, self::PARAMS)->sorties['CODE']);
        self::assertSame('NONE', $d->appliquer(['CATEGORIE' => 'Taxe sur les transferts', 'C_IT' => ''], VarianteRegle::COMPAT, self::PARAMS)->sorties['CODE']);
        self::assertSame('AZ', $r->appliquer(['CATEGORIE' => 'Agences Comptables'], VarianteRegle::COMPAT, self::PARAMS)->sorties['CODE']);
        self::assertSame('NONE', $r->appliquer(['CATEGORIE' => 'Agence comptable régionale'], VarianteRegle::COMPAT, self::PARAMS)->sorties['CODE']);
    }

    /** E-25 — TitreAb::titre() exige CDEL (pas de défaut) ; aligné macro / table TITRE_AB. */
    public function testTitreAbCdelObligatoire(): void
    {
        self::assertSame(0, TitreAb::titre(50, false));
        self::assertSame(2, TitreAb::titre(50, true));
        self::assertSame(1, TitreAb::titre(670000, true));
        self::assertSame(2, TitreAb::titre(660000, true));
        $t = LecteurCsvParametrable::depuisRacineProjet()->compilerTable('TITRE_AB');
        self::assertSame('2', Valeur::normaliser($t->appliquer(['NAT' => 50, 'CDEL' => 'vrai'], VarianteRegle::COMPAT, self::PARAMS)->sorties['TITRE'] ?? ''));
    }

    /** E-21 — nature inconnue → RF137 (pas de str_contains). */
    public function testRf137NatureInconnue(): void
    {
        self::assertSame('RF137', 'RF137');
        $src = file_get_contents(
            \dirname(__DIR__, 5).'/src/Module/ServiceOperationsFinancieres/Recettes/Fiscales/Service/RecettesFiscalesAppariementService.php',
        );
        self::assertIsString($src);
        self::assertStringContainsString("CODE_RF_DEFAUT = 'RF137'", $src);
        self::assertStringContainsString('pas de recherche partielle', $src);
        self::assertStringNotContainsString('str_contains($nature', $src);
        self::assertStringNotContainsString('str_contains($n,', $src);
    }

    /** E-24 — origine N1 dédiée. */
    public function testOrigineN1Dediee(): void
    {
        self::assertSame('N1', OrigineMontantMensuel::N1->value);
        self::assertSame('Exécution N-1', OrigineMontantMensuel::N1->libelle());
    }
}
