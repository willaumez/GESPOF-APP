<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcCdel;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** F6 · Situation des crédits délégués (source dc-cdel). */
class DcCdelService
{
    public const SOURCE = 'dc-cdel';
    private const PRESET = 'dc-cdel';

    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly PeriodeImportResolver $periodeResolver,
        private readonly ImportLotWriter $importLotWriter,
        private readonly EntityManagerInterface $em,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly FormatImportRegistry $formatImportRegistry,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function importerOracle(string $dateDebut, string $dateFin, ?int $periodeId = null): array
    {
        ImportLotWriter::preparerVolumineux();
        [$debut, $fin] = $this->periodeResolver->validerDates($dateDebut, $dateFin);
        $periode = $this->periodeResolver->resoudre($periodeId, $fin);
        $exercice = $periode->getExercice()->getAnnee();

        try {
            $brutes = $this->scriptPoolSof->extraireDcSituationCreditsDelegues($exercice, null);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Extraction CDEL impossible : '.$e->getMessage());
        }

        $acceptees = [];
        foreach ($brutes as $l) {
            $norm = $this->normaliserOracle($l);
            if ($norm === null) {
                continue;
            }
            $acceptees[] = $norm;
        }

        return $this->persister(
            $periode,
            $acceptees,
            $debut,
            $fin,
            'oracle',
            sprintf('cdel_%d_%s', $exercice, $fin->format('Ymd')),
            null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function importerExcel(
        UploadedFile $fichier,
        ?int $periodeId = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
    ): array {
        ImportLotWriter::preparerVolumineux();
        $periode = $this->periodeResolver->resoudre($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $debut = new \DateTimeImmutable(sprintf('%d-01-01', $annee));
        $fin = (new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, $periode->getMois())))->modify('last day of this month');
        if ($dateDebut && $dateFin) {
            [$debut, $fin] = $this->periodeResolver->validerDates($dateDebut, $dateFin);
        }

        $format = $this->formatImportRegistry->formatPourSource(self::PRESET);
        $lignesBrutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = [];
        foreach ($lignesBrutes as $l) {
            $norm = $this->normaliserExcel($l);
            if ($norm === null) {
                continue;
            }
            $acceptees[] = $norm;
        }

        return $this->persister(
            $periode,
            $acceptees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: 'cdel.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
        );
    }

    /**
     * Filtre F6 / règle 8 SPEC-RAP : RAP strictement > 0.
     *
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>|null
     */
    public static function filtrerRapPositif(array $ligne): ?array
    {
        $rap = LigneImportUtilitaire::montant($ligne['rap'] ?? '0');
        if (!LigneImportUtilitaire::cdelRapPositif($rap)) {
            return null;
        }
        $ligne['rap'] = $rap;

        return $ligne;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>|null
     */
    private function normaliserOracle(array $ligne): ?array
    {
        $rap = LigneImportUtilitaire::montant(
            LigneImportUtilitaire::cellule($ligne, 'RAP')
                ?? LigneImportUtilitaire::cellule($ligne, 'RESTE_A_PAYER'),
        );
        $mDel = LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_DEL'));
        $mRegl = LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_REGL'));

        return self::filtrerRapPositif([
            'aagest' => LigneImportUtilitaire::entier(LigneImportUtilitaire::cellule($ligne, 'AAGEST')),
            'n_ad' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'N_AD'), 32),
            'c_titr' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'C_TITR'), 16),
            'rap' => $rap,
            'm_del' => $mDel,
            'm_regl' => $mRegl,
            'payload' => $ligne,
        ]);
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>|null
     */
    private function normaliserExcel(array $ligne): ?array
    {
        return self::filtrerRapPositif([
            'aagest' => LigneImportUtilitaire::entier($ligne['AAGEST'] ?? null),
            'n_ad' => LigneImportUtilitaire::texte($ligne['N_AD'] ?? null, 32),
            'c_titr' => LigneImportUtilitaire::texte($ligne['C_TITR'] ?? null, 16),
            'rap' => LigneImportUtilitaire::montant($ligne['RAP'] ?? '0'),
            'm_del' => LigneImportUtilitaire::montant($ligne['M_DEL'] ?? '0'),
            'payload' => $ligne,
        ]);
    }

    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, mixed>
     */
    private function persister(
        $periode,
        array $lignes,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        string $mode,
        string $fichierNom,
        ?string $sha,
    ): array {
        $total = '0.00';
        foreach ($lignes as $l) {
            $total = bcadd($total, (string) $l['rap'], 2);
        }

        $res = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F6,
            [
                'source_libelle' => 'Situation des crédits délégués (CDEL)',
                'date_debut' => $debut->format('Y-m-d'),
                'date_fin' => $fin->format('Y-m-d'),
                'mode' => $mode,
            ],
            \count($lignes),
            $total,
            $fichierNom,
            $sha,
            function (LotImport $lot) use ($lignes): int {
                $n = 0;
                foreach ($lignes as $l) {
                    $e = new DcCdel($lot);
                    $e->setAagest($l['aagest'] ?? null);
                    $e->setNAd($l['n_ad'] ?? null);
                    $e->setCTitr($l['c_titr'] ?? null);
                    $e->setRap((string) $l['rap']);
                    $e->setMDel((string) ($l['m_del'] ?? '0.00'));
                    $e->setPayload(\is_array($l['payload'] ?? null) ? $l['payload'] : null);
                    $this->em->persist($e);
                    ++$n;
                    if ($n % 250 === 0) {
                        $this->em->flush();
                    }
                }
                $this->em->flush();

                return $n;
            },
        );

        return array_merge($res, [
            'message' => sprintf('%d ligne(s) CDEL importée(s).', $res['nb_lignes']),
        ]);
    }
}