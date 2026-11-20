<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Service\Recette\RecetteRejouerService;
use App\Module\ServiceOperationsFinancieres\Support\Recette\ComparateurRecette;
use App\Module\ServiceOperationsFinancieres\Support\Recette\CriteresRecetteLecteur;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Lot 16 — harnais de recette (groupe « recette », exclu de la suite rapide).
 */
#[Group('recette')]
final class RecetteLot16Test extends TestCase
{
    public function testComparateurToleranceMillions(): void
    {
        $c = new ComparateurRecette();
        $r = $c->comparer('resume', 'solde', 'cumul', '1983577.25', '1983577.00', '0.5');
        self::assertTrue($r['ok']);
        $r2 = $c->comparer('resume', 'solde', 'cumul', '1983577.25', '1983570.00', '0.5');
        self::assertFalse($r2['ok']);
    }

    public function testEcartAccepteNeFaitPasEchouer(): void
    {
        $c = new ComparateurRecette();
        $r = $c->comparer(
            'dgi_natures',
            '184',
            'cumul',
            '100',
            '0',
            '1',
            [[
                'etat' => 'dgi_natures',
                'ligne' => '*',
                'colonne' => '*',
                'motif' => 'Ventilation off',
                'reference_ecart' => 'E-04',
            ]],
        );
        self::assertTrue($r['ok']);
        self::assertSame(1, $r['nb_acceptes']);
    }

    public function testRejouerCriteres2025Vert(): void
    {
        $svc = new RecetteRejouerService();
        $res = $svc->rejouer(2025, 11, 'criteres');
        self::assertTrue(
            $res['ok'],
            'Écarts non acceptés : '.json_encode(
                array_values(array_filter(
                    $res['ecarts'],
                    static fn (array $e): bool => !($e['accepte'] ?? false),
                )),
                JSON_UNESCAPED_UNICODE,
            ),
        );
        self::assertFileExists($res['rapport_path']);
        self::assertFileExists($res['ecarts_path']);

        $res2 = $svc->rejouer(2025, 11, 'criteres');
        self::assertSame(
            file_get_contents($res['ecarts_path']),
            file_get_contents($res2['ecarts_path']),
            'Deux exécutions doivent produire le même ecarts.csv',
        );
    }

    public function testCriteresCouvrentAcceptationLot16(): void
    {
        $lecteur = CriteresRecetteLecteur::depuisRacineProjet();
        $criteres = $lecteur->criteres();
        $cles = array_map(static fn (array $c): string => $c['etat'].'|'.$c['cle'], $criteres);
        foreach ([
            'resume|recettes_budgetaires',
            'resume|solde',
            'soldes|solde_disponible',
            'sources|dgi_code_200_m',
            'sources|avances_budget',
            'execution|rap_total',
            'equilibre|diff_e',
        ] as $attendu) {
            self::assertContains($attendu, $cles);
        }
    }
}
