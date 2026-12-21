<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Prechargement;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurLecturesOracle;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargeurTraitementsMois;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\SuiviChargementsCalcul as Calcul;
use PHPUnit\Framework\TestCase;

final class SuiviChargementsCalculTest extends TestCase
{
    private const T = 1_800_000_000;

    public function testChaqueChargementAUnLibelle(): void
    {
        foreach ([...array_keys(SofPageOracleCatalogue::tous()), ...PrechargeurLecturesOracle::CIBLES, ...PrechargeurTraitementsMois::CIBLES] as $code) {
            self::assertNotSame($code, Calcul::libelle($code), $code);
        }
    }

    public function testUniteEnFileSelonSonMessage(): void
    {
        $unite = ['en_file_depuis' => self::T - 100, 'derniere' => ['statut' => 'erreur', 'message' => 'ORA', 'le' => self::T - 9000]];

        $attente = Calcul::etatUnite($unite, ['pris_le' => null], self::T);
        self::assertSame(Calcul::EN_ATTENTE, $attente['etat']);
        self::assertSame(self::T - 100, $attente['depuis']);
        self::assertSame('Précédent : ORA', $attente['message']);

        $enCours = Calcul::etatUnite($unite, ['pris_le' => self::T - 40], self::T);
        self::assertSame(Calcul::EN_COURS, $enCours['etat']);
        self::assertSame(40, $enCours['duree_secondes']);

        self::assertSame(Calcul::INTERROMPU, Calcul::etatUnite($unite, ['pris_le' => self::T - 1801], self::T)['etat'], 'Worker disparu.');
        self::assertSame(Calcul::INTERROMPU, Calcul::etatUnite($unite, null, self::T)['etat'], 'Message absent de la file.');
        self::assertSame(Calcul::INTERROMPU, Calcul::etatUnite($unite, ['pris_le' => self::T - 10, 'perdu' => true], self::T)['etat'], 'Worker mort depuis peu.');
        self::assertSame(0, Calcul::resumeFile([['disponible_le' => self::T - 20, 'pris_le' => self::T - 10, 'perdu' => true]], self::T)['en_cours']);
    }

    public function testUniteTermineeListeePendantVingtQuatreHeures(): void
    {
        $unite = static fn (string $statut, int $age): array => ['en_file_depuis' => null, 'derniere' => ['statut' => $statut, 'message' => 'm', 'le' => self::T - $age, 'duree' => 3]];

        self::assertSame(Calcul::OK, Calcul::etatUnite($unite('a_jour', 10), null, self::T)['etat']);
        self::assertSame(Calcul::OK, Calcul::etatUnite($unite('lu', 10), null, self::T)['etat']);
        self::assertSame(Calcul::SAUTE, Calcul::etatUnite($unite('saute', 10), null, self::T)['etat']);
        self::assertSame(Calcul::ERREUR, Calcul::etatUnite($unite('erreur', 10), null, self::T)['etat']);
        self::assertNull(Calcul::etatUnite($unite('lu', 86401), null, self::T));
        self::assertNull(Calcul::etatUnite(null, null, self::T));
    }

    public function testUnEchecSuiviDUnNouvelEssaiDisparait(): void
    {
        $e = static fn (string $etat, string $heure, string $fin = '2023-01-31'): array => [
            'type' => 'traitement', 'code' => 'extraire', 'debut' => '2023-01-01', 'fin' => $fin, 'etat' => $etat,
            'depuis' => $etat === Calcul::OK ? null : $heure, 'termine_le' => $etat === Calcul::OK ? $heure : null,
        ];
        $etats = static fn (array ...$elements): array => array_column(Calcul::sansEchecsRemplaces($elements), 'etat');

        self::assertSame([Calcul::OK], $etats($e(Calcul::INTERROMPU, '10:09'), $e(Calcul::OK, '11:30')));
        self::assertSame([Calcul::EN_COURS], $etats($e(Calcul::EN_COURS, '11:30'), $e(Calcul::ERREUR, '10:09')));
        self::assertSame([Calcul::OK, Calcul::ERREUR], $etats($e(Calcul::OK, '09:00'), $e(Calcul::ERREUR, '10:09')), 'Échec plus récent : gardé.');
        self::assertSame([Calcul::INTERROMPU, Calcul::OK], $etats($e(Calcul::INTERROMPU, '10:09'), $e(Calcul::OK, '11:30', '2023-02-28')), 'Autre mois.');
    }

    public function testErreurDUnMoisNonOuvertNAPlusDeSuite(): void
    {
        $erreur = ['etat' => Calcul::ERREUR, 'depuis' => null, 'termine_le' => self::T, 'duree_secondes' => 3, 'message' => 'ORA'];

        self::assertSame($erreur, Calcul::erreurSansSuite($erreur, true));
        $close = Calcul::erreurSansSuite($erreur, false);
        self::assertSame(Calcul::SAUTE, $close['etat']);
        self::assertStringContainsString('ORA', $close['message']);
        self::assertSame(self::T, $close['termine_le']);
    }

    public function testResumeDUneFileEtPresenceDUnWorker(): void
    {
        $pret = ['disponible_le' => self::T - 600, 'pris_le' => null];
        $differe = ['disponible_le' => self::T + 600, 'pris_le' => null];
        $pris = ['disponible_le' => self::T - 600, 'pris_le' => self::T - 30];
        $perdu = ['disponible_le' => self::T - 6000, 'pris_le' => self::T - 5000];

        self::assertSame(
            ['en_attente' => 1, 'en_cours' => 0, 'differes' => 1, 'plus_ancien' => self::T - 600, 'worker' => Calcul::WORKER_ABSENT],
            Calcul::resumeFile([$pret, $differe, $perdu], self::T),
        );
        self::assertSame(Calcul::WORKER_ACTIF, Calcul::resumeFile([$pret, $pris], self::T)['worker']);
        self::assertSame(Calcul::WORKER_REPOS, Calcul::resumeFile([$differe], self::T)['worker']);
        self::assertSame(Calcul::WORKER_REPOS, Calcul::resumeFile([['disponible_le' => self::T - 5, 'pris_le' => null]], self::T)['worker']);
    }
}
