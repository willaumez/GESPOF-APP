<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Page\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleLectureDirecteService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageActualisationRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Page\OracleSnapshot;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageActualisation;
use App\Module\ServiceOperationsFinancieres\Entite\Page\PageSnapshot;
use App\Module\ServiceOperationsFinancieres\Message\ActualiserPageMessage;
use App\Module\ServiceOperationsFinancieres\Message\RelireOraclePageMessage;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use App\Shared\Config\AppConfig;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Actualiser page-scopé : Oracle → métier → PG, avec progression.
 *
 * Le POST crée le job (sof_page_actualisation) et envoie ActualiserPageMessage sur le transport
 * Messenger `sof_long` : le calcul tourne dans un worker (`messenger:consume sof_long`), le front
 * suit la progression via GET /api/v1/sof/pages/actualisations/{id}.
 */
final class PageActualisationService
{
    /** Délai max d'attente du verrou anti-doublon (création du job, quelques ms en pratique). */
    private const VERROU_TTL_SECONDES = 30.0;

    /** Une étape (une lecture Oracle sans délai OCI, ou la synthèse) au-delà = worker tué ou Oracle figé. */
    private const DELAI_ETAPE_BLOQUEE_SECONDES = 20 * 60;

    /** Garde-fou global, même si les étapes avancent. */
    private const DELAI_JOB_BLOQUE_SECONDES = 60 * 60;

    /**
     * Onglets de la page Situation des RAP, repris dans le dialog Actualiser (clé = valeur de `bloc`).
     *
     * @var array<string, array{cle: string, libelle: string, colonnes: list<array{cle: string, libelle: string}>}>
     */
    private const ONGLETS_RAP = [
        'BOP' => [
            'cle' => 'bop',
            'libelle' => 'i. RAP mode BOP',
            'colonnes' => [
                ['cle' => 'ordonnance', 'libelle' => 'Ordonnance'],
                ['cle' => 'n_lig', 'libelle' => 'N° ligne'],
                ['cle' => 'ex', 'libelle' => 'Ex.'],
                ['cle' => 'libelle', 'libelle' => 'Objet / Nom'],
            ],
        ],
        'CDEL' => [
            'cle' => 'cdel',
            'libelle' => 'ii. Crédits délégués',
            'colonnes' => [
                ['cle' => 'n_ad', 'libelle' => 'N° AD'],
                ['cle' => 'aagest', 'libelle' => 'AAGEST'],
                ['cle' => 'c_bop', 'libelle' => 'BOP'],
                ['cle' => 'c_uo', 'libelle' => 'UO'],
                ['cle' => 'libelle', 'libelle' => 'Libellé'],
            ],
        ],
    ];

    /** Onglets de la page Exécution des dépenses repris dans le dialog Actualiser (clé = bloc du payload). */
    private const ONGLETS_EXECUTION_DEPENSES = [
        'titres_natures' => 'Titres et natures',
        'missions' => 'Missions et programmes',
        'titres' => 'Titres',
        'controles' => 'Contrôles',
    ];

    private const MESSAGE_COMPARAISON_ABANDONNEE = 'Comparaison non validée depuis plus d’un cycle — remplacée par la synchronisation automatique.';

    private const MESSAGE_WORKER_ABSENT = 'Actualisation non démarrée après 90 s : aucun worker Messenger disponible '
        .'(messenger:consume sof_long arrêté, ou occupé par d\'autres traitements longs). '
        .'En dev : scripts\dev.ps1 ou `symfony server:start -d`, puis relancez Actualiser.';

    public function __construct(
        private readonly PageActualisationRepository $actualisationRepository,
        private readonly PageSnapshotRepository $pageSnapshotRepository,
        private readonly OracleSnapshotRepository $oracleSnapshotRepository,
        private readonly PageSnapshotLecteur $pageSnapshotLecteur,
        private readonly PageMetierBridge $pageMetierBridge,
        private readonly OracleLectureDirecteService $oracleLecture,
        private readonly RapprochementService $rapprochementService,
        private readonly ComptesExtractionPrerequis $comptesExtractionPrerequis,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $messageBus,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        private readonly AppConfig $config,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function lireDonnees(string $pageCode, PlageDates $plage): array
    {
        if (!SofPageOracleCatalogue::connu($pageCode)) {
            throw new DonneesInvalidesException(sprintf('Page inconnue : %s', $pageCode));
        }

        $blocageComptes = $this->comptesExtractionPrerequis->messagePourPage($pageCode);

        // Pages métier Postgres : lecture directe (pas sof_page_snapshot — réservé au cache Oracle).
        if (\in_array($pageCode, [
            SofPageOracleCatalogue::RECETTES_DOUANES_ANNUELLE,
            SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT,
            SofPageOracleCatalogue::RECETTES_PETROLE_BEAC,
            SofPageOracleCatalogue::RECETTES_PETROLE_DRPHP,
        ], true)) {
            $payload = $this->pageMetierBridge->calculer(
                $pageCode,
                $plage,
                $plage->periode?->getId(),
            );

            if ($pageCode === SofPageOracleCatalogue::RECETTES_DOUANES_ANNUELLE) {
                $mois = $payload['mois_enregistres'] ?? [];
                $ok = \is_array($mois) && $mois !== [];
                $message = $ok
                    ? null
                    : (string) ($payload['message'] ?? 'Aucun mois enregistré pour cet exercice.');
            } else {
                $lignes = $payload['lignes'] ?? [];
                $ok = \is_array($lignes) && $lignes !== [];
                $message = $ok
                    ? null
                    : match ($pageCode) {
                        SofPageOracleCatalogue::RECETTES_PETROLE_BEAC => (string) (
                            $payload['message'] ?? 'Aucun récapitulatif BEAC — Actualiser puis Valider.'
                        ),
                        SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT => 'Aucun rapprochement enregistré pour cette période — Actualiser pour charger Oracle.',
                        default => (string) ($payload['message'] ?? 'Aucune donnée enregistrée — Actualiser puis Valider.'),
                    };
            }

            if ($blocageComptes !== null) {
                $message = $blocageComptes;
                if (!$ok) {
                    // Sans comptes, Actualiser échouerait : ne pas pousser vers cette action.
                    $ok = false;
                }
            }

            return [
                'statut' => $ok ? 'ok' : 'vide',
                'page_code' => $pageCode,
                'plage' => ['debut' => $plage->debutIso(), 'fin' => $plage->finIso()],
                'periode_id' => $plage->periode?->getId(),
                'extrait_le' => $ok ? (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM) : null,
                'presets' => SofPageOracleCatalogue::presets($pageCode),
                'message' => $message,
                'payload' => $ok ? $payload : null,
            ];
        }

        $res = $this->pageSnapshotLecteur->lire($pageCode, $plage);
        if ($blocageComptes !== null && ($res['statut'] ?? '') === 'vide') {
            $res['message'] = $blocageComptes;
        }

        return $res;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * $relireOracle = false : une lecture Oracle de moins de SOF_SYNC_FRESHNESS minutes (préchargement,
     * autre page) est réutilisée. true (« Relire Oracle maintenant ») : Oracle est relu pour chaque preset.
     *
     * @return array<string, mixed>
     */
    public function lancer(string $pageCode, PlageDates $plage, ?Utilisateur $user = null, bool $relireOracle = false): array
    {
        $this->exigerPageConnue($pageCode);
        $blocageComptes = $this->comptesExtractionPrerequis->messagePourPage($pageCode);
        if ($blocageComptes !== null) {
            throw new DonneesInvalidesException($blocageComptes);
        }

        // Verrou page + plage : deux clics (ou deux agents) simultanés ne créent qu'un seul job ;
        // le second reçoit l'id du job déjà en cours.
        return $this->sousVerrouPage($pageCode, $plage, function () use ($pageCode, $plage, $user, $relireOracle): array {
            $enCours = $this->jobOuvertReutilisable($pageCode, $plage, $relireOracle);
            if ($enCours instanceof PageActualisation) {
                return $this->serialiser($enCours);
            }

            $job = $this->creerJob($pageCode, $plage, $user?->getUserIdentifier());
            $id = (int) $job->getId();
            $this->messageBus->dispatch($relireOracle ? new RelireOraclePageMessage($id) : new ActualiserPageMessage($id));

            return $this->serialiser($job);
        });
    }

    /**
     * Préchargement : crée le job d'une synchronisation automatique (exécutée ensuite par l'appelant,
     * dans son worker), ou null si la page a déjà une actualisation en cours, ou une comparaison
     * à valider depuis moins d'un cycle (SOF_SYNC_INTERVAL). Au-delà, la comparaison est considérée
     * comme abandonnée (« Plus tard » sans retour) : elle est close et la page est synchronisée.
     */
    public function creerJobAutomatique(string $pageCode, PlageDates $plage, string $auteur): ?PageActualisation
    {
        $this->exigerPageConnue($pageCode);

        return $this->sousVerrouPage($pageCode, $plage, function () use ($pageCode, $plage, $auteur): ?PageActualisation {
            $ouvert = $this->jobOuvertReutilisable($pageCode, $plage, false);
            if ($ouvert instanceof PageActualisation && $this->comparaisonAbandonnee($ouvert)) {
                $ouvert->echouer(self::MESSAGE_COMPARAISON_ABANDONNEE);
                $this->em->flush();
                $ouvert = null;
            }
            if ($ouvert instanceof PageActualisation) {
                return null;
            }

            return $this->creerJob($pageCode, $plage, $auteur);
        });
    }

    /**
     * Nombre d'écarts (nouveaux + modifiés + absents) d'un résultat de comparaison, ou null si
     * le résultat n'a pas de résumé.
     *
     * @param array<string, mixed>|null $resultat
     */
    public static function nombreEcarts(?array $resultat): ?int
    {
        $resume = $resultat['tableau']['resume'] ?? null;
        if (!\is_array($resume)) {
            return null;
        }

        return (int) ($resume['nouveaux'] ?? 0)
            + (int) ($resume['modifies'] ?? 0)
            + (int) ($resume['absents'] ?? 0);
    }

    /**
     * @template T
     *
     * @param callable(): T $action
     *
     * @return T
     */
    private function sousVerrouPage(string $pageCode, PlageDates $plage, callable $action): mixed
    {
        $verrou = $this->verrous->createLock(
            sprintf('sof_page_actualisation:%s:%s:%s', $pageCode, $plage->debutIso(), $plage->finIso()),
            self::VERROU_TTL_SECONDES,
        );
        $verrou->acquire(true);
        try {
            return $action();
        } finally {
            $verrou->release();
        }
    }

    /**
     * Job en cours ou à valider à suivre au lieu d'en créer un. Un job bloqué ou obsolète est
     * passé en erreur ; un job à valider aussi quand l'utilisateur demande de relire Oracle.
     */
    /**
     * Comparaison « à valider » laissée ouverte depuis au moins un cycle de préchargement : son
     * auteur ne l'a pas validée, et ses chiffres ont déjà été dépassés par Oracle.
     */
    private function comparaisonAbandonnee(PageActualisation $job): bool
    {
        if ($job->getEtat() !== PageActualisation::ETAT_A_VALIDER) {
            return false;
        }
        // Début de l'étape « validation » (entrée en « à valider »), sinon création du job.
        $depuis = $job->getDebutEtapeCourante() ?? $job->getCreeLe();

        return (new \DateTimeImmutable())->getTimestamp() - $depuis->getTimestamp()
            >= $this->config->prechargementIntervalleSecondes();
    }

    private function jobOuvertReutilisable(string $pageCode, PlageDates $plage, bool $relireOracle): ?PageActualisation
    {
        $enCours = $this->actualisationRepository->enCoursPourPage($pageCode, $plage->debut, $plage->fin);
        if (!$enCours instanceof PageActualisation) {
            return null;
        }
        if ($enCours->getEtat() === PageActualisation::ETAT_A_VALIDER) {
            if ($relireOracle) {
                $enCours->echouer('Remplacé par une relecture Oracle.');
                $this->em->flush();

                return null;
            }
            if (!$this->resultatObsolete($enCours)) {
                return $enCours;
            }
            // Résultat calculé avec un ancien format (sans onglets) : on repart sur un job neuf.
            $enCours->echouer('Résultat obsolète — actualisation relancée.');
            $this->em->flush();

            return null;
        }
        if ($this->estJobBloque($enCours)) {
            // Worker jamais démarré / planté : libérer le job pour en relancer un.
            $enCours->echouer($this->messageBlocage($enCours));
            $this->em->flush();

            return null;
        }

        return $enCours;
    }

    private function creerJob(string $pageCode, PlageDates $plage, ?string $auteur): PageActualisation
    {
        $job = new PageActualisation(
            $pageCode,
            $plage->debut,
            $plage->fin,
            $plage->periode?->getId(),
            $auteur,
            SofPageOracleCatalogue::etapesActualisation($pageCode),
        );
        $this->em->persist($job);
        $this->em->flush();

        return $job;
    }

    private function exigerPageConnue(string $pageCode): void
    {
        if (!SofPageOracleCatalogue::connu($pageCode)) {
            throw new DonneesInvalidesException(sprintf('Page inconnue : %s', $pageCode));
        }
    }

    /**
     * $relireOracle : relit Oracle pour chaque preset (« Relire Oracle maintenant »).
     * $lectureOracleDepuis (cycle de préchargement) : seules les lectures faites depuis cette date
     * sont réutilisées (un preset partagé par plusieurs pages n'est lu qu'une fois par cycle) ;
     * sinon, une lecture de moins de SOF_SYNC_FRESHNESS minutes est réutilisée.
     */
    public function executer(int $actualisationId, bool $relireOracle = false, ?\DateTimeImmutable $lectureOracleDepuis = null): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);

        $job = $this->exiger($actualisationId);
        if ($job->getEtat() !== PageActualisation::ETAT_EN_COURS) {
            return;
        }

        $pageCode = $job->getPageCode();
        $plage = new PlageDates($job->getDateDebut(), $job->getDateFin(), null);
        $periodeId = $job->getPeriodeId();
        $presets = SofPageOracleCatalogue::presets($pageCode);
        $importsResume = [];

        try {
            $nb = \count($presets);
            $oracleUp = $nb === 0 || $this->oracleJoignable();
            // Imports : 8 → 70 % ; synthèse : 72 → 88 % ; A_VALIDER : 90 %.
            $importDebut = 8;
            $importFin = 70;

            // État Postgres AVANT extract (sinon RAP / snapshots Oracle = déjà écrasés).
            $payloadActuel = $this->pageMetierBridge->calculer($pageCode, $plage, $periodeId, false);

            if ($nb === 0) {
                $job->progresser(
                    'agregation',
                    25,
                    $pageCode === SofPageOracleCatalogue::RECETTES_DOUANES_ANNUELLE
                        ? 'Agrégation des mois enregistrés…'
                        : 'Préparation des données…',
                    'en_cours',
                );
                $this->em->flush();
                $job->progresser('agregation', 55, 'Préparation terminée.', 'ok');
                $this->em->flush();
            } else {
                if (!$oracleUp) {
                    $job->progresser(
                        'import:'.$presets[0],
                        $importDebut,
                        'Oracle injoignable (TCP) — poursuite avec snapshots Postgres…',
                    );
                    $this->em->flush();
                }

                foreach ($presets as $i => $preset) {
                    $this->em->refresh($job);
                    if ($job->getEtat() !== PageActualisation::ETAT_EN_COURS) {
                        return;
                    }

                    $codeEtape = 'import:'.$preset;
                    $pctDebut = $importDebut + (int) floor(($i / max(1, $nb)) * ($importFin - $importDebut));
                    $pctFin = $importDebut + (int) floor((($i + 1) / max(1, $nb)) * ($importFin - $importDebut));
                    $existant = $this->oracleSnapshotRepository->trouver($preset, $plage->debut, $plage->fin);

                    // Lecture Oracle récente (préchargement, autre page) : pas de nouvelle extraction,
                    // sauf « Relire Oracle maintenant ».
                    $reutilisable = $existant instanceof OracleSnapshot && ($lectureOracleDepuis instanceof \DateTimeImmutable
                        ? $existant->getExtraitLe() >= $lectureOracleDepuis
                        : $this->lectureOracleFraiche($existant->getExtraitLe()));
                    if (!$relireOracle && $reutilisable) {
                        $job->progresser(
                            $codeEtape,
                            $pctFin,
                            sprintf(
                                '%s — Oracle lu à %s, réutilisé (%d lignes).',
                                SofPageOracleCatalogue::libellePreset($preset),
                                $existant->getExtraitLe()->format('H:i'),
                                $existant->getNbLignes(),
                            ),
                            'ok',
                        );
                        $this->em->flush();
                        $importsResume[] = [
                            'preset' => $preset,
                            'libelle' => SofPageOracleCatalogue::libellePreset($preset),
                            'nb_lignes' => $existant->getNbLignes(),
                            'source' => 'oracle_recent',
                        ];
                        continue;
                    }

                    if (!$oracleUp) {
                        $nbLignes = $existant instanceof OracleSnapshot ? $existant->getNbLignes() : 0;
                        $job->progresser(
                            $codeEtape,
                            $pctFin,
                            $existant instanceof OracleSnapshot
                                ? sprintf('%s — snapshot Postgres conservé (%d lignes).', SofPageOracleCatalogue::libellePreset($preset), $nbLignes)
                                : sprintf('%s — aucun snapshot Postgres.', SofPageOracleCatalogue::libellePreset($preset)),
                            'ok',
                        );
                        $this->em->flush();
                        $importsResume[] = [
                            'preset' => $preset,
                            'libelle' => SofPageOracleCatalogue::libellePreset($preset),
                            'nb_lignes' => $nbLignes,
                            'source' => $existant instanceof OracleSnapshot ? 'postgres' : 'vide',
                        ];
                        continue;
                    }

                    $job->progresser(
                        $codeEtape,
                        $pctDebut,
                        sprintf('Lecture Oracle en cours (%d/%d)…', $i + 1, $nb),
                    );
                    $this->em->flush();

                    // Point intermédiaire avant l’appel bloquant (sinon barre figée à 5 %).
                    $pctMilieu = (int) floor(($pctDebut + $pctFin) / 2);
                    if ($pctMilieu > $pctDebut) {
                        $job->progresser(
                            $codeEtape,
                            $pctMilieu,
                            sprintf('Extraction %s…', SofPageOracleCatalogue::libellePreset($preset)),
                        );
                        $this->em->flush();
                    }

                    try {
                        // Cycle : relecture (le cache sert si un autre worker vient de lire ce preset).
                        $data = $this->oracleLecture->lireToutes($preset, $plage, true, $relireOracle || $lectureOracleDepuis !== null);
                        $lignes = $data['lignes'] ?? [];
                        $extraitLe = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, (string) $data['extrait_le']);
                        $depuisCache = $data['source'] === 'cache_oracle' && $extraitLe instanceof \DateTimeImmutable;
                        $this->persisterOracleSnapshot($preset, $plage, $lignes, $depuisCache ? $extraitLe : null);
                        $job->progresser(
                            $codeEtape,
                            max($pctFin, $pctMilieu + 1),
                            $depuisCache
                                ? sprintf('Oracle lu à %s, réutilisé (%d lignes).', $extraitLe->format('H:i'), \count($lignes))
                                : sprintf('%d lignes extraites.', \count($lignes)),
                            'ok',
                        );
                        $this->em->flush();
                        $importsResume[] = [
                            'preset' => $preset,
                            'libelle' => SofPageOracleCatalogue::libellePreset($preset),
                            'nb_lignes' => \count($lignes),
                            'source' => $data['source'],
                        ];
                    } catch (\Throwable $e) {
                        // Erreur SQL (EntityManager fermé) : rien ne peut plus être enregistré pour ce job.
                        if (!$this->em->isOpen()) {
                            throw $e;
                        }
                        $existant = $this->oracleSnapshotRepository->trouver($preset, $plage->debut, $plage->fin);
                        $nbLignes = $existant instanceof OracleSnapshot ? $existant->getNbLignes() : 0;
                        $job->progresser(
                            $codeEtape,
                            $pctFin,
                            $existant instanceof OracleSnapshot
                                ? sprintf('%s injoignable — snapshot conservé (%d lignes).', SofPageOracleCatalogue::libellePreset($preset), $nbLignes)
                                : sprintf('%s en échec : %s', SofPageOracleCatalogue::libellePreset($preset), $e->getMessage()),
                            $existant instanceof OracleSnapshot ? 'ok' : 'erreur',
                        );
                        $this->em->flush();
                        $importsResume[] = [
                            'preset' => $preset,
                            'libelle' => SofPageOracleCatalogue::libellePreset($preset),
                            'nb_lignes' => $nbLignes,
                            'source' => $existant instanceof OracleSnapshot ? 'postgres' : 'echec',
                            'erreur' => $e->getMessage(),
                        ];
                    }
                }
            }

            $job->progresser(PageActualisation::ETAPE_SYNTHESE, 72, 'Synthèse métier…');
            $this->em->flush();

            // Relecture après extract (cache mémoire + snapshots PG mis à jour).
            $this->pageMetierBridge->invaliderCachesLecture();
            $payloadNouveau = $this->pageMetierBridge->calculer($pageCode, $plage, $periodeId, true);
            $job->progresser(PageActualisation::ETAPE_SYNTHESE, 80, 'Comparaison avec Postgres…');
            $this->em->flush();
            $job->progresser(PageActualisation::ETAPE_SYNTHESE, 88, 'Préparation de la validation…', 'ok');
            $this->em->flush();

            $resume = $this->resumerPayload(
                $pageCode,
                $payloadNouveau,
                $payloadActuel,
                $importsResume,
                $plage,
            );
            $nbEcarts = (int) self::nombreEcarts($resume);
            $job->attendreValidation(
                $resume,
                $nbEcarts > 0
                    ? 'Chargement terminé — validez pour enregistrer les écarts.'
                    : 'Chargement terminé — aucun écart, rien à enregistrer.',
            );
            $this->em->flush();
        } catch (\Throwable $e) {
            $this->echouerSiPossible($job, $e);
            throw $e;
        }
    }

    /**
     * Passe le job en erreur. Après une erreur SQL, l'EntityManager est fermé : on ne tente
     * pas de flush (qui lèverait « EntityManager is closed » et masquerait l'erreur d'origine) ;
     * l'appelant d'un worker repasse le job en erreur sur un EntityManager neuf.
     */
    private function echouerSiPossible(PageActualisation $job, \Throwable $e): void
    {
        if (!$this->em->isOpen()) {
            return;
        }
        $job->echouer($e->getMessage());
        $this->em->flush();
    }

    /**
     * Confirme l’enregistrement Postgres après aperçu (bouton Valider).
     *
     * @return array<string, mixed>
     */
    public function valider(int $id, bool $force = false): array
    {
        $job = $this->exiger($id);
        if ($job->getEtat() !== PageActualisation::ETAT_A_VALIDER) {
            throw new DonneesInvalidesException(sprintf(
                'Actualisation #%d non validable (état %s).',
                $id,
                $job->getEtat(),
            ));
        }

        $pageCode = $job->getPageCode();
        $plage = new PlageDates($job->getDateDebut(), $job->getDateFin(), null);
        $periodeId = $job->getPeriodeId();
        $presets = SofPageOracleCatalogue::presets($pageCode);

        try {
            $nbEcarts = self::nombreEcarts($job->getResultat());

            // Rien de nouveau / modifié / absent → pas d’écriture métier (sauf force).
            if ($nbEcarts === 0 && !$force) {
                $job->terminerOk('Aucun écart — rien à enregistrer.');
                $this->em->flush();

                return $this->serialiser($job);
            }

            $job->progresser(PageActualisation::ETAPE_VALIDATION, 95, 'Enregistrement Postgres…');
            $this->em->flush();

            // Persistance métier (lots / rapprochement / …) puis snapshot page pour relecture PG.
            $payload = $this->pageMetierBridge->persisterApresActualiser($pageCode, $plage, $periodeId);

            $ancien = $this->pageSnapshotRepository->trouver($pageCode, $plage->debut, $plage->fin);
            if ($ancien instanceof PageSnapshot) {
                $this->em->remove($ancien);
                $this->em->flush();
            }

            $this->persisterPageSnapshot($pageCode, $plage, $periodeId, $presets, $payload);
            $job->terminerOk($force && $nbEcarts === 0
                ? 'Enregistrement forcé.'
                : 'Données enregistrées.');
            $this->em->flush();

            return $this->serialiser($job);
        } catch (\Throwable $e) {
            $this->echouerSiPossible($job, $e);
            throw $e;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function statut(int $id): array
    {
        $job = $this->exiger($id);
        if ($this->estJobBloque($job)) {
            $job->echouer($this->messageBlocage($job));
            $this->em->flush();
        }

        return $this->serialiser($job);
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function persisterOracleSnapshot(string $preset, PlageDates $plage, array $lignes, ?\DateTimeImmutable $extraitLe = null): void
    {
        // Deux pages qui partagent un preset (synchronisations en parallèle) l'enregistrent en même
        // temps : sans verrou, la seconde insère une ligne déjà créée (contrainte unique preset +
        // plage) et ferme l'EntityManager. Sous verrou, la seconde relit la ligne et la met à jour.
        $verrou = $this->verrous->createLock(
            sprintf('sof_oracle_snapshot:%s:%s:%s', $preset, $plage->debutIso(), $plage->finIso()),
            self::VERROU_TTL_SECONDES,
        );
        $verrou->acquire(true);
        try {
            $existant = $this->oracleSnapshotRepository->trouver($preset, $plage->debut, $plage->fin);
            if ($existant instanceof OracleSnapshot) {
                $existant->remplacerLignes($lignes, null, $extraitLe);
            } else {
                $snapshot = new OracleSnapshot($preset, $plage->debut, $plage->fin, $lignes);
                if ($extraitLe instanceof \DateTimeImmutable) {
                    $snapshot->remplacerLignes($lignes, null, $extraitLe);
                }
                $this->em->persist($snapshot);
            }
            $this->em->flush();
        } finally {
            $verrou->release();
        }
    }

    /** Lecture Oracle de moins de SOF_SYNC_FRESHNESS minutes : réutilisable sans relire Oracle. */
    private function lectureOracleFraiche(\DateTimeImmutable $extraitLe): bool
    {
        return (new \DateTimeImmutable())->getTimestamp() - $extraitLe->getTimestamp() < $this->config->oracleFraicheurSecondes();
    }

    /**
     * @param list<string>             $presets
     * @param array<string, mixed>     $payload
     */
    private function persisterPageSnapshot(
        string $pageCode,
        PlageDates $plage,
        ?int $periodeId,
        array $presets,
        array $payload,
    ): void {
        $snap = $this->pageSnapshotRepository->trouver($pageCode, $plage->debut, $plage->fin);
        if (!$snap instanceof PageSnapshot) {
            $snap = new PageSnapshot($pageCode, $plage->debut, $plage->fin, $presets, $periodeId);
            $this->em->persist($snap);
        }
        $snap->enregistrerOk($payload, $presets, $periodeId);
        $this->em->flush();
    }

    /** Un job « À valider » d'une page à onglets sans `tableaux` a été calculé avec l'ancien format. */
    private function resultatObsolete(PageActualisation $job): bool
    {
        if (!$this->aOngletsComparaison($job->getPageCode())) {
            return false;
        }

        return !isset($job->getResultat()['tableaux']);
    }

    /** Jamais pris par un worker, ou arrêté en cours de route : deux causes, deux messages. */
    private function messageBlocage(PageActualisation $job): string
    {
        return $job->getProgression() === 0 && $job->getEtape() === null
            ? self::MESSAGE_WORKER_ABSENT
            : 'Actualisation bloquée (Oracle injoignable ou worker interrompu). Relancez Actualiser.';
    }

    private function estJobBloque(PageActualisation $job): bool
    {
        if ($job->getEtat() !== PageActualisation::ETAT_EN_COURS) {
            return false;
        }
        $maintenant = (new \DateTimeImmutable())->getTimestamp();
        $age = $maintenant - $job->getCreeLe()->getTimestamp();
        // Sans aucune étape après 90 s = message jamais pris par un worker Messenger.
        if ($job->getProgression() === 0 && $job->getEtape() === null && $age >= 90) {
            return true;
        }
        // Une page enchaîne plusieurs lectures Oracle (jusqu'à 5) : le délai porte sur l'étape courante.
        $debutEtape = $job->getDebutEtapeCourante();
        if ($debutEtape instanceof \DateTimeImmutable
            && $maintenant - $debutEtape->getTimestamp() >= self::DELAI_ETAPE_BLOQUEE_SECONDES) {
            return true;
        }

        return $age >= self::DELAI_JOB_BLOQUE_SECONDES;
    }

    /**
     * Sonde TCP rapide (3 s) avant extract live — évite un hang OCI de plusieurs minutes.
     */
    private function oracleJoignable(): bool
    {
        $cible = $this->config->oracleHotePort();
        if ($cible === null) {
            return true;
        }
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($cible['hote'], $cible['port'], $errno, $errstr, 3.0);
        if (\is_resource($fp)) {
            fclose($fp);

            return true;
        }

        return false;
    }

    private function exiger(int $id): PageActualisation
    {
        $job = $this->actualisationRepository->find($id);
        if (!$job instanceof PageActualisation) {
            throw new DonneesInvalidesException(sprintf('Actualisation #%d introuvable.', $id));
        }

        return $job;
    }

    /**
     * @param list<array<string, mixed>> $importsResume
     * @param array<string, mixed>       $payloadNouveau
     * @param array<string, mixed>       $payloadActuel
     *
     * @return array<string, mixed>
     */
    private function resumerPayload(
        string $pageCode,
        array $payloadNouveau,
        array $payloadActuel,
        array $importsResume,
        PlageDates $plage,
    ): array {
        $lignesNouvelles = $this->normaliserLignesComparaison(
            $pageCode,
            $this->extraireLignesBrutes($payloadNouveau, $importsResume, $plage, prefererSnapshots: true),
        );
        $lignesActuelles = $this->normaliserLignesComparaison(
            $pageCode,
            $this->extraireLignesBrutes($payloadActuel, [], $plage, prefererSnapshots: false),
        );

        $resultat = [
            'page_code' => $pageCode,
            'tableau' => $this->construireTableauComparaison($pageCode, $lignesNouvelles, $lignesActuelles),
        ];

        $onglets = match ($pageCode) {
            SofPageOracleCatalogue::EXECUTION_RAP => $this->ongletsRap($lignesNouvelles, $lignesActuelles),
            SofPageOracleCatalogue::EXECUTION_DEPENSES => $this->ongletsExecutionDepenses($payloadNouveau, $payloadActuel),
            default => null,
        };
        if ($onglets !== null) {
            $resultat['tableaux'] = $onglets;
            // Le tableau fusionné ne sait pas comparer ces blocs : la décision Valider suit les onglets.
            $resume = ['nouveaux' => 0, 'modifies' => 0, 'identiques' => 0, 'absents' => 0];
            foreach ($onglets as $o) {
                foreach ($resume as $k => $v) {
                    $resume[$k] = $v + (int) ($o['tableau']['resume'][$k] ?? 0);
                }
            }
            $resultat['tableau']['resume'] = $resume;
        }

        return $resultat;
    }

    /** Pages dont le dialog Actualiser présente un tableau par onglet de la page. */
    private function aOngletsComparaison(string $pageCode): bool
    {
        return \in_array($pageCode, [
            SofPageOracleCatalogue::EXECUTION_RAP,
            SofPageOracleCatalogue::EXECUTION_DEPENSES,
        ], true);
    }

    /**
     * i. RAP mode BOP · ii. Crédits délégués.
     *
     * @param list<array<string, mixed>> $lignesNouvelles
     * @param list<array<string, mixed>> $lignesActuelles
     *
     * @return list<array{cle: string, libelle: string, tableau: array<string, mixed>}>
     */
    private function ongletsRap(array $lignesNouvelles, array $lignesActuelles): array
    {
        $onglets = [];
        foreach (self::ONGLETS_RAP as $bloc => $def) {
            $filtre = static fn (array $l): bool => ($l['bloc'] ?? '') === $bloc;
            $onglets[] = [
                'cle' => $def['cle'],
                'libelle' => $def['libelle'],
                'tableau' => $this->construireTableauComparaison(
                    SofPageOracleCatalogue::EXECUTION_RAP,
                    array_values(array_filter($lignesNouvelles, $filtre)),
                    array_values(array_filter($lignesActuelles, $filtre)),
                    $def['colonnes'],
                ),
            ];
        }

        return $onglets;
    }

    /**
     * Titres et natures · Missions et programmes · Titres · Contrôles.
     * « Hors ordonnances » n'est pas dans le payload (requête paginée dédiée) : pas d'onglet.
     *
     * @param array<string, mixed> $payloadNouveau
     * @param array<string, mixed> $payloadActuel
     *
     * @return list<array{cle: string, libelle: string, tableau: array<string, mixed>}>
     */
    private function ongletsExecutionDepenses(array $payloadNouveau, array $payloadActuel): array
    {
        $onglets = [];
        foreach (self::ONGLETS_EXECUTION_DEPENSES as $bloc => $libelle) {
            $estControles = $bloc === 'controles';
            $normaliser = fn (array $payload): array => $estControles
                ? $this->lignesControlesExecution($payload)
                : $this->lignesEtatExecution($payload, $bloc);

            $onglets[] = [
                'cle' => $bloc,
                'libelle' => $libelle,
                'tableau' => $this->construireTableauComparaison(
                    SofPageOracleCatalogue::EXECUTION_DEPENSES,
                    $normaliser($payloadNouveau),
                    $normaliser($payloadActuel),
                    $estControles
                        ? [
                            ['cle' => 'niveau', 'libelle' => 'Niveau'],
                            ['cle' => 'code_controle', 'libelle' => 'Contrôle'],
                            ['cle' => 'libelle', 'libelle' => 'Message'],
                        ]
                        : [
                            ['cle' => 'code_ligne', 'libelle' => 'Code'],
                            ['cle' => 'libelle', 'libelle' => 'Libellé'],
                            ['cle' => 'dotation', 'libelle' => 'Dotation'],
                            ['cle' => 'regl_total', 'libelle' => 'Règlements'],
                        ],
                    $estControles ? null : 'Ordonnancé',
                ),
            ];
        }

        return $onglets;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<array<string, mixed>>
     */
    private function lignesEtatExecution(array $payload, string $bloc): array
    {
        $out = [];
        foreach (($payload[$bloc]['lignes'] ?? []) as $l) {
            if (!\is_array($l)) {
                continue;
            }
            $code = trim((string) ($l['code'] ?? ''));
            $libelle = trim((string) ($l['libelle'] ?? ''));
            if ($code === '' && $libelle === '') {
                continue;
            }
            $montants = [];
            foreach (['dotation', 'ordonne', 'regl_ex', 'regl_ant', 'instances_ant'] as $k) {
                $montants[] = number_format((float) ($l[$k] ?? 0), 2, '.', '');
            }
            $out[] = [
                'code' => $code !== '' ? $code : $libelle,
                'code_ligne' => $code,
                'libelle' => $libelle !== '' ? $libelle : $code,
                'montant' => (string) ($l['ordonne'] ?? '0'),
                'dotation' => (string) ($l['dotation'] ?? '0'),
                'regl_total' => (string) ($l['total_reglements'] ?? '0'),
                '_signature' => implode('|', $montants),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<array<string, mixed>>
     */
    private function lignesControlesExecution(array $payload): array
    {
        $out = [];
        foreach (($payload['controles']['controles'] ?? []) as $c) {
            if (!\is_array($c)) {
                continue;
            }
            $code = trim((string) ($c['code'] ?? ''));
            $message = trim((string) ($c['message'] ?? ''));
            if ($code === '' && $message === '') {
                continue;
            }
            $out[] = [
                'code' => $code.'|'.$message,
                'code_controle' => $code,
                'niveau' => (string) ($c['niveau'] ?? ''),
                'libelle' => $message,
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed>       $payload
     * @param list<array<string, mixed>> $importsResume
     *
     * @return list<array<string, mixed>>
     */
    private function extraireLignesBrutes(
        array $payload,
        array $importsResume,
        PlageDates $plage,
        bool $prefererSnapshots,
    ): array {
        /** @var list<array<string, mixed>> $brutes */
        $brutes = [];

        if (isset($payload['lignes']) && \is_array($payload['lignes']) && $payload['lignes'] !== []) {
            foreach ($payload['lignes'] as $l) {
                if (\is_array($l)) {
                    $brutes[] = $l;
                }
            }
        } elseif (isset($payload['groupes']) && \is_array($payload['groupes'])) {
            foreach ($payload['groupes'] as $g) {
                if (!\is_array($g)) {
                    continue;
                }
                foreach ($g['lignes'] ?? [] as $l) {
                    if (\is_array($l)) {
                        $brutes[] = $l;
                    }
                }
            }
        }

        // RAP / payloads à blocs : { bop: { lignes: […] }, cdel: { lignes: […] } }
        if ($brutes === []) {
            foreach ($payload as $blocCle => $bloc) {
                if (!\is_string($blocCle) || !\is_array($bloc)) {
                    continue;
                }
                if (!isset($bloc['lignes']) || !\is_array($bloc['lignes']) || $bloc['lignes'] === []) {
                    continue;
                }
                foreach ($bloc['lignes'] as $l) {
                    if (!\is_array($l)) {
                        continue;
                    }
                    $l['_bloc'] = $blocCle;
                    $brutes[] = $l;
                }
            }
        }

        if ($brutes === [] && $prefererSnapshots) {
            foreach ($importsResume as $imp) {
                $preset = (string) ($imp['preset'] ?? '');
                if ($preset === '') {
                    continue;
                }
                $snap = $this->oracleSnapshotRepository->trouver($preset, $plage->debut, $plage->fin);
                if (!$snap instanceof OracleSnapshot) {
                    continue;
                }
                $bloc = match ($preset) {
                    'dc-xrav' => 'bop',
                    'dc-cdel' => 'cdel',
                    default => $preset,
                };
                foreach ($snap->getLignes() as $l) {
                    if (\is_array($l)) {
                        $l['_bloc'] = $bloc;
                        $brutes[] = $l;
                    }
                }
            }
        }

        return $brutes;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array<string, mixed>>
     */
    private function normaliserLignesComparaison(string $pageCode, array $lignes): array
    {
        if ($pageCode !== SofPageOracleCatalogue::EXECUTION_RAP) {
            return $lignes;
        }

        $out = [];
        foreach ($lignes as $l) {
            $bloc = (string) ($l['_bloc'] ?? 'rap');
            if ($bloc === 'bop' || isset($l['ORDONNANCE']) || isset($l['N_LIG'])) {
                $code = implode('|', [
                    'bop',
                    trim((string) ($l['ORDONNANCE'] ?? $l['N_ORDO'] ?? '')),
                    trim((string) ($l['N_LIG'] ?? $l['N_LIG_R'] ?? '')),
                    trim((string) ($l['EX'] ?? '')),
                    trim((string) ($l['ORIG'] ?? '')),
                ]);
                $libelle = trim((string) ($l['OBJET'] ?? ''));
                if ($libelle === '') {
                    $libelle = trim(((string) ($l['NOM'] ?? '')).' '.((string) ($l['ORDONNANCE'] ?? '')));
                }
                $montant = $l['RAP'] ?? $l['M_BRUT'] ?? '0';
            } else {
                $code = implode('|', [
                    'cdel',
                    trim((string) ($l['N_AD'] ?? '')),
                    trim((string) ($l['C_PCB'] ?? '')),
                    trim((string) ($l['C_BOP'] ?? '')),
                    trim((string) ($l['C_UO'] ?? '')),
                    trim((string) ($l['AAGEST'] ?? '')),
                    trim((string) ($l['C_TITR'] ?? '')),
                ]);
                $libelle = trim((string) ($l['L_UO'] ?? $l['L_PCB'] ?? $l['L_MIS'] ?? ''));
                $montant = $l['RAP'] ?? '0';
            }
            if ($code === 'bop||||' || $code === 'cdel||||||' || trim($code, '|') === 'bop' || trim($code, '|') === 'cdel') {
                continue;
            }
            $out[] = [
                'code' => $code,
                'libelle' => $libelle !== '' ? $libelle : $code,
                'montant' => \is_scalar($montant) ? (string) $montant : '0',
                'bloc' => $bloc === 'cdel' ? 'CDEL' : 'BOP',
                'ordonnance' => trim((string) ($l['ORDONNANCE'] ?? $l['N_ORDO'] ?? '')),
                'n_lig' => trim((string) ($l['N_LIG'] ?? $l['N_LIG_R'] ?? '')),
                'ex' => trim((string) ($l['EX'] ?? '')),
                'n_ad' => trim((string) ($l['N_AD'] ?? '')),
                'aagest' => trim((string) ($l['AAGEST'] ?? '')),
                'c_bop' => trim((string) ($l['C_BOP'] ?? '')),
                'c_uo' => trim((string) ($l['C_UO'] ?? '')),
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>> $lignesNouvelles
     * @param list<array<string, mixed>> $lignesActuelles
     *
     * @return array{colonnes: list<array{cle: string, libelle: string}>, lignes: list<array<string, string>>, total: int, tronque: bool, resume: array<string, int>}
     */
    private function construireTableauComparaison(
        string $pageCode,
        array $lignesNouvelles,
        array $lignesActuelles,
        ?array $colonnesImposees = null,
        ?string $libelleMontant = null,
    ): array {
        $cleId = $this->cleIdentifiant($pageCode);
        $cleMontant = $this->cleMontant($pageCode);

        /** @var array<string, array<string, mixed>> $mapNouv */
        $mapNouv = [];
        foreach ($lignesNouvelles as $row) {
            $k = trim((string) ($row[$cleId] ?? ''));
            if ($k !== '') {
                $mapNouv[$k] = $row;
            }
        }
        /** @var array<string, array<string, mixed>> $mapAct */
        $mapAct = [];
        foreach ($lignesActuelles as $row) {
            $k = trim((string) ($row[$cleId] ?? ''));
            if ($k !== '') {
                $mapAct[$k] = $row;
            }
        }

        $cles = array_values(array_unique([...array_keys($mapNouv), ...array_keys($mapAct)]));
        sort($cles, \SORT_STRING);

        $refs = array_values($mapNouv !== [] ? $mapNouv : $mapAct);
        $estDouane = str_starts_with($pageCode, 'recettes.douanes');
        $colsBase = $colonnesImposees ?? array_values(array_filter(
            $this->colonnesTableau($pageCode, $refs),
            static function (array $c) use ($cleMontant, $estDouane): bool {
                if ($c['cle'] === $cleMontant) {
                    return false;
                }
                // Douanes : comparaison DOMF uniquement (pas DRPHP / écart page).
                if ($estDouane && \in_array($c['cle'], ['montant_externe', 'ecart'], true)) {
                    return false;
                }

                return true;
            },
        ));
        if ($colsBase === []) {
            $colsBase = [['cle' => $cleId, 'libelle' => 'Clé']];
        }

        $colonnes = [
            ...$colsBase,
            [
                'cle' => 'montant_pg',
                'libelle' => $libelleMontant !== null ? $libelleMontant.' (PG)' : 'En base (PG)',
            ],
            [
                'cle' => 'montant_nouveau',
                'libelle' => $libelleMontant !== null
                    ? $libelleMontant.' (nouveau)'
                    : ($estDouane ? 'DOMF (nouveau)' : 'Nouveau'),
            ],
            ['cle' => 'delta', 'libelle' => 'Δ'],
            ['cle' => 'statut_cmp', 'libelle' => 'Statut'],
        ];

        $resume = ['nouveaux' => 0, 'modifies' => 0, 'identiques' => 0, 'absents' => 0];
        $lignesCmp = [];
        foreach ($cles as $k) {
            $n = $mapNouv[$k] ?? null;
            $a = $mapAct[$k] ?? null;
            $mntN = $n !== null ? $this->montantDepuisLigne($n, $cleMontant) : null;
            $mntA = $a !== null ? $this->montantDepuisLigne($a, $cleMontant) : null;

            if ($n !== null && $a === null) {
                $statut = 'nouveau';
                ++$resume['nouveaux'];
            } elseif ($n === null && $a !== null) {
                $statut = 'absent';
                ++$resume['absents'];
            } elseif (
                ($mntN !== null && $mntA !== null && bccomp($mntN, $mntA, 2) !== 0)
                // `_signature` : autres montants de la ligne (dotation, règlements…) comparés aussi.
                || (isset($n['_signature'], $a['_signature']) && $n['_signature'] !== $a['_signature'])
            ) {
                $statut = 'modifie';
                ++$resume['modifies'];
            } else {
                $statut = 'identique';
                ++$resume['identiques'];
            }

            $src = $n ?? $a ?? [];
            $out = [];
            foreach ($colsBase as $col) {
                $v = $src[$col['cle']] ?? ($col['cle'] === $cleId ? $k : '');
                $out[$col['cle']] = \is_scalar($v) ? (string) $v : '';
            }
            $out['montant_pg'] = $mntA ?? '';
            $out['montant_nouveau'] = $mntN ?? '';
            $out['delta'] = ($mntN !== null && $mntA !== null) ? bcsub($mntN, $mntA, 2) : '';
            $out['statut_cmp'] = $statut;
            $lignesCmp[] = $out;
        }

        // Écarts d’abord dans l’aperçu tronqué (nouveaux / modifiés / absents).
        usort($lignesCmp, static function (array $a, array $b): int {
            $rang = static fn (string $s): int => match ($s) {
                'nouveau', 'modifie', 'absent' => 0,
                default => 1,
            };

            return $rang((string) ($a['statut_cmp'] ?? '')) <=> $rang((string) ($b['statut_cmp'] ?? ''));
        });

        $total = \count($lignesCmp);
        $max = 250;
        $tronque = $total > $max;

        return [
            'colonnes' => $colonnes,
            'lignes' => \array_slice($lignesCmp, 0, $max),
            'total' => $total,
            'tronque' => $tronque,
            'resume' => $resume,
        ];
    }

    private function cleIdentifiant(string $pageCode): string
    {
        return str_starts_with($pageCode, 'recettes.douanes') ? 'cle' : 'code';
    }

    private function cleMontant(string $pageCode): string
    {
        return str_starts_with($pageCode, 'recettes.douanes') ? 'montant_domf' : 'montant';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function montantDepuisLigne(array $row, string $cleMontant): ?string
    {
        foreach ([$cleMontant, 'montant', 'montant_domf'] as $c) {
            if (!array_key_exists($c, $row) || $row[$c] === null || $row[$c] === '') {
                continue;
            }
            if (\is_array($row[$c]) || \is_object($row[$c])) {
                continue;
            }

            return number_format((float) $row[$c], 2, '.', '');
        }

        return null;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return list<array{cle: string, libelle: string}>
     */
    private function colonnesTableau(string $pageCode, array $lignes): array
    {
        $preferes = match (true) {
            $pageCode === SofPageOracleCatalogue::EXECUTION_RAP => [
                'bloc' => 'Bloc',
                'code' => 'Clé',
                'libelle' => 'Libellé',
                'montant' => 'RAP',
            ],
            str_starts_with($pageCode, 'recettes.petrole.beac') => [
                'code' => 'Code',
                'type_recette' => 'Type de recette',
                'montant' => 'Montant',
            ],
            str_starts_with($pageCode, 'recettes.douanes') => [
                'cle' => 'Compte',
                'libelle' => 'Libellé',
                'montant_domf' => 'DOMF',
                'montant_externe' => 'DRPHP',
                'ecart' => 'Écart',
            ],
            str_starts_with($pageCode, 'recettes.petrole') => [
                'code' => 'Code',
                'libelle' => 'Libellé',
                'type_recette' => 'Type',
                'montant' => 'Montant',
                'montant_domf' => 'DOMF',
                'montant_externe' => 'DRPHP',
                'ecart' => 'Écart',
            ],
            default => [
                'code' => 'Code',
                'compte' => 'Compte',
                'libelle' => 'Libellé',
                'montant' => 'Montant',
                'date' => 'Date',
            ],
        };

        $clesDispo = [];
        foreach ($lignes as $row) {
            foreach (array_keys($row) as $k) {
                if (!\is_string($k) || $k === '' || str_starts_with($k, '_')) {
                    continue;
                }
                $clesDispo[$k] = true;
            }
        }

        $cols = [];
        foreach ($preferes as $cle => $libelle) {
            if (isset($clesDispo[$cle])) {
                $cols[] = ['cle' => $cle, 'libelle' => $libelle];
                unset($clesDispo[$cle]);
            }
        }

        if ($cols === [] && $clesDispo !== []) {
            $i = 0;
            foreach (array_keys($clesDispo) as $cle) {
                $cols[] = ['cle' => $cle, 'libelle' => $cle];
                if (++$i >= 6) {
                    break;
                }
            }
        }

        return $cols;
    }

    private function serialiser(PageActualisation $job): array
    {
        return [
            'id' => $job->getId(),
            'page_code' => $job->getPageCode(),
            'plage' => [
                'debut' => $job->getDateDebut()->format('Y-m-d'),
                'fin' => $job->getDateFin()->format('Y-m-d'),
            ],
            'periode_id' => $job->getPeriodeId(),
            'etat' => $job->getEtat(),
            'statut' => $job->getEtat(),
            'progression' => $job->getProgression(),
            'pourcentage' => $job->getProgression(),
            'etape' => $job->getEtape(),
            'message' => $job->getMessage(),
            'etapes' => $job->getDetailEtapes(),
            'detail_etapes' => $job->getDetailEtapes(),
            'resultat' => $job->getResultat(),
            'cree_le' => $job->getCreeLe()->format(\DateTimeInterface::ATOM),
            'termine_le' => $job->getTermineLe()?->format(\DateTimeInterface::ATOM),
        ];
    }
}
