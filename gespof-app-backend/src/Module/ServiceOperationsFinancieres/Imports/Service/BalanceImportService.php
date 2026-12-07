<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Entite\Import\BalanceLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Service\ImportLotWriter;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\PeriodeImportResolver;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\LecteurFichierExcelImport;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Balance générale mensuelle (source cpt-balance · F13). */
class BalanceImportService
{
    public const SOURCE = 'cpt-balance';

    public function __construct(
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
    public function importerExcel(UploadedFile $fichier, ?int $periodeId = null): array
    {
        ImportLotWriter::preparerVolumineux();
        $periode = $this->periodeResolver->resoudre($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();

        $format = $this->formatImportRegistry->formatPourSource('balance');
        $brutes = $this->lecteurFichierExcelImport->lireComplet($fichier->getPathname(), $format);
        $acceptees = [];
        foreach ($brutes as $l) {
            $compte = LigneImportUtilitaire::texte($l['Compte'] ?? null, 40);
            if ($compte === null || $compte === '') {
                continue;
            }
            $acceptees[] = [
                'compte' => $compte,
                'libelle' => LigneImportUtilitaire::texte($l['Libellé'] ?? $l['Libelle'] ?? null, 255),
                'be_solde' => LigneImportUtilitaire::montant($l['BE Solde'] ?? '0'),
                'debits_ant' => LigneImportUtilitaire::montant($l['Débits antérieurs'] ?? '0'),
                'credits_ant' => LigneImportUtilitaire::montant($l['Crédits antérieurs'] ?? '0'),
                'debits_mois' => LigneImportUtilitaire::montant($l['Débits mois'] ?? '0'),
                'credits_mois' => LigneImportUtilitaire::montant($l['Crédits mois'] ?? '0'),
                'debits_arretes' => LigneImportUtilitaire::montant($l['Débits Arrêtés'] ?? '0'),
                'credits_arretes' => LigneImportUtilitaire::montant($l['Crédits Arrêtés'] ?? '0'),
                'nouveau_solde' => LigneImportUtilitaire::montant($l['Nouveau Solde'] ?? '0'),
            ];
        }

        if ($acceptees === []) {
            throw new DonneesInvalidesException('Balance vide ou illisible.');
        }

        $total = '0.00';
        foreach ($acceptees as $l) {
            $total = bcadd($total, (string) $l['nouveau_solde'], 2);
        }

        $res = $this->importLotWriter->persister(
            $periode,
            self::SOURCE,
            FormatImport::F13,
            [
                'source_libelle' => 'Balance générale mensuelle',
                'exercice_annee' => $annee,
                'mois' => $mois,
                'mode' => 'excel',
            ],
            \count($acceptees),
            $total,
            $fichier->getClientOriginalName() ?: 'balance.xlsx',
            hash_file('sha256', $fichier->getPathname()) ?: null,
            function (LotImport $lot) use ($acceptees, $annee, $mois): int {
                $n = 0;
                foreach ($acceptees as $l) {
                    $e = new BalanceLigne($lot, $annee, $mois, (string) $l['compte']);
                    $e->setLibelle($l['libelle'] ?? null);
                    $e->setBeSolde((string) $l['be_solde']);
                    $e->setDebitsAnt((string) $l['debits_ant']);
                    $e->setCreditsAnt((string) $l['credits_ant']);
                    $e->setDebitsMois((string) $l['debits_mois']);
                    $e->setCreditsMois((string) $l['credits_mois']);
                    $e->setDebitsArretes((string) $l['debits_arretes']);
                    $e->setCreditsArretes((string) $l['credits_arretes']);
                    $e->setNouveauSolde((string) $l['nouveau_solde']);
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

        return array_merge($res, ['message' => sprintf('%d compte(s) de balance importé(s).', $res['nb_lignes'])]);
    }
}