<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Periode\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Exception\ExerciceIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Exception\PeriodeIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Support\SuppressionExerciceCalcul as Plan;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * Suppression d'un exercice ou d'un mois avec toutes ses données (barre du haut, administrateur).
 * Irréversible : l'aperçu compte ce qui sera supprimé ; la suppression exige de retaper l'année
 * (« 2024 ») ou le mois (« 2024-03 »), puis s'exécute dans une seule transaction (tout ou rien).
 */
final class SuppressionExerciceService
{
    public function __construct(
        private readonly Connection $connexion,
        private readonly ExerciceRepository $exercices,
        private readonly PeriodeRepository $periodes,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @return array{cible: string, confirmation_attendue: string, impact: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    public function apercuExercice(int $annee): array
    {
        $this->exigerExercice($annee);

        return $this->apercu(sprintf('Exercice %d', $annee), Plan::confirmationExercice($annee), Plan::planExercice($annee));
    }

    /**
     * @return array{cible: string, confirmation_attendue: string, impact: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    public function apercuMois(int $periodeId): array
    {
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();

        return $this->apercu(
            sprintf('Mois %02d/%d', $periode->getMois(), $annee),
            Plan::confirmationMois($annee, $periode->getMois()),
            Plan::planMois($periodeId, $annee, $periode->getMois()),
        );
    }

    /**
     * @return array{cible: string, supprime: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    public function supprimerExercice(int $annee, string $confirmation): array
    {
        $this->exigerExercice($annee);
        $this->verifierConfirmation($confirmation, Plan::confirmationExercice($annee));

        return $this->executer(sprintf('Exercice %d', $annee), 'sof_exercice_suppression:'.$annee, Plan::planExercice($annee));
    }

    /**
     * @return array{cible: string, supprime: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    public function supprimerMois(int $periodeId, string $confirmation): array
    {
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $this->verifierConfirmation($confirmation, Plan::confirmationMois($annee, $periode->getMois()));

        return $this->executer(
            sprintf('Mois %02d/%d', $periode->getMois(), $annee),
            'sof_exercice_suppression:'.$annee,
            Plan::planMois($periodeId, $annee, $periode->getMois()),
        );
    }

    /**
     * @param list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}> $plan
     *
     * @return array{cible: string, confirmation_attendue: string, impact: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    private function apercu(string $cible, string $confirmation, array $plan): array
    {
        $impact = [];
        $total = 0;
        foreach ($plan as $etape) {
            $nombre = $this->compter($etape);
            $total += $nombre;
            $impact[] = ['table' => $etape['table'], 'libelle' => $etape['libelle'], 'nombre' => $nombre];
        }

        return ['cible' => $cible, 'confirmation_attendue' => $confirmation, 'impact' => $impact, 'total' => $total];
    }

    /**
     * @param list<array{table: string, libelle: string, condition: string, params: array<string, int>, mode: string}> $plan
     *
     * @return array{cible: string, supprime: list<array{table: string, libelle: string, nombre: int}>, total: int}
     */
    private function executer(string $cible, string $cleVerrou, array $plan): array
    {
        $verrou = $this->verrous->createLock($cleVerrou, 600.0);
        $verrou->acquire(true);
        try {
            $supprime = $this->connexion->transactional(function () use ($plan): array {
                $lignes = [];
                foreach ($plan as $etape) {
                    $nombre = match (true) {
                        // Supprimé par PostgreSQL avec la période : compté avant.
                        $etape['mode'] === Plan::CASCADE => $this->compter($etape),
                        $etape['table'] === Plan::TABLE_AJUSTEMENTS => $this->supprimerAjustements($etape),
                        default => (int) $this->connexion->executeStatement(
                            sprintf('DELETE FROM %s WHERE %s', $etape['table'], $etape['condition']),
                            $etape['params'],
                        ),
                    };
                    $lignes[] = ['table' => $etape['table'], 'libelle' => $etape['libelle'], 'nombre' => $nombre];
                }

                return $lignes;
            });
        } finally {
            $verrou->release();
        }

        $total = array_sum(array_column($supprime, 'nombre'));
        $this->logger->warning('Suppression SOF : {cible} et {total} ligne(s) rattachée(s) supprimées.', [
            'cible' => $cible,
            'total' => $total,
            'detail' => array_column($supprime, 'nombre', 'table'),
        ]);

        return ['cible' => $cible, 'supprime' => $supprime, 'total' => $total];
    }

    /**
     * Les contre-passations référencent l'ajustement d'origine (RESTRICT) : on supprime par
     * vagues les ajustements que plus rien ne référence.
     *
     * @param array{table: string, condition: string, params: array<string, int>} $etape
     */
    private function supprimerAjustements(array $etape): int
    {
        $condition = preg_replace('/^periode_id/', 'a.periode_id', $etape['condition']);
        $total = 0;
        do {
            $nombre = (int) $this->connexion->executeStatement(
                sprintf(
                    'DELETE FROM %1$s a WHERE %2$s AND NOT EXISTS (SELECT 1 FROM %1$s b WHERE b.contre_passation_de_id = a.id)',
                    $etape['table'],
                    $condition,
                ),
                $etape['params'],
            );
            $total += $nombre;
        } while ($nombre > 0);

        $restants = $this->compter($etape);
        if ($restants > 0) {
            throw new DonneesInvalidesException(sprintf(
                '%d ajustement(s) sont contre-passés depuis un autre mois : supprimez d\'abord ces contre-passations.',
                $restants,
            ));
        }

        return $total;
    }

    /**
     * @param array{table: string, condition: string, params: array<string, int>} $etape
     */
    private function compter(array $etape): int
    {
        return (int) $this->connexion->fetchOne(
            sprintf('SELECT COUNT(*) FROM %s WHERE %s', $etape['table'], $etape['condition']),
            $etape['params'],
        );
    }

    private function verifierConfirmation(string $saisie, string $attendue): void
    {
        if (trim($saisie) !== $attendue) {
            throw new DonneesInvalidesException(sprintf(
                'Confirmation incorrecte : tapez « %s » pour confirmer la suppression définitive.',
                $attendue,
            ));
        }
    }

    private function exigerExercice(int $annee): Exercice
    {
        $exercice = $this->exercices->findByAnnee($annee);
        if (!$exercice instanceof Exercice) {
            throw new ExerciceIntrouvableException(sprintf('Exercice %d introuvable.', $annee));
        }

        return $exercice;
    }

    private function exigerPeriode(int $periodeId): Periode
    {
        $periode = $this->periodes->find($periodeId);
        if (!$periode instanceof Periode) {
            throw new PeriodeIntrouvableException(sprintf('Période %d introuvable.', $periodeId));
        }

        return $periode;
    }
}
