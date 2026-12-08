<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Service\SynchronisationAutomatiquePageService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\PeriodeService;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\EtatPrechargement;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support\PlanificationPrechargementCalcul as Planification;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use App\Module\ServiceOperationsFinancieres\Message\PrechargerLectureOracleMessage;
use App\Module\ServiceOperationsFinancieres\Message\SynchroniserPageSofMessage;
use App\Shared\Config\AppConfig;
use App\Shared\Repository\SessionConnexionRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Préchargement SOF en arrière-plan, entretenu par les utilisateurs connectés (pas de cron) :
 *  1. Connexion d'un utilisateur SOF : un cycle est envoyé pour sa dernière plage (sinon la
 *     période en cours) ; s'il n'y a pas de chaîne de cycles en vie, ce cycle la démarre.
 *  2. Un cycle compte les sessions SOF actives. Aucune : la chaîne s'arrête, plus rien ne
 *     tourne jusqu'à la prochaine connexion. Sinon il envoie, en parallèle sur les workers
 *     sof_prechargement, une synchronisation Oracle → PostgreSQL par page (périodes ouvertes)
 *     et une lecture Oracle par page à lecture directe, puis se reprogramme (SOF_SYNC_INTERVAL).
 *  3. Une plage choisie dans la topbar et pas encore préchargée déclenche un cycle pour elle.
 * Jamais dans une requête HTTP : la requête ne fait qu'envoyer un message.
 */
final class PrechargementSofService
{
    /** Les jobs automatiques sans écart sont gardés 24 h (suivi par un utilisateur), puis purgés. */
    private const CONSERVATION_JOBS_SANS_ECART = '-24 hours';

    public function __construct(
        private readonly AppConfig $config,
        private readonly EtatPrechargement $etat,
        private readonly MessageBusInterface $bus,
        private readonly SessionConnexionRepository $sessions,
        private readonly PeriodeRepository $periodes,
        private readonly PeriodeService $periodeService,
        private readonly SynchronisationAutomatiquePageService $synchronisation,
        private readonly PrechargeurLecturesOracle $lectures,
        private readonly PageActualisationRepository $actualisations,
        private readonly SofOracleLignesCache $oracleCache,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** Connexion d'un utilisateur ayant accès à SOF (listener LoginSuccessEvent). */
    public function surConnexion(int $utilisateurId): void
    {
        if (!$this->config->prechargementActif()) {
            return;
        }
        $plage = $this->etat->dernierePlageUtilisateur($utilisateurId) ?? $this->plageParDefaut();
        if ($plage !== null) {
            $this->marquerPlage($plage['debut'], $plage['fin'], precharge: true);
        }
        $this->bus->dispatch(new CyclePrechargementSofMessage(
            $plage['debut'] ?? null,
            $plage['fin'] ?? null,
            CyclePrechargementSofMessage::CONNEXION,
        ));
    }

    /**
     * Requête SOF d'un utilisateur avec la plage de la topbar (listener kernel.request) : la plage
     * entre dans le registre (une écriture par minute au plus) et, si elle n'a pas été préchargée
     * depuis un intervalle, un cycle est envoyé pour elle.
     */
    public function noterPlage(int $utilisateurId, string $debut, string $fin): void
    {
        if (!$this->config->prechargementActif()) {
            return;
        }
        $maintenant = $this->maintenant();
        $entree = $this->etat->plages()[Planification::clePlage($debut, $fin)] ?? null;
        $aPrecharger = Planification::plageAPrecharger($entree, $maintenant, $this->config->prechargementIntervalleSecondes());
        $vueRecente = $entree !== null && $maintenant - (int) $entree['vue_le'] < Planification::NOTE_PLAGE_SECONDES;

        $this->etat->noterPlageUtilisateur($utilisateurId, $debut, $fin);
        if ($vueRecente && !$aPrecharger) {
            return;
        }
        $this->marquerPlage($debut, $fin, precharge: $aPrecharger);
        if ($aPrecharger) {
            $this->bus->dispatch(new CyclePrechargementSofMessage($debut, $fin, CyclePrechargementSofMessage::NOUVELLE_PLAGE));
        }
    }

    /**
     * @return array{statut: string, sessions: int, envoyes: int, plages: list<array<string, mixed>>}
     */
    public function executerCycle(CyclePrechargementSofMessage $message): array
    {
        if (!$this->config->prechargementActif()) {
            return ['statut' => 'desactive', 'sessions' => 0, 'envoyes' => 0, 'plages' => []];
        }

        $verrou = $this->verrous->createLock('sof_prechargement_cycle', 300.0);
        $verrou->acquire(true);
        try {
            $maintenant = $this->maintenant();
            $chaine = $this->etat->chaine();

            // Message différé d'une ancienne chaîne (remplacée après un arrêt) : ignoré.
            if ($message->declencheur === CyclePrechargementSofMessage::CYCLE
                && $message->chaineId !== ($chaine['id'] ?? null)) {
                return ['statut' => 'ignore', 'sessions' => 0, 'envoyes' => 0, 'plages' => []];
            }

            $sessions = $this->sessions->compterActivesParRoles(Planification::ROLES_SOF, $this->horloge->now());
            if ($sessions === 0) {
                $this->etat->enregistrerChaine([
                    ...$chaine,
                    'statut' => 'arretee',
                    'motif' => 'Aucun utilisateur SOF connecté.',
                    'jusqua' => null,
                    'prochain' => null,
                    'dernier_cycle' => $maintenant,
                    'sessions' => 0,
                ]);
                $this->logger->info('Préchargement SOF : aucun utilisateur connecté, chaîne arrêtée.');

                return ['statut' => 'arrete', 'sessions' => 0, 'envoyes' => 0, 'plages' => []];
            }

            $plages = $message->debut !== null && $message->fin !== null
                ? [['debut' => $message->debut, 'fin' => $message->fin]]
                : Planification::plagesActives(
                    $this->etat->plages(),
                    $maintenant,
                    $this->config->prechargementFenetreSecondes(),
                    $this->config->prechargementPlagesMax(),
                );

            $cycleDebut = $this->horloge->now()->format(\DateTimeInterface::ATOM);
            $envoyes = 0;
            $resume = [];
            foreach ($plages as $p) {
                [$nb, $info] = $this->planifierPlage($p['debut'], $p['fin'], $cycleDebut, $maintenant);
                $envoyes += $nb;
                $resume[] = $info;
            }

            $nouvelleChaine = $message->declencheur === CyclePrechargementSofMessage::CYCLE
                || !Planification::chaineVivante($chaine, $maintenant);
            $intervalle = $this->config->prechargementIntervalleSecondes();
            $chaine = [...$chaine, 'dernier_cycle' => $maintenant, 'sessions' => $sessions, 'plages' => $resume];
            if ($nouvelleChaine) {
                $id = $message->declencheur === CyclePrechargementSofMessage::CYCLE
                    ? (string) $message->chaineId
                    : bin2hex(random_bytes(6));
                $chaine = [
                    ...$chaine,
                    'id' => $id,
                    'statut' => 'active',
                    'motif' => null,
                    'prochain' => $maintenant + $intervalle,
                    // Marge : le cycle différé peut attendre un worker occupé.
                    'jusqua' => $maintenant + $intervalle + 600,
                ];
                $this->bus->dispatch(
                    new CyclePrechargementSofMessage(null, null, CyclePrechargementSofMessage::CYCLE, $id),
                    [new DelayStamp($intervalle * 1000)],
                );
            }
            $this->etat->enregistrerChaine($chaine);

            $this->purger();

            return ['statut' => 'ok', 'sessions' => $sessions, 'envoyes' => $envoyes, 'plages' => $resume];
        } finally {
            $verrou->release();
        }
    }

    public function synchroniserPage(SynchroniserPageSofMessage $message): void
    {
        $cle = EtatPrechargement::cleUnite('page', $message->pageCode, $message->debut, $message->fin);
        $this->executerUnite($cle, fn (): array => $this->synchronisation->synchroniser(
            $message->pageCode,
            $this->plageDates($message->debut, $message->fin),
            new \DateTimeImmutable($message->lectureOracleDepuis),
        ));
    }

    public function prechargerLecture(PrechargerLectureOracleMessage $message): void
    {
        $cle = EtatPrechargement::cleUnite('lecture', $message->cible, $message->debut, $message->fin);
        $this->executerUnite($cle, fn (): array => $this->lectures->precharger(
            $message->cible,
            $message->debut,
            $message->fin,
            new \DateTimeImmutable($message->lectureOracleDepuis),
        ));
    }

    /**
     * Vue d'ensemble pour la commande sof:prechargement:etat.
     *
     * @return array{chaine: array<string, mixed>, sessions: int, plages: array<string, mixed>, unites: list<array<string, mixed>>}
     */
    public function etat(): array
    {
        // Plages du registre, plus celles du dernier cycle (un cycle lancé sur une plage précise,
        // ex. sof:prechargement:lancer --debut --fin, ne l'inscrit pas au registre).
        $plagesSuivies = [];
        foreach ([...array_values($this->etat->plages()), ...($this->etat->chaine()['plages'] ?? [])] as $p) {
            $plagesSuivies[Planification::clePlage((string) $p['debut'], (string) $p['fin'])] = [
                'debut' => (string) $p['debut'],
                'fin' => (string) $p['fin'],
            ];
        }

        $unites = [];
        foreach ($plagesSuivies as $p) {
            foreach (array_keys(SofPageOracleCatalogue::tous()) as $page) {
                $unites[] = ['type' => 'page', 'code' => $page, ...$p, 'unite' => $this->etat->unite(EtatPrechargement::cleUnite('page', $page, $p['debut'], $p['fin']))];
            }
            foreach (PrechargeurLecturesOracle::CIBLES as $cible) {
                $unites[] = ['type' => 'lecture', 'code' => $cible, ...$p, 'unite' => $this->etat->unite(EtatPrechargement::cleUnite('lecture', $cible, $p['debut'], $p['fin']))];
            }
        }

        return [
            'chaine' => $this->etat->chaine(),
            'sessions' => $this->sessions->compterActivesParRoles(Planification::ROLES_SOF, $this->horloge->now()),
            'plages' => $this->etat->plages(),
            'unites' => $unites,
        ];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function planifierPlage(string $debut, string $fin, string $cycleDebut, int $maintenant): array
    {
        $plage = $this->plageDates($debut, $fin);
        $statut = $plage->periode?->getStatut();
        $intervalle = $this->config->prechargementIntervalleSecondes();
        $envoyes = 0;

        // Écriture automatique dans PostgreSQL : périodes ouvertes seulement (sinon chaque page
        // serait sautée par SynchronisationAutomatiquePageService).
        if ($statut === StatutPeriode::OUVERTE) {
            foreach (array_keys(SofPageOracleCatalogue::tous()) as $page) {
                $cle = EtatPrechargement::cleUnite('page', $page, $debut, $fin);
                if (Planification::aSynchroniser($this->etat->unite($cle), $maintenant, $intervalle)) {
                    $this->etat->marquerEnFile($cle, $maintenant);
                    $this->bus->dispatch(new SynchroniserPageSofMessage($page, $debut, $fin, $cycleDebut));
                    ++$envoyes;
                }
            }
        }
        // Lectures Oracle directes : rien n'est écrit en base, toutes périodes.
        foreach (PrechargeurLecturesOracle::CIBLES as $cible) {
            $cle = EtatPrechargement::cleUnite('lecture', $cible, $debut, $fin);
            if (Planification::aSynchroniser($this->etat->unite($cle), $maintenant, $intervalle)) {
                $this->etat->marquerEnFile($cle, $maintenant);
                $this->bus->dispatch(new PrechargerLectureOracleMessage($cible, $debut, $fin, $cycleDebut));
                ++$envoyes;
            }
        }

        return [$envoyes, [
            'debut' => $debut,
            'fin' => $fin,
            'periode' => $statut?->libelle() ?? 'aucune',
            'pages_ecrites' => $statut === StatutPeriode::OUVERTE,
            'envoyes' => $envoyes,
        ]];
    }

    /**
     * @param callable(): array{statut: string, message: string} $action
     */
    private function executerUnite(string $cle, callable $action): void
    {
        $debut = microtime(true);
        // Tous les utilisateurs se sont déconnectés depuis le cycle : rien de plus n'est lu.
        if ($this->sessions->compterActivesParRoles(Planification::ROLES_SOF, $this->horloge->now()) === 0) {
            $this->etat->terminerUnite($cle, [
                'statut' => SynchronisationAutomatiquePageService::SAUTE,
                'message' => 'Aucun utilisateur SOF connecté.',
                'le' => $this->maintenant(),
                'duree' => 0,
            ]);

            return;
        }
        try {
            $resultat = $action();
        } catch (\Throwable $e) {
            $this->logger->warning('Préchargement SOF : {cle} en échec : {erreur}', ['cle' => $cle, 'erreur' => $e->getMessage(), 'exception' => $e]);
            $resultat = ['statut' => SynchronisationAutomatiquePageService::ERREUR, 'message' => $e->getMessage()];
        }
        $this->etat->terminerUnite($cle, [
            ...$resultat,
            'le' => $this->maintenant(),
            'duree' => (int) round(microtime(true) - $debut),
        ]);
    }

    private function marquerPlage(string $debut, string $fin, bool $precharge): void
    {
        $maintenant = $this->maintenant();
        $this->etat->modifierPlages(static function (array $plages) use ($debut, $fin, $precharge, $maintenant): array {
            $cle = Planification::clePlage($debut, $fin);
            $plages[$cle] = [
                'debut' => $debut,
                'fin' => $fin,
                'vue_le' => $maintenant,
                'precharge_le' => $precharge ? $maintenant : ($plages[$cle]['precharge_le'] ?? null),
            ];

            return $plages;
        });
    }

    /** Même règle que PlageActiveValueResolver : la période est le mois de la date de fin. */
    private function plageDates(string $debut, string $fin): PlageDates
    {
        $dateFin = new \DateTimeImmutable($fin);

        return new PlageDates(
            new \DateTimeImmutable($debut),
            $dateFin,
            $this->periodes->trouver((int) $dateFin->format('Y'), (int) $dateFin->format('n')),
        );
    }

    /**
     * Plage par défaut d'un utilisateur sans historique : mois de la période en cours, jusqu'à
     * sa date de situation (comme PlageActiveValueResolver sans en-têtes).
     *
     * @return array{debut: string, fin: string}|null
     */
    private function plageParDefaut(): ?array
    {
        $id = $this->periodeService->periodeCourante()['periode_id'] ?? null;
        $periode = $id !== null ? $this->periodes->find((int) $id) : null;
        if (!$periode instanceof Periode) {
            return null;
        }
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $periode->getExercice()->getAnnee(), $periode->getMois()));
        $fin = $periode->getDateSituation() ?? $debut->modify('last day of this month');

        return ['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')];
    }

    private function purger(): void
    {
        try {
            $this->oracleCache->purger();
            $this->etat->purger();
            $this->actualisations->supprimerAutomatiquesSansEcart(
                SynchronisationAutomatiquePageService::AUTEUR,
                SynchronisationAutomatiquePageService::MESSAGE_SANS_ECART,
                $this->horloge->now()->modify(self::CONSERVATION_JOBS_SANS_ECART),
            );
        } catch (\Throwable $e) {
            $this->logger->warning('Préchargement SOF : purge en échec : {erreur}', ['erreur' => $e->getMessage(), 'exception' => $e]);
        }
    }

    private function maintenant(): int
    {
        return $this->horloge->now()->getTimestamp();
    }
}
