<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Enum\Mois;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Import du fichier DGI (MOIS, MODE, CODE_SROT, MONTANT en FCFA), comparé ensuite aux montants de la
 * chaîne dans Rapprochement DGI. Les mois présents dans le fichier sont remplacés en entier ; si une
 * ligne est en erreur, rien n'est écrit. Aucun report SROT : la chaîne du mois s'en charge.
 */
final class DgiRapprochementService
{
    public const SOURCE = 'dgi-rapprochement';

    private const ERREURS_AFFICHEES = 5;

    public function __construct(
        private readonly PeriodeRepository $periodes,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly TraitementFiscalRepository $repository,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
    ) {
    }

    /**
     * @param int|null $periodeId période active : elle donne l'exercice, le mois vient du fichier
     *
     * @return array{message: string, mois: list<int>, montant_total: string}
     */
    public function importerExcel(UploadedFile $fichier, ?int $periodeId): array
    {
        $periode = $periodeId !== null ? $this->periodes->find($periodeId) : null;
        if (!$periode instanceof Periode) {
            throw new DonneesInvalidesException('Choisissez d’abord une période SROT : elle donne l’exercice du fichier DGI.');
        }
        $annee = $periode->getExercice()->getAnnee();
        $format = $this->formatImportRegistry->formatPourSource(self::SOURCE);
        $lignes = $this->verifier(
            $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format),
            $this->repository->periodesParMois($annee),
            $annee,
        );

        $total = '0.00';
        foreach ($lignes as $l) {
            $total = bcadd($total, $l['montant'], 2);
        }
        $mois = array_values(array_unique(array_column($lignes, 'mois')));
        sort($mois);
        $this->repository->remplacerFichierDgi($annee, $mois, $lignes);
        $u = $this->security->getUser();
        $this->journalAuditService->enregistrer('IMPORTER_DGI', 'recette_fiscale_mode', (string) $annee, $u instanceof Utilisateur ? $u : null, null, [
            'fichier' => $fichier->getClientOriginalName(),
            'mois' => $mois,
            'nb_lignes' => count($lignes),
            'montant_total' => $total,
        ]);

        return [
            'message' => sprintf(
                'Fichier DGI importé : %s %d.',
                implode(', ', array_map(static fn (int $m): string => mb_strtolower((string) Mois::tryFrom($m)?->libelle()), $mois)),
                $annee,
            ),
            'mois' => $mois,
            'montant_total' => $total,
        ];
    }

    /**
     * Lignes contrôlées, additionnées par mois, ligne SROT et mode.
     *
     * @param list<array<string, mixed>> $brutes
     * @param array<int, int>            $periodes mois → période SROT
     *
     * @return list<array{periode_id: int, mois: int, ligne_srot: string, mode: string, montant: string}>
     */
    private function verifier(array $brutes, array $periodes, int $annee): array
    {
        if ($brutes === []) {
            throw new DonneesInvalidesException('Fichier DGI vide.');
        }
        $codes = array_flip(array_map('strval', array_column(ImpotsNomenclature::lignes(), 'code')));
        $erreurs = [];
        $lignes = [];
        foreach ($brutes as $b) {
            $mois = (int) trim((string) ($b['MOIS'] ?? ''));
            $mode = ModeRecouvrement::tryFrom(mb_strtoupper(trim((string) ($b['MODE'] ?? ''))));
            $code = mb_strtoupper(trim((string) ($b['CODE_SROT'] ?? '')));
            $montant = self::montant($b['MONTANT'] ?? null);
            $erreur = match (true) {
                $mois < 1 || $mois > 12 => 'mois invalide (1 à 12)',
                !isset($periodes[$mois]) => sprintf('pas de période SROT pour %02d/%d', $mois, $annee),
                $mode === null => 'mode invalide (ETAX, SWIFT, NUMERAIRE ou BANCAIRE)',
                !isset($codes[$code]) => sprintf('« %s » n’est pas une ligne SROT des impôts', $code),
                $montant === null => 'montant illisible',
                default => null,
            };
            if ($erreur !== null || $mode === null || $montant === null) {
                $erreurs[] = sprintf('ligne %d : %s', (int) ($b['_ligne'] ?? 0), $erreur);
                continue;
            }
            $cle = $mois.'|'.$code.'|'.$mode->value;
            $lignes[$cle] ??= ['periode_id' => $periodes[$mois], 'mois' => $mois, 'ligne_srot' => $code, 'mode' => $mode->value, 'montant' => '0.00'];
            $lignes[$cle]['montant'] = bcadd($lignes[$cle]['montant'], $montant, 2);
        }
        if ($erreurs !== []) {
            $reste = count($erreurs) - self::ERREURS_AFFICHEES;
            throw new DonneesInvalidesException(sprintf(
                'Fichier DGI refusé, %s%s.',
                implode(' ; ', array_slice($erreurs, 0, self::ERREURS_AFFICHEES)),
                $reste > 0 ? sprintf(' ; et %d autre(s) erreur(s)', $reste) : '',
            ));
        }

        return array_values($lignes);
    }

    /**
     * Montant d'une cellule, lue telle qu'Excel l'affiche : « 1,234,567 » (séparateur de milliers
     * anglais), « 1 234 567,50 » ou 1234567.5. null s'il est illisible, jamais zéro par défaut.
     */
    private static function montant(mixed $valeur): ?string
    {
        $brut = preg_replace('/[\s\x{00A0}\x{202F}]/u', '', (string) ($valeur ?? '')) ?? '';
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $brut) === 1) {
            $brut = str_replace(',', '', $brut);
        }
        $brut = str_replace(',', '.', $brut);

        return preg_match('/^-?\d{1,18}(\.\d+)?$/', $brut) === 1 ? bcadd($brut, '0', 2) : null;
    }
}
