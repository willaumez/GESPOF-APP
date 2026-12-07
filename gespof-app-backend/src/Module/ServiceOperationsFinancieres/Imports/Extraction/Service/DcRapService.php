<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\DcRapLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** F14 · RAP mode BOP (dc-rap-bop) et avant BOP (dc-rap-avant-bop). */
class DcRapService
{
    public const SOURCE_BOP = 'dc-rap-bop';
    public const SOURCE_AVANT = 'dc-rap-avant-bop';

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
    public function importerOracleModeBop(string $dateDebut, string $dateFin, ?int $periodeId = null): array
    {
        ImportLotWriter::preparerVolumineux();
        [$debut, $fin] = $this->periodeResolver->validerDates($dateDebut, $dateFin);
        $periode = $this->periodeResolver->resoudre($periodeId, $fin);

        try {
            $brutes = $this->scriptPoolSof->extraireDcRapModeBop(
                $debut->format('d/m/Y'),
                $fin->format('d/m/Y'),
            );
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Extraction XRAV impossible : '.$e->getMessage());
        }

        // Libérer les brutes au fil de l’eau (volumes 2014→date de valeur).
        $acceptees = [];
        foreach ($brutes as $i => $l) {
            $acceptees[] = $this->normaliserOracle($l, 'BOP');
            unset($brutes[$i]);
        }
        unset($brutes);

        return $this->persister(
            $periode,
            self::SOURCE_BOP,
            $acceptees,
            $debut,
            $fin,
            'oracle',
            sprintf('xrav_%s_%s', $debut->format('Ymd'), $fin->format('Ymd')),
            null,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function importerExcel(
        string $preset,
        UploadedFile $fichier,
        ?int $periodeId = null,
        ?string $dateDebut = null,
        ?string $dateFin = null,
    ): array {
        ImportLotWriter::preparerVolumineux();
        $periode = $this->periodeResolver->resoudre($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $debut = new \DateTimeImmutable('2014-01-01');
        $fin = $periode->getDateSituation()
            ?? (new \DateTimeImmutable(sprintf('%d-%02d-01', $annee, $periode->getMois())))->modify('last day of this month');
        if ($dateDebut && $dateFin) {
            [$debut, $fin] = $this->periodeResolver->validerDates($dateDebut, $dateFin);
        }

        $origine = $preset === 'dc-rap-avant-bop' ? 'AVANT' : 'BOP';
        $source = $origine === 'AVANT' ? self::SOURCE_AVANT : self::SOURCE_BOP;

        $format = $this->formatImportRegistry->formatPourSource($preset);
        $lignesBrutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = [];
        foreach ($lignesBrutes as $l) {
            $acceptees[] = $this->normaliserExcel($l, $origine);
        }

        return $this->persister(
            $periode,
            $source,
            $acceptees,
            $debut,
            $fin,
            'excel',
            $fichier->getClientOriginalName() ?: 'rap.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
        );
    }

    /**
     * E-08 : le montant RAP négatif n'est pas ramené à zéro à l'import.
     */
    public static function conserverMontantRap(mixed $rap): string
    {
        return LigneImportUtilitaire::rapXravConserve($rap);
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserOracle(array $ligne, string $origine): array
    {
        // Alias export XRAV (SPEC §2.1) : ECHÉANCE / ORDONNANCE ; repli anciennes clés.
        $echeance = LigneImportUtilitaire::cellule($ligne, 'ECHÉANCE')
            ?? LigneImportUtilitaire::cellule($ligne, 'ECHEANCE')
            ?? LigneImportUtilitaire::cellule($ligne, 'D_ECHE');
        $ordonnance = LigneImportUtilitaire::cellule($ligne, 'ORDONNANCE')
            ?? LigneImportUtilitaire::cellule($ligne, 'N_ORDO');

        return [
            'origine_fichier' => $origine,
            'echeance' => LigneImportUtilitaire::parserDate($echeance),
            'ex' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'EX'), 8),
            'ordonnance' => LigneImportUtilitaire::texte($ordonnance, 32),
            'd_emis' => LigneImportUtilitaire::parserDate(LigneImportUtilitaire::cellule($ligne, 'D_EMIS')),
            'tit' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'TIT'), 16),
            'nat' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NAT'), 16),
            'mdr' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'MDR'), 16),
            'rap' => self::conserverMontantRap(LigneImportUtilitaire::cellule($ligne, 'RAP')),
            'c_categ' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'C_CATEG'), 16),
            'nature_libelle' => LigneImportUtilitaire::texte(LigneImportUtilitaire::cellule($ligne, 'NATURE'), 255),
            'payload' => $ligne,
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserExcel(array $ligne, string $origine): array
    {
        return [
            'origine_fichier' => $origine,
            'echeance' => LigneImportUtilitaire::parserDate($ligne['ECHEANCE'] ?? null),
            'ex' => LigneImportUtilitaire::texte($ligne['EX'] ?? null, 8),
            'ordonnance' => LigneImportUtilitaire::texte($ligne['ORDONNANCE'] ?? null, 32),
            'd_emis' => LigneImportUtilitaire::parserDate($ligne['D_EMIS'] ?? null),
            'tit' => LigneImportUtilitaire::texte($ligne['TIT'] ?? $ligne['TITRE'] ?? null, 16),
            'nat' => LigneImportUtilitaire::texte($ligne['NAT'] ?? null, 16),
            'mdr' => LigneImportUtilitaire::texte($ligne['MDR'] ?? null, 16),
            'rap' => self::conserverMontantRap($ligne['RAP'] ?? '0'),
            'c_categ' => LigneImportUtilitaire::texte($ligne['C_CATEG'] ?? null, 16),
            'nature_libelle' => LigneImportUtilitaire::texte($ligne['NATURE'] ?? null, 255),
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
        string $source,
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
            $source,
            FormatImport::F14,
            [
                'source_libelle' => $source === self::SOURCE_AVANT ? 'RAP avant BOP' : 'RAP mode BOP (XRAV)',
                'origine_fichier' => $lignes[0]['origine_fichier'] ?? 'BOP',
                'date_debut' => $debut->format('Y-m-d'),
                'date_fin' => $fin->format('Y-m-d'),
                'mode' => $mode,
            ],
            \count($lignes),
            $total,
            $fichierNom,
            $sha,
            function (LotImport $lot) use (&$lignes): int {
                $n = 0;
                foreach ($lignes as $i => $l) {
                    $e = new DcRapLigne($lot, (string) $l['origine_fichier']);
                    $e->setEcheance($l['echeance'] ?? null);
                    $e->setEx($l['ex'] ?? null);
                    $e->setOrdonnance($l['ordonnance'] ?? null);
                    $e->setDEmis($l['d_emis'] ?? null);
                    $e->setTit($l['tit'] ?? null);
                    $e->setNat($l['nat'] ?? null);
                    $e->setMdr($l['mdr'] ?? null);
                    $e->setRap((string) $l['rap']);
                    $e->setCCateg($l['c_categ'] ?? null);
                    $e->setNatureLibelle($l['nature_libelle'] ?? null);
                    $e->setPayload(\is_array($l['payload'] ?? null) ? $l['payload'] : null);
                    $this->em->persist($e);
                    unset($lignes[$i], $l);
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
            'message' => sprintf('%d ligne(s) RAP importée(s).', $res['nb_lignes']),
        ]);
    }
}