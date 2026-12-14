<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Shared\ExternalSource\DatabaseReader;
use PHPUnit\Framework\TestCase;

/**
 * Requêtes Oracle des recettes douanières : listes de comptes du référentiel, disponibilité
 * B seule pour les comptes « bancaire seulement », RUSID en recettes ('R'), contrôle des
 * comptes non référencés. Aucun compte ni préfixe écrit dans le SQL.
 */
final class ScriptPoolSofDouanesTest extends TestCase
{
    /** @var list<array{sql: string, params: array<string, mixed>}> */
    private array $appels = [];

    public function testLeFichierNeContientAucunCompteNiPrefixeEnDur(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 5).'/src/Module/ServiceOperationsFinancieres/Sql/model-automatise-recettes-douanieres.sql');
        $requetes = implode("\n", array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn (string $ligne): bool => !str_starts_with(ltrim($ligne), '--'),
        ));

        self::assertDoesNotMatchRegularExpression('/\d{4}-\d{1,3}/', $requetes, 'Aucun numéro de compte dans les requêtes.');
        self::assertStringNotContainsString("c_typ_regl = 'RECETTES'", $requetes, 'Le filtre RECETTES ne trouvait rien (valeurs R / D).');
        self::assertStringContainsString("v.c_typ_regl = 'R'", $requetes);
        self::assertStringNotContainsString('/ 1000000', $requetes, 'RUSID en FCFA.');
    }

    public function testUnCompteBancaireSeulementNePrendQueLesDisponibilitesB(): void
    {
        $this->pool()->extraireRecettesDouanieresCompte('01/01/2022', '31/01/2022', ['4784-201', '4784-101', '4784-31'], ['4784-101']);

        [$appel] = $this->appels;
        self::assertStringContainsString('dope.c_it IN (:compte_0, :compte_1, :compte_2)', $appel['sql']);
        self::assertStringContainsString("regl.c_nop = 'B' OR dope.c_it IN (:numeraire_0, :numeraire_1)", $appel['sql']);
        self::assertSame(['4784-101', '4784-201', '4784-31'], [$appel['params']['compte_0'], $appel['params']['compte_1'], $appel['params']['compte_2']]);
        self::assertSame(['4784-201', '4784-31'], [$appel['params']['numeraire_0'], $appel['params']['numeraire_1']]);
        self::assertArrayNotHasKey('numeraire_2', $appel['params']);
    }

    public function testTousBancairesSeulement(): void
    {
        $this->pool()->extraireRecettesDouanieresCompte('01/01/2022', '31/01/2022', ['4784-101'], ['4784-101']);

        self::assertStringContainsString("regl.c_nop = 'B' OR dope.c_it IN (NULL)", $this->appels[0]['sql']);
    }

    public function testLaRequeteRusidLitLesComptesDuReferentiel(): void
    {
        $this->pool()->extraireRecettesDouanieresRusid('01/01/2022', '31/01/2022', ['4663-218']);

        self::assertStringContainsString('v.c_it IN (:compte_0)', $this->appels[0]['sql']);
        self::assertSame('4663-218', $this->appels[0]['params']['compte_0']);
        self::assertStringContainsString('GTR.V_FMI', $this->appels[0]['sql']);
    }

    public function testSansCompteRusidAucuneLecture(): void
    {
        self::assertSame([], $this->pool()->extraireRecettesDouanieresRusid('01/01/2022', '31/01/2022', []));
        self::assertSame([], $this->appels);
    }

    public function testLeControleCherchePrefixesHorsReferentiel(): void
    {
        $this->pool()->extraireRecettesDouanieresNonReferences('01/01/2022', '31/01/2022', ['4784-1', '1812-1'], ['4784-101', '1812-101']);

        $appel = $this->appels[0];
        self::assertStringContainsString('(dope.c_it LIKE :prefixe_0 OR dope.c_it LIKE :prefixe_1)', $appel['sql']);
        self::assertSame('1812-1%', $appel['params']['prefixe_0']);
        self::assertSame('4784-1%', $appel['params']['prefixe_1']);
        self::assertStringContainsString('dope.c_it NOT IN (:compte_0, :compte_1)', $appel['sql']);
    }

    private function pool(): ScriptPoolSof
    {
        $lecteur = $this->createMock(DatabaseReader::class);
        $lecteur->method('executeQuery')->willReturnCallback(function (string $sql, array $params): array {
            $this->appels[] = ['sql' => $sql, 'params' => $params];

            return [];
        });

        return new ScriptPoolSof($lecteur);
    }
}
