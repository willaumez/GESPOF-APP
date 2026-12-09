<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\OracleExtractionParallele;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProduction;
use App\Module\ServiceOperationsFinancieres\Entite\Rap\RapProductionLigne;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\RapProductionLigneRepository;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\RapProductionRepository;
use App\Module\ServiceOperationsFinancieres\Imports\Service\DepotExcelTemporaireService;
use App\Module\ServiceOperationsFinancieres\Message\ProduireEtatBrutRapMessage;
use App\Module\ServiceOperationsFinancieres\Message\ProduireEtatFinalRapMessage;
use App\Module\ServiceOperationsFinancieres\Parametrage\Service\RapParametreService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Orchestration production RAP BRUT / FINAL (SPEC-RAP-production §2–§5).
 */
final class RapProductionService
{
    public function __construct(
        private readonly RapProductionRepository $productionRepository,
        private readonly RapProductionLigneRepository $ligneRepository,
        private readonly RapParametreService $rapParametreService,
        private readonly RapExtractionsApercuService $rapExtractionsApercuService,
        private readonly RapSituationService $rapSituationService,
        private readonly RapClasseurBrutWriter $classeurBrutWriter,
        private readonly RapClasseurFinalWriter $classeurFinalWriter,
        private readonly DepotExcelTemporaireService $depotExcelTemporaireService,
        private readonly MessageBusInterface $messageBus,
        private readonly EntityManagerInterface $em,
        private readonly OracleExtractionParallele $extractionParallele,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * Prérequis étape 1.
     *
     * @return array<string, mixed>
     */
    public function etape1(int $exercice, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $params = $this->rapParametreService->lister($exercice);
        $xravAt = null;
        $cdelAt = null;
        $bop = ['nombre' => 0, 'total_rap' => '0.00', 'erreur' => null];
        $cdel = ['nombre' => 0, 'total_rap' => '0.00', 'total_m_del' => '0.00', 'total_m_regl' => '0.00', 'erreur' => null];

        try {
            $lignesBop = $this->rapExtractionsApercuService->toutesLignesBop($debut, $fin);
            $sum = '0.00';
            foreach ($lignesBop as $l) {
                $sum = bcadd($sum, (string) ($l['RAP'] ?? '0'), 2);
            }
            $bop = ['nombre' => \count($lignesBop), 'total_rap' => $sum, 'erreur' => null];
            $xravAt = new \DateTimeImmutable();
        } catch (\Throwable $e) {
            $bop['erreur'] = $e->getMessage();
        }

        try {
            $lignesCdel = $this->rapExtractionsApercuService->toutesLignesCdel(
                (int) $fin->format('Y'),
                false,
                new PlageDates($debut, $fin),
            );
            $sum = $sumDel = $sumRegl = '0.00';
            foreach ($lignesCdel as $l) {
                $sum = bcadd($sum, (string) ($l['RAP'] ?? '0'), 2);
                $sumDel = bcadd($sumDel, (string) ($l['M_DEL'] ?? '0'), 2);
                $sumRegl = bcadd($sumRegl, (string) ($l['M_REGL'] ?? '0'), 2);
            }
            $cdel = [
                'nombre' => \count($lignesCdel),
                'total_rap' => $sum,
                'total_m_del' => $sumDel,
                'total_m_regl' => $sumRegl,
                'erreur' => null,
            ];
            $cdelAt = new \DateTimeImmutable();
        } catch (\Throwable $e) {
            $cdel['erreur'] = $e->getMessage();
        }

        $depots = $this->depotExcelTemporaireService->lister('dc-rap-avant-bop');
        $avant = $depots[0] ?? null;

        $bloqueurs = [];
        if (($bop['nombre'] ?? 0) === 0) {
            $bloqueurs[] = 'XRAV (RAP mode BOP)';
        }
        if (($cdel['nombre'] ?? 0) === 0) {
            $bloqueurs[] = 'CDEL (crédits délégués)';
        }

        return [
            'periode' => [
                'date_debut' => $debut->format('Y-m-d'),
                'date_fin' => $fin->format('Y-m-d'),
                'exercice' => $exercice,
            ],
            'bop' => $bop + ['extrait_le' => $xravAt?->format('c')],
            'cdel' => $cdel + ['extrait_le' => $cdelAt?->format('c')],
            'avant_bop' => [
                'present' => $avant !== null,
                'depot' => $avant,
                'lien' => '/sof/imports/extractions?preset=dc-rap-avant-bop',
                'avertissement' => $avant === null
                    ? 'RAP avant BOP absent (non bloquant).'
                    : null,
            ],
            'op_hors_rap' => [
                'nombre' => (int) ($params['exclusions']['nb_ordonnances'] ?? 0),
                'lien' => '/sof/referentiels/exclusions-rap',
            ],
            'parametres' => $params,
            'peut_continuer' => $bloqueurs === [],
            'bloqueurs' => $bloqueurs,
            'bandeau' => 'Début d\'émission = début de la plage de la topbar.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function lancerBrut(
        int $exercice,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        ?Utilisateur $user = null,
    ): array {
        $pre = $this->etape1($exercice, $debut, $fin);
        if (!$pre['peut_continuer']) {
            throw new DonneesInvalidesException(
                'Donnée obligatoire manquante : '.implode(', ', $pre['bloqueurs']),
            );
        }

        $parametres = $this->rapParametreService->resoudre($exercice);
        $version = $this->productionRepository->prochaineVersion($exercice, RapProduction::TYPE_BRUT, $fin);
        foreach ($this->productionRepository->activesMemeDate($exercice, RapProduction::TYPE_BRUT, $fin) as $ancienne) {
            $ancienne->setStatut(RapProduction::STATUT_REMPLACEE);
        }

        $prod = new RapProduction(
            $exercice,
            RapProduction::TYPE_BRUT,
            $version,
            $debut,
            $fin,
            $parametres,
            $user?->getUserIdentifier(),
        );
        $prod->setLotAvantBop(isset($pre['avant_bop']['depot']['id'])
            ? (string) $pre['avant_bop']['depot']['id']
            : null);
        $prod->progresser(2, 'En file d’attente (worker Messenger)…');
        $this->em->persist($prod);
        $this->em->flush();

        $this->messageBus->dispatch(new ProduireEtatBrutRapMessage((int) $prod->getId()));

        return $this->serialiser($this->exiger((int) $prod->getId()));
    }

    public function executerBrut(int $productionId): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '600');
        }

        $prod = $this->exiger($productionId);
        if ($prod->getType() !== RapProduction::TYPE_BRUT) {
            throw new DonneesInvalidesException('Production non BRUT.');
        }

        $termine = false;
        $connexion = $this->em->getConnection();
        register_shutdown_function(static function () use ($connexion, $productionId, &$termine): void {
            if ($termine) {
                return;
            }
            $err = error_get_last();
            if ($err === null || !\in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }
            try {
                $connexion->executeStatement(
                    "UPDATE sof_rap_production SET etat_job = 'ERREUR', progression = 100, message_job = ?, erreurs = ? WHERE id = ? AND etat_job = 'EN_COURS'",
                    [
                        'Production interrompue (mémoire ou timeout).',
                        json_encode(['Production interrompue (mémoire ou timeout).'], \JSON_UNESCAPED_UNICODE),
                        $productionId,
                    ],
                );
            } catch (\Throwable) {
                // ignore : connexion peut être morte après fatal
            }
        });

        try {
            $prod->progresser(5, 'Lecture Oracle XRAV ∥ CDEL…');
            $this->em->flush();

            $debut = $prod->getDateDebut();
            $fin = $prod->getDateFin();
            $this->extractionParallele->executer([
                [
                    'sof:oracle:lire-preset',
                    'rap-bop',
                    '--debut='.$debut->format('Y-m-d'),
                    '--fin='.$fin->format('Y-m-d'),
                ],
                [
                    'sof:oracle:lire-preset',
                    'rap-cdel',
                    '--debut='.$debut->format('Y-m-d'),
                    '--fin='.$fin->format('Y-m-d'),
                ],
            ]);
            $bop = $this->rapExtractionsApercuService->toutesLignesBop($debut, $fin);
            $prod->setExtractionXravAt(new \DateTimeImmutable());
            $cdel = $this->rapExtractionsApercuService->toutesLignesCdel(
                (int) $fin->format('Y'),
                false,
                new PlageDates($debut, $fin),
            );
            $prod->setExtractionCdelAt(new \DateTimeImmutable());
            $prod->progresser(40, 'Lecture RAP avant BOP…');
            $this->em->flush();

            $avant = $this->lireAvantBop($prod->getLotAvantBop());
            // Cache Oracle plus utile après calcul : on le vide avant le gros travail Excel.
            $this->rapExtractionsApercuService->viderCacheLignes();
            $prod->progresser(55, 'Application donnees_rap…');
            $this->em->flush();

            $resultat = $this->rapSituationService->calculer(
                $bop,
                $avant,
                $cdel,
                $fin,
                $prod->getParametres(),
            );
            unset($bop, $avant, $cdel);

            $totauxSnapshot = [
                'feuilles' => $resultat['totaux']['nb_par_feuille'] ?? [],
                'synthese' => $resultat['synthese']['totaux'] ?? [],
                'controles' => $resultat['controles'] ?? [],
                'sum_rap' => $resultat['totaux']['sum_rap'] ?? null,
                'sum_cdel' => $resultat['totaux']['sum_cdel'] ?? null,
                'sum_arrieres' => $resultat['totaux']['sum_arrieres'] ?? null,
                'sum_instances' => $resultat['totaux']['sum_instances'] ?? null,
                'total_general' => $resultat['totaux']['total_general'] ?? null,
                'nb_rap' => $resultat['totaux']['nb_rap'] ?? null,
                'nb_cdel' => $resultat['totaux']['nb_cdel'] ?? null,
                'aperçu_synthese' => $resultat['synthese']['matrice'] ?? [],
            ];

            $prod->progresser(75, 'Enregistrement des lignes…');
            $this->em->flush();
            $this->persisterLignes($prod, $resultat);
            $this->em->clear();
            $prod = $this->exiger($productionId);

            // Ne pas garder les lignes brutes Oracle dans les écartés pendant l’Excel.
            if (isset($resultat['ecartees']) && is_array($resultat['ecartees'])) {
                foreach ($resultat['ecartees'] as &$e) {
                    unset($e['ligne']);
                }
                unset($e);
            }
            unset($resultat['synthese'], $resultat['ajustements'], $resultat['totaux']);

            $prod->progresser(90, 'Génération du classeur…');
            $this->em->flush();
            $chemin = $this->cheminFichier($prod, 'brut');
            $fichier = $this->classeurBrutWriter->ecrire($resultat, $chemin);
            unset($resultat);

            $prod->setCheminFichier($fichier['chemin']);
            $prod->setEmpreinteSha256($fichier['sha256']);
            $prod->setTotaux($totauxSnapshot);
            $prod->reussir();
            $this->em->flush();
            $termine = true;
        } catch (\Throwable $e) {
            try {
                $prod = $this->exiger($productionId);
                $prod->echouer([
                    $e->getMessage() !== ''
                        ? $e->getMessage()
                        : $e::class.' (mémoire ou timeout possible)',
                ]);
                $this->em->flush();
            } catch (\Throwable) {
                // ignore
            } finally {
                $termine = true;
            }
        }
    }

    /**
     * @param array<string, mixed>|null $optionsP14P17
     *
     * @return array<string, mixed>
     */
    public function apercuMiseEnPage(int $brutId, ?array $optionsP14P17 = null): array
    {
        $brut = $this->exiger($brutId);
        if ($brut->getType() !== RapProduction::TYPE_BRUT || $brut->getEtatJob() !== RapProduction::JOB_OK) {
            throw new DonneesInvalidesException('État brut introuvable ou non terminé.');
        }
        $params = $brut->getParametres();
        if ($optionsP14P17 !== null) {
            foreach (['P14', 'P15', 'P16', 'P17'] as $k) {
                if (array_key_exists($k, $optionsP14P17)) {
                    $params[$k] = $optionsP14P17[$k];
                }
            }
        }
        $totaux = $brut->getTotaux() ?? [];

        return [
            'production_brut_id' => $brut->getId(),
            'synthese' => $totaux['aperçu_synthese'] ?? $totaux['synthese'] ?? [],
            'totaux' => $totaux,
            'parametres_mise_en_page' => [
                'P14' => $params['P14'] ?? null,
                'P15' => $params['P15'] ?? null,
                'P16' => $params['P16'] ?? true,
                'P17' => $params['P17'] ?? 'garder_vide',
            ],
            'feuilles' => array_merge(
                ['Garde', 'Sommaire', 'RAP Synthèse'],
                ($params['P16'] ?? true) ? ['RAP Synthèse (2)'] : [],
                ['CDEL'],
                array_keys($totaux['feuilles'] ?? []),
            ),
        ];
    }

    /**
     * @param array<string, mixed>|null $optionsP14P17
     *
     * @return array<string, mixed>
     */
    public function lancerFinal(int $brutId, ?array $optionsP14P17 = null, ?Utilisateur $user = null): array
    {
        $brut = $this->exiger($brutId);
        if ($brut->getType() !== RapProduction::TYPE_BRUT || $brut->getEtatJob() !== RapProduction::JOB_OK) {
            throw new DonneesInvalidesException('État brut requis.');
        }
        $params = $brut->getParametres();
        if ($optionsP14P17 !== null) {
            foreach (['P14', 'P15', 'P16', 'P17'] as $k) {
                if (array_key_exists($k, $optionsP14P17)) {
                    $params[$k] = $optionsP14P17[$k];
                }
            }
        }

        $version = $this->productionRepository->prochaineVersion(
            $brut->getExercice(),
            RapProduction::TYPE_FINAL,
            $brut->getDateFin(),
        );
        foreach ($this->productionRepository->activesMemeDate(
            $brut->getExercice(),
            RapProduction::TYPE_FINAL,
            $brut->getDateFin(),
        ) as $ancienne) {
            $ancienne->setStatut(RapProduction::STATUT_REMPLACEE);
        }

        $prod = new RapProduction(
            $brut->getExercice(),
            RapProduction::TYPE_FINAL,
            $version,
            $brut->getDateDebut(),
            $brut->getDateFin(),
            $params,
            $user?->getUserIdentifier(),
        );
        $prod->setProductionBrut($brut);
        $prod->setExtractionXravAt($brut->getExtractionXravAt());
        $prod->setExtractionCdelAt($brut->getExtractionCdelAt());
        $prod->setLotAvantBop($brut->getLotAvantBop());
        $prod->progresser(2, 'En file d’attente (worker Messenger)…');
        $this->em->persist($prod);
        $this->em->flush();

        $this->messageBus->dispatch(new ProduireEtatFinalRapMessage((int) $prod->getId()));

        return $this->serialiser($this->exiger((int) $prod->getId()));
    }

    public function executerFinal(int $productionId): void
    {
        $prod = $this->exiger($productionId);
        if ($prod->getType() !== RapProduction::TYPE_FINAL) {
            throw new DonneesInvalidesException('Production non FINAL.');
        }
        $brut = $prod->getProductionBrut();
        if ($brut === null) {
            $prod->echouer(['État brut lié introuvable.']);
            $this->em->flush();

            return;
        }

        try {
            $prod->progresser(20, 'Reconstruction depuis l\'état brut…');
            $this->em->flush();

            $resultat = $this->reconstruireResultatDepuisLignes($brut);
            $prod->progresser(60, 'Mise en page RAP Global…');
            $this->em->flush();

            $chemin = $this->cheminFichier($prod, 'final');
            $fichier = $this->classeurFinalWriter->ecrire($resultat, $prod->getParametres(), $chemin);
            $prod->setCheminFichier($fichier['chemin']);
            $prod->setEmpreinteSha256($fichier['sha256']);
            $prod->setTotaux($brut->getTotaux());
            $prod->reussir();
            $this->em->flush();
        } catch (\Throwable $e) {
            $prod->echouer([$e->getMessage()]);
            $this->em->flush();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historique(int $exercice): array
    {
        return array_map(
            fn (RapProduction $p): array => $this->serialiser($p),
            $this->productionRepository->listerParExercice($exercice),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $id): array
    {
        return $this->serialiser($this->exiger($id));
    }

    public function cheminTelechargement(int $id): string
    {
        $prod = $this->exiger($id);
        $chemin = $prod->getCheminFichier();
        if ($chemin === null || !is_file($chemin)) {
            throw new DonneesInvalidesException('Fichier de production introuvable.');
        }

        return $chemin;
    }

    /**
     * @return array{id: int, type: string, version: int, fichier_supprime: bool}
     */
    public function supprimer(int $id): array
    {
        $prod = $this->exiger($id);
        if ($prod->getEtatJob() === RapProduction::JOB_EN_COURS) {
            throw new DonneesInvalidesException(
                'Impossible de supprimer une production encore en cours.',
            );
        }

        $idSupprime = (int) $prod->getId();
        $type = $prod->getType();
        $version = $prod->getVersion();
        $chemin = $prod->getCheminFichier();

        $this->ligneRepository->supprimerPourProduction($prod);
        $this->em->remove($prod);
        $this->em->flush();

        $fichierSupprime = false;
        if ($chemin !== null && $chemin !== '' && is_file($chemin)) {
            $fichierSupprime = @unlink($chemin);
        }

        return [
            'id' => $idSupprime,
            'type' => $type,
            'version' => $version,
            'fichier_supprime' => $fichierSupprime,
        ];
    }

    /**
     * Aperçu JSON du classeur (feuilles → toutes les lignes ; pagination côté UI).
     *
     * @return array{
     *   production: array<string, mixed>,
     *   fichier: string,
     *   feuilles: list<array{nom: string, colonnes: list<string>, lignes: list<list<string|null>>, nb_total: int, tronque: bool}>
     * }
     */
    public function apercuClasseur(int $id): array
    {
        $prod = $this->exiger($id);
        $chemin = $this->cheminTelechargement($id);

        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '1024M');
            @ini_set('max_execution_time', '180');
        }

        $reader = new \OpenSpout\Reader\XLSX\Reader();
        $reader->open($chemin);

        $feuilles = [];
        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $nom = $sheet->getName();
                $colonnes = [];
                $lignes = [];
                $nbTotal = 0;
                $premiere = true;

                foreach ($sheet->getRowIterator() as $row) {
                    ++$nbTotal;
                    $cells = $row->toArray();
                    $valeurs = [];
                    foreach ($cells as $cell) {
                        $valeurs[] = $this->celluleApercuVersTexte($cell);
                    }

                    if ($premiere) {
                        $colonnes = $valeurs;
                        // Si la 1ʳᵉ ligne est vide, colonnes génériques.
                        if ($colonnes === [] || $this->ligneVide($colonnes)) {
                            $colonnes = [];
                            foreach ($valeurs as $i => $_) {
                                $colonnes[] = 'Col '.($i + 1);
                            }
                            if (!$this->ligneVide($valeurs)) {
                                $lignes[] = $valeurs;
                            }
                        }
                        $premiere = false;
                        continue;
                    }

                    // Aligner sur le nb de colonnes d’en-tête.
                    if ($colonnes !== []) {
                        $n = \count($colonnes);
                        if (\count($valeurs) < $n) {
                            $valeurs = array_pad($valeurs, $n, null);
                        } elseif (\count($valeurs) > $n) {
                            $valeurs = \array_slice($valeurs, 0, $n);
                        }
                    }
                    $lignes[] = $valeurs;
                }

                // nb_total inclut l’en-tête : nb de lignes data = max(0, nbTotal-1)
                $nbData = max(0, $nbTotal - ($colonnes !== [] ? 1 : 0));
                $feuilles[] = [
                    'nom' => $nom !== '' ? $nom : 'Feuille',
                    'colonnes' => $colonnes,
                    'lignes' => $lignes,
                    'nb_total' => $nbData,
                    'tronque' => false,
                ];
            }
        } finally {
            $reader->close();
        }

        return [
            'production' => $this->serialiser($prod),
            'fichier' => basename($chemin),
            'feuilles' => $feuilles,
        ];
    }

    /**
     * @param list<string|null> $ligne
     */
    private function ligneVide(array $ligne): bool
    {
        foreach ($ligne as $v) {
            if ($v !== null && $v !== '') {
                return false;
            }
        }

        return true;
    }

    private function celluleApercuVersTexte(mixed $cell): ?string
    {
        if ($cell === null) {
            return null;
        }
        if ($cell instanceof \DateTimeInterface) {
            return $cell->format('Y-m-d');
        }
        if ($cell instanceof \DateInterval) {
            return $cell->format('%r%y-%m-%d %h:%i:%s');
        }
        if (is_bool($cell)) {
            return $cell ? '1' : '0';
        }
        if (is_int($cell) || is_float($cell)) {
            return (string) $cell;
        }
        if (is_string($cell)) {
            return $cell;
        }

        return (string) $cell;
    }

    /**
     * Lignes retenues de la dernière production BRUT ACTIVE (usage aval).
     *
     * @return array{production: ?array<string, mixed>, lignes: list<array<string, mixed>>}
     */
    public function lignesBrutActives(int $exercice, \DateTimeInterface $dateSituation): array
    {
        $prod = $this->productionRepository->derniereBrutActive($exercice, $dateSituation);
        if ($prod === null) {
            return ['production' => null, 'lignes' => [], 'message' => 'Situation des RAP non produite'];
        }
        $lignes = [];
        foreach ($this->ligneRepository->listerRetenues($prod) as $l) {
            $cols = $l->getColonnes();
            $cols['_source_entite'] = $l->getSource();
            $lignes[] = $cols;
        }

        return [
            'production' => $this->serialiser($prod),
            'lignes' => $lignes,
            'message' => null,
        ];
    }

    /**
     * Persiste uniquement les lignes retenues (aval SROT).
     * Les écartés restent dans le classeur Excel / totaux.controles — pas en base
     * (des dizaines de milliers de CDEL RAP≤0 bloquaient la production).
     *
     * @param array<string, mixed> $resultat
     */
    private function persisterLignes(RapProduction $prod, array $resultat): void
    {
        $productionId = (int) $prod->getId();
        $this->ligneRepository->supprimerPourProduction($prod);

        $conn = $this->em->getConnection();
        $batch = [];
        $flushBatch = static function () use (&$batch, $conn): void {
            if ($batch === []) {
                return;
            }
            $placeholders = [];
            $params = [];
            foreach ($batch as $row) {
                $placeholders[] = '(?,?,?,?)';
                $params[] = $row['source'];
                $params[] = $row['colonnes'];
                $params[] = $row['etape'];
                $params[] = $row['production_id'];
            }
            $conn->executeStatement(
                'INSERT INTO sof_rap_production_ligne (source, colonnes, etape_exclusion, production_id) VALUES '
                .implode(',', $placeholders),
                $params,
            );
            $batch = [];
        };

        foreach (($resultat['lignes_rap'] ?? []) as $l) {
            $source = RapProductionLigne::SOURCE_BOP;
            if (($l['Invest'] ?? null) === '' || ($l['Invest'] ?? null) === null) {
                $source = RapProductionLigne::SOURCE_AVANT_BOP;
            }
            if (($l['Invest'] ?? '') === 'Fonctionnement' || ($l['Invest'] ?? '') === 'Investissement') {
                $source = RapProductionLigne::SOURCE_BOP;
            }
            $batch[] = [
                'source' => $source,
                'colonnes' => json_encode($l, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'etape' => null,
                'production_id' => $productionId,
            ];
            if (\count($batch) >= 250) {
                $flushBatch();
            }
        }
        foreach (($resultat['lignes_cdel'] ?? []) as $c) {
            $batch[] = [
                'source' => RapProductionLigne::SOURCE_CDEL,
                'colonnes' => json_encode($c, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
                'etape' => null,
                'production_id' => $productionId,
            ];
            if (\count($batch) >= 250) {
                $flushBatch();
            }
        }
        $flushBatch();
        $this->em->clear();
    }

    /**
     * @return array<string, mixed>
     */
    private function reconstruireResultatDepuisLignes(RapProduction $brut): array
    {
        $lignesRap = [];
        $lignesCdel = [];
        foreach ($this->ligneRepository->listerRetenues($brut) as $l) {
            if ($l->getSource() === RapProductionLigne::SOURCE_CDEL) {
                $lignesCdel[] = $l->getColonnes();
            } else {
                $lignesRap[] = $l->getColonnes();
            }
        }
        $params = $brut->getParametres();
        $p14 = (array) ($params['P14'] ?? []);
        $vues = [];
        foreach ($p14 as $vue) {
            if (!is_array($vue)) {
                continue;
            }
            $exLab = strtoupper((string) ($vue['exercice'] ?? ''));
            $cat = strtoupper((string) ($vue['categorie'] ?? ''));
            $cle = $exLab.' '.$cat;
            $vues[$cle] = array_values(array_filter(
                $lignesRap,
                static fn (array $x): bool => ($x['EXERCICE'] ?? '') === $exLab && ($x['C_CATEG'] ?? '') === $cat,
            ));
        }
        $totaux = $brut->getTotaux() ?? [];

        return [
            'lignes_rap' => $lignesRap,
            'lignes_cdel' => $lignesCdel,
            'vues' => $vues,
            'ecartees' => [],
            'controles' => $totaux['controles'] ?? [],
            'synthese' => [
                'matrice' => $totaux['aperçu_synthese'] ?? [],
                'totaux' => $totaux['synthese'] ?? [],
            ],
            'totaux' => [
                'nb_rap' => $totaux['nb_rap'] ?? \count($lignesRap),
                'nb_cdel' => $totaux['nb_cdel'] ?? \count($lignesCdel),
                'sum_rap' => $totaux['sum_rap'] ?? null,
                'sum_cdel' => $totaux['sum_cdel'] ?? null,
                'total_general' => $totaux['total_general'] ?? null,
                'date_valeur' => $brut->getDateFin()->format('Y-m-d'),
                'annee' => $brut->getExercice(),
                'nb_par_feuille' => $totaux['feuilles'] ?? [],
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lireAvantBop(?string $depotId): array
    {
        if ($depotId === null || $depotId === '') {
            return [];
        }
        try {
            $page = 1;
            $all = [];
            do {
                $chunk = $this->depotExcelTemporaireService->lire('dc-rap-avant-bop', $depotId, $page, 200);
                foreach ($chunk['lignes'] as $l) {
                    if (is_array($l)) {
                        $all[] = $l;
                    }
                }
                $pages = (int) ($chunk['pages'] ?? 0);
                ++$page;
            } while ($page <= $pages && $pages > 0);

            return $all;
        } catch (\Throwable) {
            return [];
        }
    }

    private function cheminFichier(RapProduction $prod, string $suffixe): string
    {
        $dir = $this->projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'sof-rap-production'
            .\DIRECTORY_SEPARATOR.(string) $prod->getExercice();

        return $dir.\DIRECTORY_SEPARATOR.sprintf(
            'rap-%s-v%d-%s.xlsx',
            $suffixe,
            $prod->getVersion(),
            $prod->getDateFin()->format('Ymd'),
        );
    }

    private function exiger(int $id): RapProduction
    {
        $prod = $this->productionRepository->find($id);
        if (!$prod instanceof RapProduction) {
            throw new DonneesInvalidesException(sprintf('Production RAP %d introuvable.', $id));
        }

        return $prod;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiser(RapProduction $p): array
    {
        return [
            'id' => $p->getId(),
            'exercice' => $p->getExercice(),
            'type' => $p->getType(),
            'version' => $p->getVersion(),
            'date_debut' => $p->getDateDebut()->format('Y-m-d'),
            'date_fin' => $p->getDateFin()->format('Y-m-d'),
            'production_brut_id' => $p->getProductionBrut()?->getId(),
            'statut' => $p->getStatut(),
            'etat_job' => $p->getEtatJob(),
            'progression' => $p->getProgression(),
            'message_job' => $p->getMessageJob(),
            'erreurs' => $p->getErreurs(),
            'parametres' => $p->getParametres(),
            'extraction_xrav_at' => $p->getExtractionXravAt()?->format('c'),
            'extraction_cdel_at' => $p->getExtractionCdelAt()?->format('c'),
            'lot_avant_bop' => $p->getLotAvantBop(),
            'totaux' => $p->getTotaux(),
            'empreinte_sha256' => $p->getEmpreinteSha256(),
            'auteur' => $p->getAuteur(),
            'cree_le' => $p->getCreeLe()->format('c'),
            'fichier_disponible' => $p->getCheminFichier() !== null && is_file((string) $p->getCheminFichier()),
            'reference' => $p->getType() === RapProduction::TYPE_FINAL
                && $p->getStatut() === RapProduction::STATUT_ACTIVE
                && $p->getEtatJob() === RapProduction::JOB_OK,
        ];
    }
}
