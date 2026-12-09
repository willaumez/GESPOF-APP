<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Page;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Support\SynchronisationAutomatiqueCalcul;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SynchronisationAutomatiqueCalculTest extends TestCase
{
    public function testSeuleUnePeriodeOuverteEstEcriteAutomatiquement(): void
    {
        self::assertNull(SynchronisationAutomatiqueCalcul::motifRefus(StatutPeriode::OUVERTE));
        self::assertStringContainsString('Aucune période', (string) SynchronisationAutomatiqueCalcul::motifRefus(null));
    }

    #[DataProvider('statutsFiges')]
    public function testUnePeriodeEnControleValideeOuPublieeNEstJamaisEcrite(StatutPeriode $statut): void
    {
        $motif = SynchronisationAutomatiqueCalcul::motifRefus($statut);

        self::assertNotNull($motif);
        self::assertStringContainsString($statut->libelle(), $motif);
    }

    /**
     * @return iterable<string, array{StatutPeriode}>
     */
    public static function statutsFiges(): iterable
    {
        yield 'en contrôle' => [StatutPeriode::EN_CONTROLE];
        yield 'validée' => [StatutPeriode::VALIDEE];
        yield 'publiée' => [StatutPeriode::PUBLIEE];
    }

    public function testAucunEcartNEcritRien(): void
    {
        self::assertSame(
            SynchronisationAutomatiqueCalcul::CONFIRMER,
            SynchronisationAutomatiqueCalcul::actionApresComparaison(0, true),
        );
    }

    public function testDesEcartsSontEnregistres(): void
    {
        self::assertSame(
            SynchronisationAutomatiqueCalcul::ENREGISTRER,
            SynchronisationAutomatiqueCalcul::actionApresComparaison(3, true),
        );
        // Résumé absent : même règle que Valider (écriture).
        self::assertSame(
            SynchronisationAutomatiqueCalcul::ENREGISTRER,
            SynchronisationAutomatiqueCalcul::actionApresComparaison(null, true),
        );
    }

    public function testUnePageEncoreVideEstEnregistreeMemeSansEcart(): void
    {
        self::assertSame(
            SynchronisationAutomatiqueCalcul::CREER,
            SynchronisationAutomatiqueCalcul::actionApresComparaison(0, false),
        );
    }
}
