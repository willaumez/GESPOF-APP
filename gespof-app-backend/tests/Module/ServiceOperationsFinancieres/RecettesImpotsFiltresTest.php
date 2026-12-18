<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\RecettesImpotsFiltres;
use PHPUnit\Framework\TestCase;

final class RecettesImpotsFiltresTest extends TestCase
{
    public function testCompteRetenuSeulementSIlEstDansLeReferentiel(): void
    {
        $filtres = $this->filtres();
        self::assertTrue($filtres->estCompteRetenu('1812-201'));
        self::assertTrue($filtres->estCompteRetenu('4781-11'));
        self::assertTrue($filtres->estCompteRetenu('4783-1'));
        self::assertFalse($filtres->estCompteRetenu('4781-31'), 'TVA : hors du référentiel fiscal.');
        self::assertFalse($filtres->estCompteRetenu('4701-525'));
        self::assertTrue($filtres->estTransfert('1812-201'));
        self::assertTrue($filtres->estPriseEnCharge('4783-1'));
    }

    public function testPecSansNatureEcartee(): void
    {
        self::assertFalse($this->filtres()->operationRetenue('4781-11', 'N', null));
        self::assertFalse($this->filtres()->operationRetenue('4781-11', 'N', ''));
        self::assertTrue($this->filtres()->operationRetenue('4781-11', 'N', '81'));
    }

    public function testNopEtPrecompte(): void
    {
        $filtres = $this->filtres();
        self::assertTrue($filtres->operationRetenue('1812-201', 'B', null));
        self::assertTrue($filtres->operationRetenue('1812-201', 'N', null));
        self::assertFalse($filtres->operationRetenue('1812-201', 'R', null));
        self::assertTrue($filtres->operationRetenue('1812-211', 'X', null));
        self::assertSame('RF5', $filtres->codeRfParticulier('1812-211', false));
    }

    /** E-21 — nature exacte, sinon recettes à répartir (pas de recherche partielle). */
    public function testCodeRfDeLaNatureSinonRecettesARepartir(): void
    {
        self::assertSame('RF2', $this->filtres()->codeRf('4781-11', '81'));
        self::assertSame('RF137', $this->filtres()->codeRf('4781-11', '8'));
        self::assertSame('RF137', $this->filtres()->codeRf('4783-1', '81'), 'La table est celle du groupe du compte.');
        self::assertSame('RF137', $this->filtres()->codeRf('1812-201', null));
    }

    public function testRfPetrole(): void
    {
        self::assertSame('RF36', $this->filtres()->codeRfParticulier('1812-201', true, 'IS'));
        self::assertSame('RF76', $this->filtres()->codeRfParticulier('1812-201', true, 'DIVIDENDES'));
        self::assertSame('RF80', $this->filtres()->codeRfParticulier('1812-201', true, 'RMP'));
    }

    private function filtres(): RecettesImpotsFiltres
    {
        return new RecettesImpotsFiltres(self::referentiel());
    }

    /**
     * Extrait du référentiel (mêmes formes que ReferentielFiscalRepository::referentielComplet()).
     *
     * @return array<string, mixed>
     */
    private static function referentiel(string $exclure = 'non'): array
    {
        $compte = static fn (string $role, ?string $table, bool $controle = false, bool $ordre = false): array => [
            'role' => $role, 'table_nature' => $table, 'controle_contentieux' => $controle, 'disponibilite_ordre' => $ordre, 'actif' => true,
        ];

        return [
            'comptes' => [
                '1812-201' => $compte('TRANSFERT', null),
                '1812-211' => $compte('TRANSFERT', null, false, true),
                '4781-11' => $compte('PRISE_EN_CHARGE', '52'),
                '4781-12' => $compte('PRISE_EN_CHARGE', '52', true),
                '4783-1' => $compte('PRISE_EN_CHARGE', '53'),
            ],
            'codes_rf' => ['RF5' => ['ligne_srot' => '185']],
            'natures' => ['52|81' => ['code_rf' => 'RF2', 'ligne_srot' => '184']],
            'modes' => ['399' => ['actif' => true, 'prise_en_charge_transfert' => true]],
            'parametres' => [
                'prefixe_poste_receveur' => '6',
                'exclure_controles_contentieux' => $exclure,
                'ligne_srot_a_repartir' => '200',
                'code_rf_a_repartir' => 'RF137',
                'code_rf_disponibilite_ordre' => 'RF5',
            ],
        ];
    }
}
