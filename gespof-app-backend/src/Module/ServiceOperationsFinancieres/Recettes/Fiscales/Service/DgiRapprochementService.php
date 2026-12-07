<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ImportLotWriter;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\RecettesFiscalesDgiVersement;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Dépôt DGI-MODE (preset dgi-rapprochement) → lot dgi + grille par mode. */
class DgiRapprochementService
{
    public const SOURCE = 'dgi';

    public function __construct(
        private readonly PeriodeImportResolver $periodeResolver,
        private readonly ImportLotWriter $importLotWriter,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly RecettesFiscalesModeService $recettesFiscalesModeService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function importerExcel(UploadedFile $fichier, ?int $periodeId = null): array
    {
        ImportLotWriter::preparerVolumineux();
        $periode = $this->periodeResolver->resoudre($periodeId);
        $format = $this->formatImportRegistry->formatPourSource('dgi-rapprochement');
        $brutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);

        $lignesMode = [];
        $total = '0.00';
        foreach ($brutes as $l) {
            $mode = ModeRecouvrement::tryFrom(strtoupper(trim((string) ($l['MODE'] ?? ''))));
            if (!$mode instanceof ModeRecouvrement) {
                throw new DonneesInvalidesException('Mode de recouvrement invalide dans le fichier DGI.');
            }
            $code = trim((string) ($l['CODE_SROT'] ?? ''));
            if ($code === '') {
                $code = trim((string) ($l['RUBRIQUE'] ?? ''));
            }
            if ($code === '') {
                throw new DonneesInvalidesException('Code SROT / rubrique manquant.');
            }
            $mois = (int) ($l['MOIS'] ?? 0);
            if ($mois < 1 || $mois > 12) {
                throw new DonneesInvalidesException('Mois invalide (1-12).');
            }
            $montant = LigneImportUtilitaire::montant($l['MONTANT'] ?? '0');
            $total = bcadd($total, $montant, 2);
            $lignesMode[] = [
                'rubrique_code' => $code,
                'mode' => $mode->value,
                'mois' => $mois,
                'montant' => $montant,
            ];
        }

        if ($lignesMode === []) {
            throw new DonneesInvalidesException('Fichier DGI vide.');
        }

        $lotRes = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F12,
            [
                'source_libelle' => 'Rapprochement DGCPT ↔ DGI',
                'format_definition' => 'DGI-MODE',
                'mode' => 'excel',
            ],
            \count($lignesMode),
            $total,
            $fichier->getClientOriginalName() ?: 'dgi.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
            static fn (): int => 0,
        );

        $etat = $this->recettesFiscalesModeService->enregistrer($periode->getId(), $lignesMode);

        return array_merge($lotRes, [
            'message' => sprintf('%d ligne(s) DGI enregistrée(s).', \count($lignesMode)),
            'recettes_fiscales' => $etat,
            'source' => RecettesFiscalesDgiVersement::SOURCE,
        ]);
    }
}