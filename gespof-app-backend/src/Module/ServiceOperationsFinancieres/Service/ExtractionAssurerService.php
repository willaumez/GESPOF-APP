<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionDefinition;
use App\Module\ServiceOperationsFinancieres\Extraction\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Extraction\PeriodeParDefaut;
use App\Module\ServiceOperationsFinancieres\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Support\ExtractionVerrou;
use App\Module\ServiceOperationsFinancieres\Support\PlageDates;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Lot 18 — assure les données Oracle pour une plage topbar (frais / extrait / aperçu / excel / figé).
 */
final class ExtractionAssurerService
{
    public function __construct(
        private readonly ExtractionRegistry $registry,
        private readonly ExtractionOrchestrateurService $orchestrateur,
        private readonly LotImportRepository $lotImportRepository,
        private readonly LotAffichageResolver $lotAffichageResolver,
        private readonly EntityManagerInterface $em,
        private readonly LoggerInterface $logger,
        private readonly int $fraicheurMinutes = 30,
    ) {
    }

    /**
     * @param list<string> $presets
     *
     * @return array{presets: list<array<string, mixed>>, plage: array<string, mixed>}
     */
    public function assurer(PlageDates $plage, array $presets, bool $forcer = false): array
    {
        // Lectures Oracle volumineuses (pétrole / douanes) : éviter OOM 128M
        // qui coupe la réponse HTTP → le navigateur affiche à tort une erreur CORS.
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
            @ini_set('max_execution_time', '300');
        }

        if ($presets === []) {
            throw new DonneesInvalidesException('Au moins un preset est requis.');
        }

        $out = [];
        /** @var array<string, array<string, mixed>> $dejaExtraitParSource */
        $dejaExtraitParSource = [];

        foreach ($presets as $codeBrut) {
            $code = (string) $codeBrut;
            $def = $this->registry->trouver($code);
            $sourceLot = $def instanceof ExtractionDefinition
                ? ($def->sourceLot ?? $def->code)
                : $code;

            // ig-douanes + ig-rusid partagent la même extraction (importer).
            if (isset($dejaExtraitParSource[$sourceLot]) && $def instanceof ExtractionDefinition && $def->oracleDisponible()) {
                $copie = $dejaExtraitParSource[$sourceLot];
                $copie['preset'] = $code;
                $copie['libelle'] = $def->libelle;
                $out[] = $copie;
                continue;
            }

            $resultat = $this->assurerUn($plage, $code, $forcer);
            $out[] = $resultat;
            if (\in_array($resultat['statut'] ?? '', ['extrait', 'apercu', 'frais'], true)) {
                $dejaExtraitParSource[$sourceLot] = $resultat;
            }
        }

        return [
            'presets' => $out,
            'plage' => [
                'debut' => $plage->debutIso(),
                'fin' => $plage->finIso(),
                'periode_id' => $plage->periode?->getId(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function assurerUn(PlageDates $plage, string $code, bool $forcer): array
    {
        $def = $this->registry->trouver($code);
        if (!$def instanceof ExtractionDefinition) {
            return $this->statutErreur($code, null, 'Preset inconnu.', $plage);
        }

        if (!$def->oracleDisponible() || $def->periode === PeriodeParDefaut::AUCUNE || $def->depotExcelUniquement) {
            $lot = $this->lotAffichageResolver->resoudre($def->sourceLot ?? $code, $plage, false);

            return $this->serialiserPreset($def, $plage, 'fichier', 'apercu', $lot, null);
        }

        $eff = $plage->effective($def->periode);
        $debutEff = $eff['debut'];
        $finEff = $eff['fin'];
        // Pour EXERCICE_A_DATE / DEPUIS_2014, la plage d'affichage du resolver = plage effective.
        $plageEff = new PlageDates($debutEff, $finEff, $plage->periode);

        $periode = $plage->periode;
        if (!$periode instanceof Periode) {
            return $this->statutErreur($code, $def, 'Aucune période SROT pour la date de fin.', $plage, $debutEff, $finEff);
        }

        $figee = \in_array(
            $periode->getStatut(),
            [StatutPeriode::VALIDEE, StatutPeriode::PUBLIEE, StatutPeriode::EN_CONTROLE],
            true,
        );

        $modeEnregistre = $plage->estPlageMoisEnregistrable($def->periode)
            && $periode->getStatut() === StatutPeriode::OUVERTE;

        // Période figée : pas d'extraction sauf forcer → aperçu.
        if ($figee && !$forcer) {
            $lot = $this->lotAffichageResolver->resoudre($def->sourceLot ?? $code, $plageEff, false);

            return $this->serialiserPreset($def, $plage, 'fige', 'apercu', $lot, null, $debutEff, $finEff);
        }
        if ($figee && $forcer) {
            $modeEnregistre = false;
        }

        // Excel prioritaire (sauf forcer = Remplacer par Oracle).
        $lotExcel = $this->trouverLotExcelActif($periode, $def->sourceLot ?? $code);
        if ($lotExcel instanceof LotImport && !$forcer) {
            return $this->serialiserPreset($def, $plage, 'excel', 'enregistre', $lotExcel, null, $debutEff, $finEff);
        }

        $mode = $modeEnregistre ? 'enregistre' : 'apercu';

        if (!$forcer) {
            $lotFrais = $this->trouverLotOracleFrais($periode, $def, $debutEff, $finEff, $modeEnregistre);
            if ($lotFrais instanceof LotImport) {
                return $this->serialiserPreset($def, $plage, 'frais', $mode, $lotFrais, null, $debutEff, $finEff);
            }
        }

        $verrou = ExtractionVerrou::pour($code, $debutEff->format('Y-m-d'), $finEff->format('Y-m-d'));
        if (!$verrou->acquerir()) {
            return $this->serialiserPreset($def, $plage, 'en_cours', $mode, null, null, $debutEff, $finEff);
        }

        try {
            $surcharges = [
                $code => [
                    'date_debut' => $debutEff->format('Y-m-d'),
                    'date_fin' => $finEff->format('Y-m-d'),
                    'apercu' => !$modeEnregistre,
                ],
            ];
            $lancement = $this->orchestrateur->creerLancement(
                (int) $periode->getId(),
                [$code],
                $finEff->format('Y-m-d'),
                $surcharges,
            );
            $max = 40;
            while (($lancement['statut'] ?? '') === 'EN_COURS' && $max-- > 0) {
                $lancement = $this->orchestrateur->avancer((int) $lancement['id']);
            }

            $this->marquerLotsApercuSiBesoin(
                $periode,
                $def->sourceLot ?? $code,
                !$modeEnregistre,
                $debutEff,
                $finEff,
            );

            $lot = $this->lotAffichageResolver->resoudre(
                $def->sourceLot ?? $code,
                $plageEff,
                !$modeEnregistre,
            );

            $this->logger->info('sof.extraction.assurer', [
                'preset' => $code,
                'plage' => [$debutEff->format('Y-m-d'), $finEff->format('Y-m-d')],
                'mode' => $mode,
                'lot_id' => $lot?->getId(),
                'lancement_id' => $lancement['id'] ?? null,
            ]);

            $erreur = null;
            foreach ($lancement['elements'] ?? [] as $el) {
                if (($el['code_preset'] ?? null) === $code && ($el['statut'] ?? '') === 'ERREUR') {
                    $erreur = (string) ($el['message'] ?? 'Erreur Oracle');
                }
            }
            if (($lancement['statut'] ?? '') === 'ERREUR' && $erreur === null) {
                $erreur = (string) ($lancement['message'] ?? 'Erreur Oracle');
            }
            if ($erreur !== null) {
                $dernier = $this->lotAffichageResolver->resoudre($def->sourceLot ?? $code, $plageEff, false);

                return $this->serialiserPreset(
                    $def,
                    $plage,
                    'erreur',
                    $mode,
                    $dernier,
                    (int) ($lancement['id'] ?? 0) ?: null,
                    $debutEff,
                    $finEff,
                    $erreur,
                );
            }

            return $this->serialiserPreset(
                $def,
                $plage,
                $modeEnregistre ? 'extrait' : 'apercu',
                $mode,
                $lot,
                (int) ($lancement['id'] ?? 0) ?: null,
                $debutEff,
                $finEff,
            );
        } finally {
            $verrou->liberer();
        }
    }

    private function marquerLotsApercuSiBesoin(
        Periode $periode,
        string $sourceLot,
        bool $apercu,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
    ): void {
        if (!$apercu) {
            return;
        }

        $debutIso = $debut->format('Y-m-d');
        $finIso = $fin->format('Y-m-d');
        $dejaApercu = false;
        /** @var list<LotImport> $candidats */
        $candidats = [];

        foreach ($this->lotImportRepository->listerActifsParPeriode((int) $periode->getId()) as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== $sourceLot) {
                continue;
            }
            if (($p['date_debut'] ?? null) !== $debutIso
                || ($p['date_fin'] ?? null) !== $finIso
            ) {
                continue;
            }
            if (($p['apercu'] ?? false) === true) {
                $dejaApercu = true;
                continue;
            }
            $candidats[] = $lot;
        }

        // Un lot aperçu existe déjà pour cette plage : ne pas retoucher les autres
        // (sinon collision sur uniq_sof_lot_import_actif_periode_format_params).
        if ($dejaApercu || $candidats === []) {
            return;
        }

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            $p['apercu'] = true;
            $p['plage_debut'] = $debutIso;
            $p['plage_fin'] = $finIso;
            $lot->setParametres($p);
        }

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException $e) {
            // Affichage temps réel : ne pas faire échouer assurer pour un marquage aperçu.
            $this->em->clear();
            $this->logger->warning('sof.extraction.assurer.apercu_collision', [
                'source' => $sourceLot,
                'debut' => $debutIso,
                'fin' => $finIso,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function trouverLotExcelActif(Periode $periode, string $sourceLot): ?LotImport
    {
        foreach ($this->lotImportRepository->listerActifsParPeriode((int) $periode->getId()) as $lot) {
            if ($lot->getStatut() !== StatutLotImport::ACTIF) {
                continue;
            }
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== $sourceLot) {
                continue;
            }
            if (($p['apercu'] ?? false) === true) {
                continue;
            }
            $mode = strtolower((string) ($p['mode'] ?? ''));
            if ($mode === 'excel') {
                return $lot;
            }
            // Fichier nommé sans mode oracle explicite.
            if ($mode !== 'oracle' && $lot->getFichierNom() !== null && $lot->getFichierNom() !== ''
                && !str_starts_with((string) $lot->getFichierNom(), 'ig_')
                && !str_starts_with((string) $lot->getFichierNom(), 'rusid_')
            ) {
                return $lot;
            }
        }

        return null;
    }

    private function trouverLotOracleFrais(
        Periode $periode,
        ExtractionDefinition $def,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        bool $enregistre,
    ): ?LotImport {
        $source = $def->sourceLot ?? $def->code;
        $seuil = new \DateTimeImmutable(sprintf('-%d minutes', max(1, $this->fraicheurMinutes)));
        foreach ($this->lotImportRepository->listerActifsParPeriode((int) $periode->getId()) as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) !== $source) {
                continue;
            }
            if (strtolower((string) ($p['mode'] ?? 'oracle')) === 'excel') {
                continue;
            }
            $estApercu = (bool) ($p['apercu'] ?? false);
            if ($enregistre && $estApercu) {
                continue;
            }
            if (!$enregistre && !$estApercu) {
                continue;
            }
            $d = (string) ($p['date_debut'] ?? $p['plage_debut'] ?? '');
            $f = (string) ($p['date_fin'] ?? $p['plage_fin'] ?? '');
            if ($d !== $debut->format('Y-m-d') || $f !== $fin->format('Y-m-d')) {
                continue;
            }
            if ($lot->getImporteLe() >= $seuil) {
                return $lot;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserPreset(
        ExtractionDefinition $def,
        PlageDates $plage,
        string $statut,
        string $mode,
        ?LotImport $lot,
        ?int $lancementId,
        ?\DateTimeImmutable $debutEff = null,
        ?\DateTimeImmutable $finEff = null,
        ?string $message = null,
    ): array {
        $eff = $plage->effective($def->periode);
        $debut = $debutEff ?? $eff['debut'];
        $fin = $finEff ?? $eff['fin'];

        return [
            'preset' => $def->code,
            'libelle' => $def->libelle,
            'statut' => $statut,
            'mode' => $mode,
            'plage_effective' => [
                'debut' => $debut->format('Y-m-d'),
                'fin' => $fin->format('Y-m-d'),
                'ignore_debut_topbar' => $eff['ignore_debut_topbar'],
            ],
            'lot_id' => $lot?->getId(),
            'extrait_le' => $lot?->getImporteLe()->format('c'),
            'nb_lignes' => $lot?->getNbLignes(),
            'montant_total' => $lot?->getMontantTotal(),
            'fichier_nom' => $lot?->getFichierNom(),
            'lancement_id' => $lancementId,
            'message' => $message,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function statutErreur(
        string $code,
        ?ExtractionDefinition $def,
        string $message,
        PlageDates $plage,
        ?\DateTimeImmutable $debut = null,
        ?\DateTimeImmutable $fin = null,
    ): array {
        return [
            'preset' => $code,
            'libelle' => $def?->libelle ?? $code,
            'statut' => 'erreur',
            'mode' => 'apercu',
            'plage_effective' => [
                'debut' => ($debut ?? $plage->debut)->format('Y-m-d'),
                'fin' => ($fin ?? $plage->fin)->format('Y-m-d'),
                'ignore_debut_topbar' => false,
            ],
            'lot_id' => null,
            'extrait_le' => null,
            'nb_lignes' => null,
            'montant_total' => null,
            'fichier_nom' => null,
            'lancement_id' => null,
            'message' => $message,
        ];
    }
}
