<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\IgOperation;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Recettes fiscales IG — source ig-fiscal (preset ig-recettes-fiscales). */
class IgRecettesFiscalesService
{
    public const SOURCE = 'ig-fiscal';

    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly PeriodeImportResolver $periodeResolver,
        private readonly ImportLotWriter $importLotWriter,
        private readonly EntityManagerInterface $em,
        private readonly LecteurFichierExcelImport $lecteurFichierExcelImport,
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly ReferentielFiscalRepository $referentielFiscal,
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

        $comptes = $this->referentielFiscal->comptesAExtraire();
        try {
            $brutes = $this->scriptPoolSof->extraireRecettesFiscalesVidr(
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
                $comptes['comptes'],
                $comptes['disponibilite_ordre'],
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Extraction recettes fiscales impossible : '.$e->getMessage());
        }

        $acceptees = array_map(fn (array $l): array => $this->normaliserVidr($l), $brutes);

        return $this->persister($periode, $acceptees, $debut, $fin, 'oracle', sprintf('fiscal_%s_%s', $debut->format('Ymd'), $fin->format('Ymd')), null);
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

        $format = $this->formatImportRegistry->formatPourSource('ig-recettes-fiscales');
        $brutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = [];
        foreach ($brutes as $l) {
            $acceptees[] = $this->normaliserExcelF1($l);
        }

        return $this->persister(
            $periode,
            $acceptees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: 'fiscal.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
        );
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserVidr(array $ligne): array
    {
        return [
            'd_cpta' => LigneImportUtilitaire::parserDate(LigneImportUtilitaire::cellule($ligne, 'D_CPTA')),
            'c_it' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'C_IT'), 32),
            'c_nat' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'C_NAT'), 32),
            'm_regl' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_REGL')),
            'n_regl' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'N_REGL'), 32),
            'l_tiers' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'L_TIERS'), 255),
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserExcelF1(array $ligne): array
    {
        return [
            'd_cpta' => LigneImportUtilitaire::parserDate($ligne['D_CPTA'] ?? null),
            'c_it' => LigneImportUtilitaire::texte($ligne['C_IT'] ?? null, 32),
            'c_nat' => LigneImportUtilitaire::texte($ligne['C_NAT'] ?? null, 32),
            'm_regl' => LigneImportUtilitaire::montant($ligne['M_REGL'] ?? '0'),
            'n_regl' => LigneImportUtilitaire::texte($ligne['N_REGL'] ?? null, 32),
            'l_tiers' => LigneImportUtilitaire::texte($ligne['L_TIERS'] ?? null, 255),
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
            $total = bcadd($total, (string) $l['m_regl'], 2);
        }

        $res = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F1,
            [
                'source_libelle' => 'Recettes fiscales',
                'etape' => 'ig_operation',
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
                    $op = new IgOperation($lot);
                    $op->setDCpta($l['d_cpta'] ?? null);
                    $op->setCIt($l['c_it'] ?? null);
                    $op->setCNat($l['c_nat'] ?? null);
                    $op->setMRegl((string) ($l['m_regl'] ?? '0.00'));
                    $op->setNRegl($l['n_regl'] ?? null);
                    $op->setLTiers($l['l_tiers'] ?? null);
                    $this->em->persist($op);
                    ++$n;
                    if ($n % 250 === 0) {
                        $this->em->flush();
                    }
                }
                $this->em->flush();

                return $n;
            },
        );

        return array_merge($res, ['message' => sprintf('%d opération(s) fiscales importée(s).', $res['nb_lignes'])]);
    }
}