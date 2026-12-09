<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcOrdonnanceVisee;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** F3 · Ordonnances visées XLOP (source dc-ordos). */
class DcOrdonnancesViseesService
{
    public const SOURCE = 'dc-ordos';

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
            $brutes = $this->scriptPoolSof->extraireDcOrdonnancesVisees(
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
                $exercice,
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Extraction XLOP impossible : '.$e->getMessage());
        }

        $acceptees = array_map(fn (array $l): array => $this->normaliserOracle($l), $brutes);

        return $this->persister($periode, $acceptees, $debut, $fin, 'oracle', sprintf('xlop_%s_%s', $debut->format('Ymd'), $fin->format('Ymd')), null);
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

        $format = $this->formatImportRegistry->formatPourSource('dc-xlop');
        $brutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = array_map(fn (array $l): array => $this->normaliserExcel($l), $brutes);

        return $this->persister(
            $periode,
            $acceptees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: 'xlop.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
        );
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserOracle(array $ligne): array
    {
        // SPEC X12 / §2.2 : SQL alias ORDONNANCE / ECHEANCE (repli N_ORDO / D_ECHE).
        return [
            'echeance' => LigneImportUtilitaire::parserDate(
                LigneImportUtilitaire::cellule($ligne, 'ECHEANCE')
                    ?? LigneImportUtilitaire::cellule($ligne, 'D_ECHE'),
            ),
            'type' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TYPE'), 32),
            'ex' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'EX'), 8),
            'ordonnance' => LigneImportUtilitaire::texte(
                LigneImportUtilitaire::cellule($ligne, 'ORDONNANCE')
                    ?? LigneImportUtilitaire::cellule($ligne, 'N_ORDO'),
                32,
            ),
            'n_lig' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'N_LIG'), 16),
            'd_emis' => LigneImportUtilitaire::parserDate(LigneImportUtilitaire::cellule($ligne, 'D_EMIS')),
            'mis' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MIS'), 16),
            'prog' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'PROG'), 16),
            'tit' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TIT'), 16),
            'nat' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NAT'), 16),
            'm_brut' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_BRUT')),
            'm_net' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_NET')),
            'm_regl' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_REGL')),
            'm_rap' => LigneImportUtilitaire::montant(LigneImportUtilitaire::cellule($ligne, 'M_RAP')),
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
            'echeance' => LigneImportUtilitaire::parserDate($ligne['ECHEANCE'] ?? null),
            'type' => LigneImportUtilitaire::texte($ligne['TYPE'] ?? null, 32),
            'ex' => LigneImportUtilitaire::texte($ligne['EX'] ?? null, 8),
            'ordonnance' => LigneImportUtilitaire::texte($ligne['ORDONNANCE'] ?? null, 32),
            'n_lig' => LigneImportUtilitaire::texte($ligne['N_LIG'] ?? null, 16),
            'd_emis' => LigneImportUtilitaire::parserDate($ligne['D_EMIS'] ?? null),
            'tit' => LigneImportUtilitaire::texte($ligne['TIT'] ?? $ligne['TITRE'] ?? null, 16),
            'nat' => LigneImportUtilitaire::texte($ligne['NAT'] ?? null, 16),
            'm_brut' => LigneImportUtilitaire::montant($ligne['M_BRUT'] ?? '0'),
            'm_net' => LigneImportUtilitaire::montant($ligne['M_NET'] ?? '0'),
            'm_regl' => LigneImportUtilitaire::montant($ligne['M_REGL'] ?? '0'),
            'm_rap' => LigneImportUtilitaire::montant($ligne['M_RAP'] ?? '0'),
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
            $total = bcadd($total, (string) $l['m_brut'], 2);
        }

        $res = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F3,
            [
                'source_libelle' => 'Ordonnances visées (XLOP)',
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
                    $e = new DcOrdonnanceVisee($lot);
                    $e->setEcheance($l['echeance'] ?? null);
                    $e->setType($l['type'] ?? null);
                    $e->setEx($l['ex'] ?? null);
                    $e->setOrdonnance($l['ordonnance'] ?? null);
                    $e->setNLig($l['n_lig'] ?? null);
                    $e->setDEmis($l['d_emis'] ?? null);
                    $e->setTit($l['tit'] ?? null);
                    $e->setNat($l['nat'] ?? null);
                    $e->setMBrut((string) $l['m_brut']);
                    $e->setMNet((string) $l['m_net']);
                    $e->setMRegl((string) $l['m_regl']);
                    $e->setMRap((string) $l['m_rap']);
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

        return array_merge($res, ['message' => sprintf('%d ordonnance(s) visée(s) importée(s).', $res['nb_lignes'])]);
    }
}