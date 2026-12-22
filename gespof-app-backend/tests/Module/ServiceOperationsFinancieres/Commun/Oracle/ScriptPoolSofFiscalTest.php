<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Shared\ExternalSource\DatabaseReader;
use PHPUnit\Framework\TestCase;

/** Extraction des recettes fiscales : comptes du référentiel, disponibilité de chacun. */
final class ScriptPoolSofFiscalTest extends TestCase
{
    /** @var list<array{sql: string, params: array<string, mixed>}> */
    private array $appels = [];

    public function testLaRequetePorteSurLesComptesDuReferentiel(): void
    {
        $this->pool()->extraireRecettesFiscalesVidr('01/01/2022', '31/01/2022', ['4781-11', '1812-211'], ['1812-211']);

        $appel = $this->appels[0];
        self::assertStringContainsString('dope.c_it IN (:compte_0, :compte_1)', $appel['sql']);
        self::assertStringContainsString("regl.c_nop IN ('N', 'B') OR dope.c_it IN (:ordre_0)", $appel['sql']);
        self::assertStringContainsString('dope.c_typnat', $appel['sql']);
        self::assertStringNotContainsString('{{', $appel['sql']);
        self::assertStringNotContainsString("LIKE '1812%'", $appel['sql']);
        self::assertSame(
            ['d_debut' => '01/01/2022', 'd_fin' => '31/01/2022', 'compte_0' => '1812-211', 'compte_1' => '4781-11', 'ordre_0' => '1812-211'],
            $appel['params'],
        );
    }

    public function testLaRequeteDeLaChaineALeMemePerimetreSansJointureInutile(): void
    {
        $this->pool()->extraireRecettesFiscalesTraitement('01/01/2022', '31/01/2022', ['4781-11', '1812-211'], ['1812-211']);

        $appel = $this->appels[0];
        self::assertStringContainsString('dope.c_it IN (:compte_0, :compte_1)', $appel['sql']);
        self::assertStringContainsString("regl.c_nop IN ('N', 'B') OR dope.c_it IN (:ordre_0)", $appel['sql']);
        self::assertStringNotContainsString('GTR.CAIS', $appel['sql']);
        self::assertStringNotContainsString('{{', $appel['sql']);
    }

    public function testSansCompteAucuneLecture(): void
    {
        self::assertSame([], $this->pool()->extraireRecettesFiscalesVidr('01/01/2022', '31/01/2022', []));
        self::assertSame([], $this->appels);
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
