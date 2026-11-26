<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Création de lot + remplacement E-03 (imports Oracle / Excel métier).
 */
final class ImportLotWriter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LotRemplacementService $lotRemplacementService,
        private readonly ExerciceClotureOuvertureService $exerciceClotureOuvertureService,
        private readonly Security $security,
    ) {
    }

  /**
   * @param array<string, mixed> $parametres
   * @param callable(LotImport): int $insererLignes
   *
   * @return array{lot_id: int, nb_lignes: int, montant_total: string, lot: LotImport}
   */
    public function persister(
        Periode $periode,
        string $sourceLot,
        FormatImport $format,
        array $parametres,
        int $nbLignesAcceptees,
        string $montantTotal,
        string $fichierNom,
        ?string $fichierSha,
        callable $insererLignes,
    ): array {
        if ($nbLignesAcceptees <= 0) {
            throw new DonneesInvalidesException(LotRemplacementService::MESSAGE_LOT_VIDE);
        }

        // Lot 17 : exercice clôturé → HTTP 409.
        $this->exerciceClotureOuvertureService->assertImportAutorise($periode);

        $parametres = array_merge($parametres, [
            'source' => $sourceLot,
            'mode' => $parametres['mode'] ?? 'oracle',
        ]);

        /** @var int $lotId */
        $lotId = $this->em->wrapInTransaction(function () use (
            $periode,
            $sourceLot,
            $format,
            $parametres,
            $nbLignesAcceptees,
            $montantTotal,
            $fichierNom,
            $fichierSha,
            $insererLignes,
        ): int {
            $this->lotRemplacementService->remplacerPrecedents($periode, $sourceLot, $nbLignesAcceptees);

            $lot = new LotImport($periode, $format, $parametres);
            $lot->setNbLignes(0);
            $lot->setMontantTotal($montantTotal);
            $lot->setFichierNom($fichierNom);
            if ($fichierSha !== null) {
                $lot->setFichierSha256($fichierSha);
            }
            // Lot 5 : dates métier (situation / extraction) — hors JSON parametres.
            $lot->setDateValeur(
                $this->dateDepuisParametres($parametres, ['date_valeur', 'date_fin', 'derniere_date'])
                    ?? $periode->getDateSituation(),
            );
            $lot->setDateExtraction(
                $this->dateDepuisParametres($parametres, ['date_extraction', 'date_import'])
                    ?? new \DateTimeImmutable('today'),
            );
            $acteur = $this->security->getUser();
            if ($acteur instanceof Utilisateur) {
                $lot->setImportePar($acteur);
            }
            $lot->setStatut(StatutLotImport::ACTIF);
            $this->em->persist($lot);
            $this->em->flush();

            $nb = $insererLignes($lot);
            if ($nb <= 0) {
                $nb = $nbLignesAcceptees;
            }
            $lot->setNbLignes($nb);
            $this->em->flush();

            $id = $lot->getId();
            if ($id === null) {
                throw new DonneesInvalidesException('Échec de création du lot d\'import.');
            }

            return $id;
        });

        /** @var LotImport $lot */
        $lot = $this->em->find(LotImport::class, $lotId);

        return [
            'lot_id' => $lotId,
            'nb_lignes' => $lot->getNbLignes(),
            'montant_total' => $lot->getMontantTotal(),
            'lot' => $lot,
        ];
    }

    public static function preparerVolumineux(): void
    {
        if (\function_exists('ini_set')) {
            @ini_set('memory_limit', '512M');
        }
        // En CLI / worker Messenger : ne jamais redescendre à 300 s
        // (sinon Oracle > 5 min tue le job : max_execution_time exceeded).
        if (\PHP_SAPI === 'cli') {
            @set_time_limit(0);
            if (\function_exists('ini_set')) {
                @ini_set('max_execution_time', '0');
            }

            return;
        }
        @set_time_limit(300);
    }

    /**
     * @param array<string, mixed> $parametres
     * @param list<string>         $cles
     */
    private function dateDepuisParametres(array $parametres, array $cles): ?\DateTimeImmutable
    {
        foreach ($cles as $cle) {
            $brut = $parametres[$cle] ?? null;
            if (!\is_string($brut) || trim($brut) === '') {
                continue;
            }
            try {
                return new \DateTimeImmutable(trim($brut));
            } catch (\Exception) {
                continue;
            }
        }

        return null;
    }
}