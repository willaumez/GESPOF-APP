<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\DrhpMontantsReference;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\RapprochementDgiMoteur;
use PHPUnit\Framework\TestCase;

/**
 * Lot 14 — DRHP → 200 + moteur rapprochement (sans Suivi xlsm).
 */
final class DgiLot14Test extends TestCase
{
    private const CSV77 = __DIR__.'/../../../resources/sof/parametrable/listes/77-dgi-natures-lignes-impots-PROJET.csv';

    public function testDrhpCumulNovembre2025(): void
    {
        $cumul = '0';
        for ($m = 1; $m <= 11; ++$m) {
            $cumul = bcadd($cumul, DrhpMontantsReference::MILLIONS_2025[$m], 6);
        }
        self::assertEqualsWithDelta(890221.0, (float) $cumul, 0.5);
        self::assertEqualsWithDelta(890221.0, (float) DrhpMontantsReference::CUMUL_NOV_M, 0.5);
        self::assertSame('200', DrhpMontantsReference::CODE_SROT);
        self::assertSame('112577270714.00', DrhpMontantsReference::fcfa(1));
    }

    public function testCsv77ImportActivesInactives(): void
    {
        $corr = RapprochementDgiMoteur::chargerCorrespondancesCsv(self::CSV77);
        self::assertGreaterThan(50, count($corr));
        $actives = array_filter($corr, static fn (array $c): bool => $c['active']);
        $inactives = array_filter($corr, static fn (array $c): bool => !$c['active']);
        self::assertNotEmpty($actives);
        self::assertGreaterThan(40, count($inactives));
    }

    public function testMoteurRegles(): void
    {
        $classer = static fn (array $operation, array $petrole = [], string $exclure = 'non'): array => array_column(
            RapprochementDgiMoteur::classer([$operation + ['n_regl' => 'X', 'montant' => '10']], $petrole, self::referentiel($exclure)),
            'code_srot',
        );
        $op = static fn (string $compte, string $nature, string $mode = '101', string $poste = '1000'): array => [
            'c_it' => $compte, 'c_nat' => $nature, 'c_mdr' => $mode, 'c_pca' => $poste,
        ];

        self::assertSame([], $classer($op('1812-201', '81'), ['X' => true]), '1. Pétrole écarté.');
        self::assertSame([], $classer($op('4781-12', '81'), [], 'oui'), '2. Contrôle écarté si le paramètre le demande.');
        self::assertSame(['184'], $classer($op('4781-12', '81')), '2. Retenu sinon.');
        self::assertSame([], $classer($op('4781-11', '81', '399', '6001')), '3. Prise en charge de transfert.');
        self::assertSame(['184'], $classer($op('4781-11', '81', '399', '1140')), '3. Autre poste : retenue.');
        self::assertSame(['184'], $classer($op('4781-11', '81')), '4. Nature connue.');
        self::assertSame(['185'], $classer($op('1812-211', '')), '5. Précompte TVA.');
        self::assertSame(['200'], $classer($op('1812-201', '')), '6. Transfert à répartir.');
        self::assertSame(['200'], $classer($op('4781-11', '99')), '7. Nature inconnue.');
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
