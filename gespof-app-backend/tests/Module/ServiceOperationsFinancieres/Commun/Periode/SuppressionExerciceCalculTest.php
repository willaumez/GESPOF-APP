<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Periode;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\SuppressionExerciceCalcul as Plan;
use PHPUnit\Framework\TestCase;

/**
 * Ordre de suppression d'après les clés étrangères PostgreSQL : un parent NO ACTION / RESTRICT
 * ne peut partir qu'après ses enfants, sinon la transaction échoue.
 */
final class SuppressionExerciceCalculTest extends TestCase
{
    public function testUnMoisPartApresSesLotsAjustementsEtPublications(): void
    {
        $plan = Plan::planMois(4, 2022, 3);
        $ordre = $this->tablesSupprimees($plan);

        self::assertSame('sof_periode', end($ordre));
        foreach (['sof_operation_ajustement', 'sof_srot_publication', 'sof_lot_import', 'sof_recette', 'sof_depense'] as $table) {
            self::assertLessThan(array_search('sof_periode', $ordre, true), array_search($table, $ordre, true), $table);
        }
        self::assertNotContains('sof_exercice', $ordre, 'Supprimer un mois ne touche pas à l\'exercice.');
    }

    public function testUnMoisNeVisQueSaPeriodeEtSonMois(): void
    {
        foreach (Plan::planMois(4, 2022, 3) as $etape) {
            $params = $etape['params'];
            if (str_contains($etape['condition'], ':periode')) {
                self::assertSame(4, $params['periode'], $etape['table']);
            } else {
                self::assertSame(['annee' => 2022, 'mois' => 3], $params, $etape['table']);
            }
        }
    }

    public function testUnExercicePartEnDernierApresSesMoisRecettesEtDepenses(): void
    {
        $ordre = $this->tablesSupprimees(Plan::planExercice(2024));

        self::assertSame('sof_exercice', end($ordre));
        $periode = array_search('sof_periode', $ordre, true);
        self::assertSame(\count($ordre) - 2, $periode, 'Les mois partent juste avant l\'exercice.');
        foreach (['sof_lot_import', 'sof_operation_ajustement', 'sof_srot_publication', 'sof_recette', 'sof_depense', 'sof_loi_finances', 'sof_rap_production'] as $table) {
            self::assertLessThan($periode, array_search($table, $ordre, true), $table);
        }
    }

    public function testLesCascadesSontCompteesSansEtreSupprimeesALaMain(): void
    {
        $cascades = array_values(array_filter(Plan::planExercice(2024), static fn (array $e): bool => $e['mode'] === Plan::CASCADE));

        self::assertContains('sof_rapprochement', array_column($cascades, 'table'));
        self::assertNotContains('sof_lot_import', array_column($cascades, 'table'), 'Les lots (NO ACTION) se suppriment à la main.');
    }

    public function testLaChaineDesRecettesFiscalesPartAvecSonExerciceOuSonMois(): void
    {
        foreach ([Plan::planExercice(2022), Plan::planMois(4, 2022, 3)] as $plan) {
            $modes = array_column($plan, 'mode', 'table');
            self::assertSame(Plan::SUPPRIMER, $modes['sof_fiscal_execution']);
            self::assertSame(Plan::CASCADE, $modes['sof_fiscal_operation'], 'Suivent l\'extraction.');
            self::assertSame(Plan::SUPPRIMER, $modes['sof_fiscal_saisie']);
        }
    }

    public function testLaConfirmationAttendueEstLAnneeOuLeMois(): void
    {
        self::assertSame('2024', Plan::confirmationExercice(2024));
        self::assertSame('2024-03', Plan::confirmationMois(2024, 3));
    }

    /**
     * @param list<array{table: string, mode: string}> $plan
     *
     * @return list<string>
     */
    private function tablesSupprimees(array $plan): array
    {
        return array_values(array_column(
            array_filter($plan, static fn (array $e): bool => $e['mode'] === Plan::SUPPRIMER),
            'table',
        ));
    }
}
