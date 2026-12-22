<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Prechargement;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\PlanificationPrechargementCalcul as Planification;
use PHPUnit\Framework\TestCase;

final class PlanificationPrechargementCalculTest extends TestCase
{
    private const MAINTENANT = 1_800_000_000;
    private const INTERVALLE = 1800;

    public function testLesPlagesActivesSontLesPlusRecentesDansLaFenetre(): void
    {
        $registre = [
            'a' => ['debut' => '2022-01-01', 'fin' => '2022-01-31', 'vue_le' => self::MAINTENANT - 600],
            'b' => ['debut' => '2022-02-01', 'fin' => '2022-02-28', 'vue_le' => self::MAINTENANT - 60],
            'c' => ['debut' => '2022-03-01', 'fin' => '2022-03-31', 'vue_le' => self::MAINTENANT - 7200],
            'd' => ['debut' => '2022-04-01', 'fin' => '2022-04-30', 'vue_le' => self::MAINTENANT - 1200],
        ];

        $plages = Planification::plagesActives($registre, self::MAINTENANT, 3600, 2);

        self::assertSame([
            ['debut' => '2022-02-01', 'fin' => '2022-02-28'],
            ['debut' => '2022-01-01', 'fin' => '2022-01-31'],
        ], $plages);
    }

    public function testUneUniteJamaisSynchroniseeEstEnvoyee(): void
    {
        self::assertTrue(Planification::aSynchroniser(null, self::MAINTENANT, self::INTERVALLE));
    }

    public function testUneUniteDejaEnFileNEstPasRenvoyee(): void
    {
        self::assertFalse(Planification::aSynchroniser(['en_file_depuis' => self::MAINTENANT - 600], self::MAINTENANT, self::INTERVALLE));
        // Worker perdu : au-delà de 2 h, l'unité repart.
        self::assertTrue(Planification::aSynchroniser(['en_file_depuis' => self::MAINTENANT - 7300], self::MAINTENANT, self::INTERVALLE));
    }

    public function testUneUniteSynchroniseePendantLeCyclePrecedentEstRenvoyee(): void
    {
        // Le cycle précédent a commencé il y a 30 min, la page a fini 4 min après : 26 min.
        self::assertTrue(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 26 * 60]], self::MAINTENANT, self::INTERVALLE));
        // Synchronisée il y a 10 min (connexion, nouvelle plage) : pas encore.
        self::assertFalse(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 600]], self::MAINTENANT, self::INTERVALLE));
    }

    public function testLeCycleAutomatiqueRelanceToutSaufCeQuiEstEnFile(): void
    {
        // Chargée il y a 10 min (plage choisie entre deux cycles) : le cycle la relance quand même.
        self::assertTrue(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 600]], self::MAINTENANT, self::INTERVALLE, true));
        self::assertFalse(Planification::aSynchroniser(['en_file_depuis' => self::MAINTENANT - 600], self::MAINTENANT, self::INTERVALLE, true));
    }

    public function testUneUniteSauteeOuEnErreurRepartSansAttendreUnIntervalle(): void
    {
        foreach (['saute', 'erreur'] as $statut) {
            self::assertTrue(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 120, 'statut' => $statut]], self::MAINTENANT, self::INTERVALLE));
            self::assertFalse(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 30, 'statut' => $statut]], self::MAINTENANT, self::INTERVALLE));
        }
        self::assertFalse(Planification::aSynchroniser(['derniere' => ['le' => self::MAINTENANT - 120, 'statut' => 'lu']], self::MAINTENANT, self::INTERVALLE));
    }

    public function testRevenirSurUnePlageRelanceUnCycle(): void
    {
        $entree = ['precharge_le' => self::MAINTENANT - 120];
        self::assertTrue(Planification::plageAPrecharger($entree, self::MAINTENANT, self::INTERVALLE, true));
        self::assertFalse(Planification::plageAPrecharger($entree, self::MAINTENANT, self::INTERVALLE, false));
    }

    public function testUneChaineEstVivanteJusquASonEcheance(): void
    {
        self::assertTrue(Planification::chaineVivante(['statut' => 'active', 'jusqua' => self::MAINTENANT + 10], self::MAINTENANT));
        self::assertFalse(Planification::chaineVivante(['statut' => 'active', 'jusqua' => self::MAINTENANT - 10], self::MAINTENANT));
        self::assertFalse(Planification::chaineVivante(['statut' => 'arretee', 'jusqua' => null], self::MAINTENANT));
        self::assertFalse(Planification::chaineVivante([], self::MAINTENANT));
    }

    public function testUnePlageEstPrechargeeUneFoisParIntervalle(): void
    {
        self::assertTrue(Planification::plageAPrecharger(null, self::MAINTENANT, self::INTERVALLE));
        self::assertTrue(Planification::plageAPrecharger(['precharge_le' => null], self::MAINTENANT, self::INTERVALLE));
        self::assertFalse(Planification::plageAPrecharger(['precharge_le' => self::MAINTENANT - 60], self::MAINTENANT, self::INTERVALLE));
        self::assertTrue(Planification::plageAPrecharger(['precharge_le' => self::MAINTENANT - self::INTERVALLE], self::MAINTENANT, self::INTERVALLE));
    }
}
