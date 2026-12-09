<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Execution\ResumeExecutionProduction;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\ExecutionDepensesProductionRepository;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\RapProductionRepository;
use App\Module\ServiceOperationsFinancieres\Execution\Repository\ResumeExecutionProductionRepository;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ResumeExecutionCatalogue;
use App\Module\ServiceOperationsFinancieres\Message\ProduireResumeExecutionMessage;
use App\Module\ServiceOperationsFinancieres\Srot\Service\SrotSituationService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Résumé PDF de l'exécution (Lot B) — lit uniquement des productions figées.
 */
final class ResumeExecutionService
{
    public function __construct(
        private readonly ResumeExecutionProductionRepository $repository,
        private readonly ExecutionDepensesProductionRepository $execProdRepository,
        private readonly RapProductionRepository $rapProdRepository,
        private readonly SrotSituationService $srotSituationService,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $bus,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function lancer(
        int $exercice,
        \DateTimeImmutable $dateValeur,
        int $execProductionId,
        int $rapProductionId,
        array $options = [],
        ?Utilisateur $auteur = null,
    ): array {
        $exec = $this->execProdRepository->find($execProductionId);
        if ($exec === null || $exec->getEtatJob() !== 'OK' || $exec->getStatut() !== 'ACTIVE') {
            throw new DonneesInvalidesException('Production d’exécution des dépenses invalide.');
        }
        $rap = $this->rapProdRepository->find($rapProductionId);
        if ($rap === null) {
            throw new DonneesInvalidesException('Production RAP brut introuvable.');
        }
        $snap = $exec->getSnapshot() ?? [];
        foreach ($snap['controles'] ?? [] as $c) {
            if (strtoupper((string) ($c['niveau'] ?? '')) === 'BLOQUANT') {
                throw new DonneesInvalidesException('DIFF_SROT ou contrôle BLOQUANT sur la production d’exécution.');
            }
        }

        $opts = [
            'inclure_recettes' => (bool) ($options['inclure_recettes'] ?? false),
            'variante' => (string) ($options['variante'] ?? (
                empty($options['inclure_recettes']) ? 'titrisation' : 'standard'
            )),
            'loi' => (string) ($options['loi'] ?? 'LFI'),
        ];

        $version = $this->repository->prochaineVersion($exercice, $dateValeur);
        foreach ($this->repository->activesMemeDate($exercice, $dateValeur) as $ancienne) {
            $ancienne->setStatut(ResumeExecutionProduction::STATUT_REMPLACEE);
        }

        $prod = new ResumeExecutionProduction(
            $exercice,
            $version,
            $dateValeur,
            $opts,
            $execProductionId,
            $rapProductionId,
            $auteur?->getUserIdentifier(),
        );
        $prod->progresser(5, 'Résumé en file…');
        $this->em->persist($prod);
        $this->em->flush();
        $this->bus->dispatch(new ProduireResumeExecutionMessage((int) $prod->getId()));

        return $this->serialiser($prod);
    }

    public function executer(int $productionId): void
    {
        $prod = $this->exiger($productionId);
        try {
            $prod->progresser(20, 'Assemblage du document…');
            $this->em->flush();

            $exec = $this->execProdRepository->find((int) $prod->getExecProductionId());
            $snap = $exec?->getSnapshot() ?? [];
            $equilibre = [];
            try {
                $equilibre = $this->srotSituationService->equilibre(null);
            } catch (\Throwable) {
                $equilibre = ['lignes' => []];
            }

            $html = $this->htmlDocument($prod, $snap, $equilibre);
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $dir = $this->projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'sof'
                .\DIRECTORY_SEPARATOR.'resume-execution';
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                throw new DonneesInvalidesException('Dossier PDF inaccessible.');
            }
            $nom = sprintf('Analyse_Règlements - %s.pdf', $prod->getDateValeur()->format('Y-m-d'));
            $chemin = $dir.\DIRECTORY_SEPARATOR.$nom;
            file_put_contents($chemin, $dompdf->output());

            $prod->setFichierPdf($chemin);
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
            fn (ResumeExecutionProduction $p): array => $this->serialiser($p),
            $this->repository->lister($exercice),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $id): array
    {
        return $this->serialiser($this->exiger($id));
    }

    /**
     * @return array{chemin: string, nom: string}
     */
    public function telecharger(int $id): array
    {
        $prod = $this->exiger($id);
        $chemin = $prod->getFichierPdf();
        if ($chemin === null || !is_file($chemin)) {
            throw new DonneesInvalidesException('PDF indisponible.');
        }

        return ['chemin' => $chemin, 'nom' => basename($chemin)];
    }

    /**
     * @return array<string, mixed>
     */
    public function supprimer(int $id): array
    {
        $prod = $this->exiger($id);
        $prod->setStatut(ResumeExecutionProduction::STATUT_SUPPRIMEE);
        $this->em->flush();

        return $this->serialiser($prod);
    }

    /**
     * @param array<string, mixed> $snap
     * @param array<string, mixed> $equilibre
     */
    private function htmlDocument(
        ResumeExecutionProduction $prod,
        array $snap,
        array $equilibre,
    ): string {
        $opts = $prod->getOptions();
        $variante = (string) ($opts['variante'] ?? 'titrisation');
        $date = $prod->getDateValeur()->format('d/m/Y');
        $flux = ResumeExecutionCatalogue::lignesFlux($variante);
        $titres = $snap['titres'] ?? [];
        $tn = $snap['titres_natures'] ?? [];
        $missions = $snap['missions']['lignes'] ?? [];

        $rowsFlux = '';
        foreach ($flux as $l) {
            $pad = str_repeat('&nbsp;', max(0, $l['niveau']) * 4);
            $w = $l['gras'] ? 'font-weight:700;' : '';
            $rowsFlux .= sprintf(
                '<tr><td style="%s">%s%s</td><td style="text-align:right">—</td></tr>',
                $w,
                $pad,
                htmlspecialchars($l['libelle'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            );
        }

        $tableEtat = static function (array $lignes, string $titre): string {
            $h = '<h2>'.htmlspecialchars($titre, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'</h2><table width="100%" cellspacing="0" cellpadding="3" border="1"><tr>'
                .'<th>Libellé</th><th>Dotation</th><th>Ordonnancé</th><th>Règl. Ex</th><th>Règl. Ant</th></tr>';
            foreach (array_slice($lignes, 0, 80) as $l) {
                $fw = !empty($l['est_titre']) || !empty($l['est_total']) || (($l['bloc'] ?? '') === 'total')
                    ? 'font-weight:700;' : '';
                $h .= sprintf(
                    '<tr><td style="%s">%s</td><td align="right">%s</td><td align="right">%s</td><td align="right">%s</td><td align="right">%s</td></tr>',
                    $fw,
                    htmlspecialchars((string) ($l['libelle'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars((string) ($l['dotation'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars((string) ($l['ordonne'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars((string) ($l['regl_ex'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                    htmlspecialchars((string) ($l['regl_ant'] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                );
            }

            return $h.'</table>';
        };

        $nbEqui = count($equilibre['lignes'] ?? []);

        return <<<HTML
<!DOCTYPE html><html><head><meta charset="utf-8"><style>
body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#0f172a}
h1{font-size:18px} h2{font-size:13px;margin-top:18px}
.page{page-break-after:always} .last{page-break-after:auto}
table{border-collapse:collapse;width:100%} th{background:#e2e8f0}
</style></head><body>
<div class="page"><h1>GESPOF · SOF</h1><p>Analyse des Règlements</p><p>Situation au {$date}</p><p>Variante : {$variante}</p></div>
<div class="page"><h1>Sommaire</h1><ol>
<li>Garde</li><li>Sommaire</li><li>Résumé des flux</li><li>Équilibre SROT</li>
<li>Par titres</li><li>Titres et natures</li><li>Missions et programmes</li><li>RAP Synthèse</li>
</ol></div>
<div class="page"><h1>Résumé des flux</h1><table border="1" cellpadding="3">{$rowsFlux}</table></div>
<div class="page"><h1>Équilibre SROT</h1><p>{$nbEqui} ligne(s) d’équilibre.</p></div>
<div class="page">{$tableEtat($titres, 'Par titres')}</div>
<div class="page">{$tableEtat($tn, 'Titres et natures')}</div>
<div class="page">{$tableEtat($missions, 'Missions et programmes')}</div>
<div class="last"><h1>RAP Synthèse</h1><p>Production RAP #{$prod->getRapProductionId()} — état brut.</p></div>
</body></html>
HTML;
    }

    private function exiger(int $id): ResumeExecutionProduction
    {
        $p = $this->repository->find($id);
        if (!$p instanceof ResumeExecutionProduction) {
            throw new DonneesInvalidesException(sprintf('Résumé #%d introuvable.', $id));
        }

        return $p;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiser(ResumeExecutionProduction $p): array
    {
        return [
            'id' => $p->getId(),
            'exercice' => $p->getExercice(),
            'version' => $p->getVersion(),
            'date_valeur' => $p->getDateValeur()->format('Y-m-d'),
            'statut' => $p->getStatut(),
            'etat_job' => $p->getEtatJob(),
            'progression' => $p->getProgression(),
            'message_job' => $p->getMessageJob(),
            'erreur' => $p->getErreur(),
            'options' => $p->getOptions(),
            'exec_production_id' => $p->getExecProductionId(),
            'rap_production_id' => $p->getRapProductionId(),
            'fichier_pdf' => $p->getFichierPdf() !== null,
            'auteur' => $p->getAuteur(),
            'produit_le' => $p->getProduitLe()->format(\DateTimeInterface::ATOM),
        ];
    }
}
