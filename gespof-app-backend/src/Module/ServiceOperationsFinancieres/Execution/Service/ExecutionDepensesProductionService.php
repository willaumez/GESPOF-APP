<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Execution\ExecutionDepensesProduction;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\ExecutionDepensesProductionRepository;
use App\Module\ServiceOperationsFinancieres\Message\ProduireExecutionDepensesMessage;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Production versionnée de la situation d'exécution des dépenses (A10).
 *
 * Réutilise les méthodes publiques d'{@see ExecutionDepensesService} (parTitres,
 * parTitresNatures, parMissions, horsOrdonnances, controles, sources, exporterExcel)
 * sans toucher aux chemins de calcul. Une production figée par exercice et date de
 * valeur ; refusée si un contrôle BLOQUANT est présent. Le résumé (lot B) ne lit
 * que des productions.
 */
final class ExecutionDepensesProductionService
{
    public function __construct(
        private readonly ExecutionDepensesProductionRepository $productionRepository,
        private readonly ExecutionDepensesService $executionDepensesService,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $messageBus,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function lancerProduction(
        ?int $periodeId,
        ?PlageDates $plage,
        ?Utilisateur $user = null,
    ): array {
        // Gate BLOQUANT : on ne produit pas une situation incohérente (sources, DIFF_SROT…).
        $controles = $this->executionDepensesService->controles($periodeId, $plage);
        $bloquants = $this->bloquants($controles['controles'] ?? [], $controles['manques'] ?? []);
        if ($bloquants !== []) {
            throw new DonneesInvalidesException(
                'Production refusée — contrôle(s) bloquant(s) : '.implode(' · ', $bloquants),
            );
        }

        $meta = $controles['periode'] ?? [];
        $plageMeta = $controles['plage'] ?? [];
        $exercice = (int) ($meta['exercice_annee'] ?? date('Y'));
        $debut = $this->date((string) ($plageMeta['debut'] ?? ''), sprintf('%d-01-01', $exercice));
        $fin = $this->date((string) ($plageMeta['fin'] ?? ''), $debut->format('Y-m-d'));

        $version = $this->productionRepository->prochaineVersion($exercice, $fin);
        foreach ($this->productionRepository->activesMemeDate($exercice, $fin) as $ancienne) {
            $ancienne->setStatut(ExecutionDepensesProduction::STATUT_REMPLACEE);
        }

        $prod = new ExecutionDepensesProduction(
            $exercice,
            $version,
            $debut,
            $fin,
            [
                'periode_id' => $periodeId,
                'plage' => ['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')],
                'mois' => $meta['mois'] ?? null,
            ],
            $user?->getUserIdentifier(),
        );
        $prod->progresser(2, 'En file d’attente (worker Messenger)…');
        $this->em->persist($prod);
        $this->em->flush();

        $this->messageBus->dispatch(new ProduireExecutionDepensesMessage((int) $prod->getId()));

        return $this->serialiser($this->exiger((int) $prod->getId()));
    }

    public function executer(int $productionId): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '2048M');
            @ini_set('max_execution_time', '0');
        }
        @set_time_limit(0);

        $prod = $this->exiger($productionId);
        $params = $prod->getParams();
        $periodeId = isset($params['periode_id']) ? (int) $params['periode_id'] : null;
        if ($periodeId !== null && $periodeId <= 0) {
            $periodeId = null;
        }
        $plage = new PlageDates($prod->getDateDebut(), $prod->getDateValeur(), null);

        try {
            $prod->progresser(15, 'Calcul des trois états…');
            $this->em->flush();

            $titres = $this->executionDepensesService->parTitres($periodeId, $plage);
            $titresNatures = $this->executionDepensesService->parTitresNatures($periodeId, $plage);
            $missions = $this->executionDepensesService->parMissions($periodeId, $plage);

            $prod->progresser(55, 'Hors ordonnances et contrôles…');
            $this->em->flush();

            $hors = $this->executionDepensesService->horsOrdonnances($periodeId, $plage, 1, 1);
            $controles = $this->executionDepensesService->controles($periodeId, $plage);
            $sources = $this->executionDepensesService->sources($periodeId, $plage);

            // Re-contrôle du gate BLOQUANT au moment de figer.
            $bloquants = $this->bloquants($controles['controles'] ?? [], $controles['manques'] ?? []);
            if ($bloquants !== []) {
                $prod->echouer(['Contrôle bloquant : '.implode(' · ', $bloquants)]);
                $this->em->flush();

                return;
            }

            $prod->progresser(80, 'Export Excel…');
            $this->em->flush();

            $fichierExcel = null;
            $sha = null;
            try {
                $export = $this->executionDepensesService->exporterExcel($periodeId, $plage);
                $cible = $this->cheminFichier($prod);
                @mkdir(\dirname($cible), 0o775, true);
                if (@copy($export['chemin'], $cible)) {
                    @unlink($export['chemin']);
                    $fichierExcel = $cible;
                    $contenu = @file_get_contents($cible);
                    $sha = $contenu !== false ? hash('sha256', $contenu) : null;
                }
            } catch (\Throwable) {
                // Export non bloquant : la situation reste produite (snapshot).
            }

            $prod->setSources($sources['sources'] ?? null);
            $prod->setSnapshot($this->construireSnapshot(
                $titres,
                $titresNatures,
                $missions,
                $hors,
                $controles,
                $sources,
            ));
            $prod->setFichierExcel($fichierExcel);
            $prod->setEmpreinteSha256($sha);
            $prod->reussir();
            $this->em->flush();
        } catch (\Throwable $e) {
            try {
                $prod = $this->exiger($productionId);
                $prod->echouer([$e->getMessage() !== '' ? $e->getMessage() : $e::class]);
                $this->em->flush();
            } catch (\Throwable) {
                // ignore
            }
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lister(int $exercice): array
    {
        return array_map(
            fn (ExecutionDepensesProduction $p): array => $this->serialiser($p),
            $this->productionRepository->lister($exercice),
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
        $chemin = $prod->getFichierExcel();
        if ($chemin === null || !is_file($chemin)) {
            throw new DonneesInvalidesException('Fichier d\'export introuvable pour cette production.');
        }

        return $chemin;
    }

    /**
     * @return array{id: int, version: int, fichier_supprime: bool}
     */
    public function supprimer(int $id): array
    {
        $prod = $this->exiger($id);
        if ($prod->getEtatJob() === ExecutionDepensesProduction::JOB_EN_COURS) {
            throw new DonneesInvalidesException('Impossible de supprimer une production encore en cours.');
        }
        $idSupprime = (int) $prod->getId();
        $version = $prod->getVersion();
        $chemin = $prod->getFichierExcel();

        $this->em->remove($prod);
        $this->em->flush();

        $fichierSupprime = false;
        if ($chemin !== null && $chemin !== '' && is_file($chemin)) {
            $fichierSupprime = @unlink($chemin);
        }

        return [
            'id' => $idSupprime,
            'version' => $version,
            'fichier_supprime' => $fichierSupprime,
        ];
    }

    /**
     * Production utilisable par le résumé (lot B) : dernière ACTIVE+OK ≤ date.
     */
    public function derniereActive(int $exercice, \DateTimeInterface $dateValeur): ?ExecutionDepensesProduction
    {
        return $this->productionRepository->derniereActive($exercice, $dateValeur);
    }

    public function exigerEntite(int $id): ExecutionDepensesProduction
    {
        return $this->exiger($id);
    }

    /**
     * @param list<array<string, mixed>> $controles
     * @param list<string>               $manques
     *
     * @return list<string>
     */
    private function bloquants(array $controles, array $manques): array
    {
        $out = [];
        foreach ($controles as $c) {
            if (strtoupper((string) ($c['niveau'] ?? '')) === 'BLOQUANT') {
                $out[] = (string) ($c['code'] ?? $c['message'] ?? 'BLOQUANT');
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * @param array<string, mixed> $titres
     * @param array<string, mixed> $titresNatures
     * @param array<string, mixed> $missions
     * @param array<string, mixed> $hors
     * @param array<string, mixed> $controles
     * @param array<string, mixed> $sources
     *
     * @return array<string, mixed>
     */
    private function construireSnapshot(
        array $titres,
        array $titresNatures,
        array $missions,
        array $hors,
        array $controles,
        array $sources,
    ): array {
        return [
            'etats' => [
                'titre' => $titres['lignes'] ?? [],
                'titre_nature' => $titresNatures['lignes'] ?? [],
                'mission_prog' => $missions['lignes'] ?? [],
                'hors_lf' => $missions['hors_lf'] ?? [],
            ],
            'stats' => $sources['stats'] ?? ($titres['stats'] ?? []),
            'hors_ordonnances' => [
                'kpis' => $hors['kpis'] ?? null,
                'nombre' => $hors['nombre'] ?? 0,
            ],
            'controles' => $controles['controles'] ?? [],
            'nb_restes_negatifs' => $controles['nb_restes_negatifs'] ?? 0,
            'lignes_normalisees' => [
                'total_reglements' => $sources['stats']['total_reglements'] ?? null,
                'hors_nb' => $sources['stats']['hors_nb'] ?? ($hors['kpis']['nb_lignes'] ?? null),
                'hors_total' => $hors['kpis']['total_hors'] ?? null,
                'hors_part_pct' => $hors['kpis']['part_pct'] ?? null,
            ],
        ];
    }

    private function cheminFichier(ExecutionDepensesProduction $prod): string
    {
        $dir = $this->projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'sof-exec-depenses-production'
            .\DIRECTORY_SEPARATOR.(string) $prod->getExercice();

        return $dir.\DIRECTORY_SEPARATOR.sprintf(
            'execution-depenses-v%d-%s.xlsx',
            $prod->getVersion(),
            $prod->getDateValeur()->format('Ymd'),
        );
    }

    private function date(string $iso, string $defaut): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', substr($iso, 0, 10));
        if ($d instanceof \DateTimeImmutable) {
            return $d->setTime(0, 0);
        }
        $df = \DateTimeImmutable::createFromFormat('Y-m-d', $defaut);

        return ($df ?: new \DateTimeImmutable('today'))->setTime(0, 0);
    }

    private function exiger(int $id): ExecutionDepensesProduction
    {
        $prod = $this->productionRepository->find($id);
        if (!$prod instanceof ExecutionDepensesProduction) {
            throw new DonneesInvalidesException(sprintf('Production d\'exécution %d introuvable.', $id));
        }

        return $prod;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiser(ExecutionDepensesProduction $p): array
    {
        return [
            'id' => $p->getId(),
            'exercice' => $p->getExercice(),
            'version' => $p->getVersion(),
            'date_debut' => $p->getDateDebut()->format('Y-m-d'),
            'date_valeur' => $p->getDateValeur()->format('Y-m-d'),
            'statut' => $p->getStatut(),
            'etat_job' => $p->getEtatJob(),
            'progression' => $p->getProgression(),
            'message_job' => $p->getMessageJob(),
            'erreur' => $p->getErreur(),
            'params' => $p->getParams(),
            'sources' => $p->getSources(),
            'snapshot' => $p->getSnapshot(),
            'empreinte_sha256' => $p->getEmpreinteSha256(),
            'auteur' => $p->getAuteur(),
            'produit_le' => $p->getProduitLe()->format('c'),
            'fichier_disponible' => $p->getFichierExcel() !== null && is_file((string) $p->getFichierExcel()),
        ];
    }
}
