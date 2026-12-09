<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgDeversement;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** F9 · Déversements solde et pension (source ig-deversements). */
class IgDeversementsService
{
    public const SOURCE = 'ig-deversements';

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

        try {
            $brutes = $this->scriptPoolSof->extraireDepensesEtatsLiquidation(
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Extraction RCDD impossible : '.$e->getMessage());
        }

        $acceptees = array_map(fn (array $l): array => $this->normaliserOracle($l), $brutes);

        return $this->persister($periode, $acceptees, $debut, $fin, 'oracle', sprintf('rcdd_%s_%s', $debut->format('Ymd'), $fin->format('Ymd')), null);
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
        [$debut, $fin] = $this->datesParDefaut($periode);
        if ($dateDebut && $dateFin) {
            [$debut, $fin] = $this->periodeResolver->validerDates($dateDebut, $dateFin);
        }

        $format = $this->formatImportRegistry->formatPourSource('ig-rcdd');
        $brutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = array_map(fn (array $l): array => $this->normaliserExcel($l), $brutes);

        return $this->persister(
            $periode,
            $acceptees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: 'rcdd.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
        );
    }

    private function datesParDefaut($periode): array
    {
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $debut = new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, $mois));
        $fin = $debut->modify('last day of this month');

        return [$debut, $fin];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserOracle(array $ligne): array
    {
        return [
            'c_dev' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'C_DEV'), 32),
            'l_dev' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'L_DEV'), 255),
            'd_dev' => LigneImportUtilitaire::parserDate(LigneImportUtilitaire::cellule($ligne, 'D_DEV')),
            'm_brut' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_BRUT')),
            'm_net' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_NET')),
            'payload' => $ligne,
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserExcel(array $ligne): array
    {
        return [
            'c_dev' => LigneImportUtilitaire::texte($ligne['C_DEV'] ?? null, 32),
            'l_dev' => LigneImportUtilitaire::texte($ligne['L_DEV'] ?? null, 255),
            'd_dev' => LigneImportUtilitaire::parserDate($ligne['D_DEV'] ?? null),
            'm_brut' => LigneImportUtilitaire::montant($ligne['M_BRUT'] ?? '0'),
            'm_net' => LigneImportUtilitaire::montant($ligne['M_NET'] ?? '0'),
            'payload' => $ligne,
        ];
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
            $total = bcadd($total, (string) $l['m_net'], 2);
        }

        $res = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F9,
            [
                'source_libelle' => 'Déversements solde et pension (RCDD)',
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
                    $e = new IgDeversement($lot);
                    $e->setCDev($l['c_dev'] ?? null);
                    $e->setLDev($l['l_dev'] ?? null);
                    $e->setDDev($l['d_dev'] ?? null);
                    $e->setMBrut((string) $l['m_brut']);
                    $e->setMNet((string) $l['m_net']);
                    $e->setPayload(\is_array($l['payload'] ?? null) ? $l['payload'] : null);
                    $this->em->persist($e);
                    ++$n;
                }
                $this->em->flush();

                return $n;
            },
        );

        return array_merge($res, ['message' => sprintf('%d déversement(s) importé(s).', $res['nb_lignes'])]);
    }
}