<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Support\SynchronisationAutomatiqueCalcul;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageSnapshot;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;

/**
 * Synchronisation automatique Oracle → PostgreSQL d'une page (préchargement en arrière-plan).
 *
 * Même chemin que « Actualiser » puis « Valider » (PageActualisationService::executer() et
 * valider()), sans attendre de validation humaine :
 *  - période non ouverte, actualisation en cours ou comparaison à valider depuis moins d'un
 *    cycle : page sautée (au-delà, la comparaison abandonnée est close et la page synchronisée) ;
 *  - lecture Oracle récente (moins de SOF_SYNC_FRESHNESS minutes) réutilisée ;
 *  - aucun écart : rien n'est écrit, l'instantané est marqué « vérifié » ;
 *  - écarts (ou page encore vide) : écriture métier et instantané, comme au clic sur Valider ;
 *  - échec Oracle ou calcul : le job reste en ERREUR (trace), PostgreSQL n'est pas modifié.
 * Le job garde une trace allégée (comptes d'écarts) dans sof_page_actualisation.
 *
 * Appelé par un worker Messenger (transport sof_prechargement) : jamais dans une requête HTTP.
 */
final class SynchronisationAutomatiquePageService
{
    public const AUTEUR = 'SYSTEME (préchargement)';

    /** Message d'un job automatique sans écart (purgé après 24 h par le cycle de préchargement). */
    public const MESSAGE_SANS_ECART = 'Préchargement : aucun écart avec Oracle.';

    public const SAUTE = 'saute';
    public const A_JOUR = 'a_jour';
    public const ENREGISTRE = 'enregistre';
    public const ERREUR = 'erreur';

    public function __construct(
        private readonly PageActualisationService $actualisations,
        private readonly PageSnapshotRepository $pageSnapshotRepository,
        private readonly ComptesExtractionPrerequis $comptesExtractionPrerequis,
        private readonly EntityManagerInterface $em,
        private readonly ManagerRegistry $doctrine,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param \DateTimeImmutable|null $lectureOracleDepuis début du cycle : seules les lectures Oracle
     *                                                    faites depuis sont réutilisées (défaut : maintenant)
     *
     * @return array{statut: string, message: string, ecarts: int|null, job_id: int|null}
     */
    public function synchroniser(string $pageCode, PlageDates $plage, ?\DateTimeImmutable $lectureOracleDepuis = null): array
    {
        $motif = SynchronisationAutomatiqueCalcul::motifRefus($plage->periode?->getStatut());
        if ($motif !== null) {
            return $this->resultat(self::SAUTE, $motif);
        }

        $blocageComptes = $this->comptesExtractionPrerequis->messagePourPage($pageCode);
        if ($blocageComptes !== null) {
            return $this->resultat(self::SAUTE, $blocageComptes);
        }

        $job = $this->actualisations->creerJobAutomatique($pageCode, $plage, self::AUTEUR);
        if (!$job instanceof PageActualisation) {
            return $this->resultat(self::SAUTE, 'Actualisation déjà en cours ou à valider sur cette page.');
        }
        $id = (int) $job->getId();

        try {
            $this->actualisations->executer($id, false, $lectureOracleDepuis ?? new \DateTimeImmutable());
            if ($job->getEtat() !== PageActualisation::ETAT_A_VALIDER) {
                return $this->resultat(self::ERREUR, (string) $job->getMessage(), null, $id);
            }

            $nbEcarts = PageActualisationService::nombreEcarts($job->getResultat());
            $snapshot = $this->pageSnapshotRepository->trouver($pageCode, $plage->debut, $plage->fin);
            $enregistrees = $snapshot instanceof PageSnapshot && $snapshot->getStatut() === PageSnapshot::STATUT_OK;
            $action = SynchronisationAutomatiqueCalcul::actionApresComparaison($nbEcarts, $enregistrees);

            if ($action === SynchronisationAutomatiqueCalcul::CONFIRMER && $snapshot instanceof PageSnapshot) {
                $job->terminerOk(self::MESSAGE_SANS_ECART);
                $snapshot->marquerVerifie(new \DateTimeImmutable());
                $job->allegerResultat();
                $this->em->flush();

                return $this->resultat(self::A_JOUR, 'Aucun écart avec Oracle.', 0, $id);
            }

            $this->actualisations->valider($id, $action === SynchronisationAutomatiqueCalcul::CREER);
            $job->allegerResultat();
            $this->em->flush();

            return $this->resultat(
                self::ENREGISTRE,
                $action === SynchronisationAutomatiqueCalcul::CREER
                    ? 'Premier enregistrement des données de la page.'
                    : sprintf('%d écart(s) enregistré(s).', (int) $nbEcarts),
                $nbEcarts,
                $id,
            );
        } catch (\Throwable $e) {
            // Les données PostgreSQL sont intactes (rien n'est écrit avant la fin du calcul).
            $this->marquerEnErreur($id, $e);
            $this->logger->warning('Préchargement SOF : synchronisation de {page} ({debut} → {fin}) en échec : {erreur}', [
                'page' => $pageCode,
                'debut' => $plage->debutIso(),
                'fin' => $plage->finIso(),
                'erreur' => $e->getMessage(),
                'exception' => $e,
            ]);

            return $this->resultat(self::ERREUR, $e->getMessage(), null, $id);
        }
    }

    /**
     * Repasse le job en ERREUR. Après une erreur SQL l'EntityManager est fermé : il est
     * réinitialisé, sinon le job resterait « en cours » et bloquerait la page jusqu'au délai.
     */
    private function marquerEnErreur(int $id, \Throwable $e): void
    {
        try {
            if (!$this->em->isOpen()) {
                $this->doctrine->resetManager();
            }
            $em = $this->doctrine->getManager();
            $job = $em->find(PageActualisation::class, $id);
            if ($job instanceof PageActualisation && \in_array(
                $job->getEtat(),
                [PageActualisation::ETAT_EN_COURS, PageActualisation::ETAT_A_VALIDER],
                true,
            )) {
                $job->echouer($e->getMessage());
                $em->flush();
            }
        } catch (\Throwable $f) {
            $this->logger->error('Préchargement SOF : job #{id} non passé en erreur : {erreur}', ['id' => $id, 'erreur' => $f->getMessage()]);
        }
    }

    /**
     * @return array{statut: string, message: string, ecarts: int|null, job_id: int|null}
     */
    private function resultat(string $statut, string $message, ?int $ecarts = null, ?int $jobId = null): array
    {
        return ['statut' => $statut, 'message' => $message, 'ecarts' => $ecarts, 'job_id' => $jobId];
    }
}
