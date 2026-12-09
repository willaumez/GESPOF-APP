<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ImportExcelMoteur
{
    public function __construct(
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly ImportApercuCache $importApercuCache,
        private readonly ImportExcelDispatch $importExcelDispatch,
        private readonly ImportLotStubService $importLotStubService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function apercu(
        string $source,
        UploadedFile $fichier,
        ?int $periodeId = null,
    ): array {
        $format = $this->formatImportRegistry->formatPourSource($source);
        $this->validerExtension($fichier);

        $chemin = $this->copierDansTemporaire($fichier);
        $analyse = $this->lecteurFichierExcelImport->analyser($chemin, $format);
        $sha = hash_file('sha256', $chemin) ?: null;

        $jeton = null;
        if ($analyse['controle']['valide'] && $analyse['nb_lignes'] > 0) {
            $jeton = $this->importApercuCache->enregistrer([
                'source' => $source,
                'periode_id' => $periodeId,
                'fichier' => $chemin,
                'fichier_nom' => $fichier->getClientOriginalName() ?: basename($chemin),
                'fichier_sha' => $sha,
                'nb_lignes' => $analyse['nb_lignes'],
                'montant_total' => $analyse['montant_total'],
                'format' => $format->code(),
            ]);
        }

        return [
            'source' => $source,
            'format' => $format->code(),
            'jeton' => $jeton,
            'controle' => $analyse['controle'],
            'nb_lignes' => $analyse['nb_lignes'],
            'montant_total' => $analyse['montant_total'],
            'apercu' => $analyse['apercu'],
            'anomalies' => $analyse['anomalies'],
            'message' => $analyse['controle']['valide']
                ? 'Aperçu prêt — aucune écriture en base tant que vous n\'avez pas validé.'
                : 'Colonnes obligatoires manquantes — corrigez le fichier ou téléchargez le modèle.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function valider(
        string $source,
        string $jeton,
        ?int $periodeId = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
        ?string $sens = null,
    ): array {
        $cache = $this->importApercuCache->recuperer($jeton);
        if ($cache === null || ($cache['source'] ?? '') !== $source) {
            throw new DonneesInvalidesException('Jeton d\'aperçu expiré ou invalide. Relancez un aperçu.');
        }

        $chemin = (string) $cache['fichier'];
        if (!is_file($chemin)) {
            throw new DonneesInvalidesException('Fichier d\'aperçu introuvable — relancez un aperçu.');
        }

        $pid = $periodeId ?? (is_numeric($cache['periode_id'] ?? null) ? (int) $cache['periode_id'] : null);
        $uploaded = new UploadedFile($chemin, (string) ($cache['fichier_nom'] ?? 'import.xlsx'), null, null, true);

        $resultat = $this->importExcelDispatch->valider($source, $uploaded, $pid, $dateDebut, $dateFin, $sens);
        if ($resultat === null) {
            $resultat = $this->importLotStubService->persisterStub(
                $source,
                $pid,
                (int) ($cache['nb_lignes'] ?? 0),
                (string) ($cache['montant_total'] ?? '0.00'),
                (string) ($cache['fichier_nom'] ?? 'import.xlsx'),
                $cache['fichier_sha'] ?? null,
            );
        }

        $this->importApercuCache->invalider($jeton);

        return array_merge($resultat, [
            'source' => $source,
            'message' => $resultat['message'] ?? 'Import validé.',
        ]);
    }

    private function validerExtension(UploadedFile $fichier): void
    {
        $ext = strtolower($fichier->getClientOriginalExtension() ?: '');
        if (!\in_array($ext, ['xlsx', 'xls', 'csv'], true)) {
            throw new DonneesInvalidesException('Fichier attendu : Excel (.xlsx / .xls) ou CSV.');
        }
    }

    private function copierDansTemporaire(UploadedFile $fichier): string
    {
        $ext = strtolower($fichier->getClientOriginalExtension() ?: 'xlsx');
        $chemin = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_apercu_'.bin2hex(random_bytes(8)).'.'.$ext;
        if (!@copy($fichier->getPathname(), $chemin)) {
            throw new DonneesInvalidesException('Impossible de préparer le fichier pour l\'aperçu.');
        }

        return $chemin;
    }
}