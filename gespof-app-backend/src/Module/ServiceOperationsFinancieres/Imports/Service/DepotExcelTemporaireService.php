<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Dépôt Excel hors sof_lot_import (fichiers + index JSON sous var/sof-depot-excel).
 */
final class DepotExcelTemporaireService
{
    public function __construct(
        private readonly ExtractionRegistry $registry,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly FormatImportRegistry $formatImportRegistry,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    /**
     * @return array{
     *   id: string,
     *   preset: string,
     *   libelle: string,
     *   fichier_nom: string,
     *   depose_le: string,
     *   nb_lignes: int,
     *   periode_id: int|null,
     *   plage: array{debut: string|null, fin: string|null},
     *   source: string
     * }
     */
    public function deposer(
        string $preset,
        UploadedFile $fichier,
        ?int $periodeId = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
    ): array {
        $def = $this->registry->trouver($preset);
        if ($def === null) {
            throw new DonneesInvalidesException(sprintf('Preset inconnu : %s', $preset));
        }
        if ($def->oracleDisponible() && !$def->depotExcelUniquement) {
            // Dual Oracle/Excel : le dépôt fichier reste autorisé pour les 11 Excel-only
            // et comme secours ; les presets Oracle live n'utilisent plus les lots.
        }

        $dir = $this->dossierPreset($preset);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new DonneesInvalidesException('Impossible de créer le dossier de dépôt Excel.');
        }

        $id = bin2hex(random_bytes(8));
        $ext = pathinfo($fichier->getClientOriginalName() ?: 'depot.xlsx', PATHINFO_EXTENSION) ?: 'xlsx';
        $fichierPath = $dir.\DIRECTORY_SEPARATOR.$id.'.'.$ext;
        $fichier->move($dir, $id.'.'.$ext);

        $lignes = [];
        try {
            $format = $this->formatImportRegistry->formatPourSource($preset);
            $lignes = $this->lecteurFichierExcelImport->lireComplet($fichierPath, $format);
        } catch (\Throwable) {
            // Fichier conservé même si le parseur n'est pas branché pour ce preset.
            $lignes = [];
        }

        $meta = [
            'id' => $id,
            'preset' => $preset,
            'libelle' => $def->libelle,
            'fichier_nom' => $fichier->getClientOriginalName() ?: basename($fichierPath),
            'fichier_path' => $fichierPath,
            'depose_le' => (new \DateTimeImmutable())->format('c'),
            'nb_lignes' => \count($lignes),
            'periode_id' => $periodeId,
            'plage' => ['debut' => $dateDebut, 'fin' => $dateFin],
            'source' => 'excel_temp',
        ];
        file_put_contents(
            $dir.\DIRECTORY_SEPARATOR.$id.'.meta.json',
            json_encode($meta, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
        );
        // Aperçu borné pour relecture page (hors sof_lot_import).
        file_put_contents(
            $dir.\DIRECTORY_SEPARATOR.$id.'.lignes.json',
            json_encode(\array_slice($lignes, 0, 5000), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE),
        );

        return [
            'id' => $id,
            'preset' => $preset,
            'libelle' => $def->libelle,
            'fichier_nom' => $meta['fichier_nom'],
            'depose_le' => $meta['depose_le'],
            'nb_lignes' => $meta['nb_lignes'],
            'periode_id' => $periodeId,
            'plage' => $meta['plage'],
            'source' => 'excel_temp',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lister(string $preset): array
    {
        $dir = $this->dossierPreset($preset);
        if (!is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (glob($dir.\DIRECTORY_SEPARATOR.'*.meta.json') ?: [] as $metaFile) {
            $raw = file_get_contents($metaFile);
            if ($raw === false) {
                continue;
            }
            try {
                $meta = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            if (!\is_array($meta)) {
                continue;
            }
            $out[] = [
                'id' => $meta['id'] ?? basename($metaFile, '.meta.json'),
                'preset' => $meta['preset'] ?? $preset,
                'libelle' => $meta['libelle'] ?? $preset,
                'fichier_nom' => $meta['fichier_nom'] ?? null,
                'depose_le' => $meta['depose_le'] ?? null,
                'nb_lignes' => (int) ($meta['nb_lignes'] ?? 0),
                'periode_id' => $meta['periode_id'] ?? null,
                'plage' => $meta['plage'] ?? ['debut' => null, 'fin' => null],
                'source' => 'excel_temp',
            ];
        }
        usort(
            $out,
            static fn (array $a, array $b): int => strcmp((string) ($b['depose_le'] ?? ''), (string) ($a['depose_le'] ?? '')),
        );

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Fichiers déposés pour un preset, du plus récent au plus ancien, avec leur chemin : pour les relire
     * en entier (l'aperçu enregistré s'arrête à 5 000 lignes).
     *
     * @return list<array{id: string, fichier_nom: string, fichier_path: string, depose_le: string, periode_id: ?int, debut: ?string, fin: ?string}>
     */
    public function fichiersDeposes(string $preset): array
    {
        $out = [];
        foreach (glob($this->dossierPreset($preset).\DIRECTORY_SEPARATOR.'*.meta.json') ?: [] as $metaFile) {
            try {
                $meta = json_decode((string) file_get_contents($metaFile), true, 512, \JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                continue;
            }
            if (!\is_array($meta) || !isset($meta['fichier_path'])) {
                continue;
            }
            $out[] = [
                'id' => (string) ($meta['id'] ?? basename($metaFile, '.meta.json')),
                'fichier_nom' => (string) ($meta['fichier_nom'] ?? basename((string) $meta['fichier_path'])),
                'fichier_path' => (string) $meta['fichier_path'],
                'depose_le' => (string) ($meta['depose_le'] ?? ''),
                // Période de la topbar au dépôt (le mois couvert par l'état du service).
                'periode_id' => isset($meta['periode_id']) && is_numeric($meta['periode_id']) ? (int) $meta['periode_id'] : null,
                'debut' => \is_string($meta['plage']['debut'] ?? null) && $meta['plage']['debut'] !== '' ? $meta['plage']['debut'] : null,
                'fin' => \is_string($meta['plage']['fin'] ?? null) && $meta['plage']['fin'] !== '' ? $meta['plage']['fin'] : null,
            ];
        }
        usort($out, static fn (array $a, array $b): int => strcmp($b['depose_le'], $a['depose_le']));

        return $out;
    }

    public function lire(string $preset, string $id, int $page = 1, int $pageSize = 50): array
    {
        $dir = $this->dossierPreset($preset);
        $metaFile = $dir.\DIRECTORY_SEPARATOR.$id.'.meta.json';
        $lignesFile = $dir.\DIRECTORY_SEPARATOR.$id.'.lignes.json';
        if (!is_file($metaFile)) {
            throw new DonneesInvalidesException(sprintf('Dépôt Excel %s/%s introuvable.', $preset, $id));
        }
        $meta = json_decode((string) file_get_contents($metaFile), true, 512, \JSON_THROW_ON_ERROR);
        $lignes = is_file($lignesFile)
            ? (json_decode((string) file_get_contents($lignesFile), true, 512, \JSON_THROW_ON_ERROR) ?: [])
            : [];
        if (!\is_array($lignes)) {
            $lignes = [];
        }
        $page = max(1, $page);
        $pageSize = min(200, max(1, $pageSize));
        $nombre = \count($lignes);
        $pages = $nombre > 0 ? (int) ceil($nombre / $pageSize) : 0;
        if ($pages > 0 && $page > $pages) {
            $page = $pages;
        }

        return [
            'id' => $id,
            'preset' => $preset,
            'libelle' => $meta['libelle'] ?? $preset,
            'fichier_nom' => $meta['fichier_nom'] ?? null,
            'depose_le' => $meta['depose_le'] ?? null,
            'nb_lignes' => $nombre,
            'periode_id' => $meta['periode_id'] ?? null,
            'plage' => $meta['plage'] ?? ['debut' => null, 'fin' => null],
            'page' => $page,
            'page_size' => $pageSize,
            'pages' => $pages,
            'lignes' => $nombre > 0 ? \array_slice($lignes, ($page - 1) * $pageSize, $pageSize) : [],
            'source' => 'excel_temp',
        ];
    }

    private function dossierPreset(string $preset): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', $preset) ?? $preset;

        return $this->projectDir.\DIRECTORY_SEPARATOR.'var'.\DIRECTORY_SEPARATOR.'sof-depot-excel'.\DIRECTORY_SEPARATOR.$safe;
    }
}
