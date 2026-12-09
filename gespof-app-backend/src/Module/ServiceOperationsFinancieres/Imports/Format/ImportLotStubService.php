<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Service\LotRemplacementService;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Crée un lot minimal quand l'import métier complet n'est pas encore branché.
 */
class ImportLotStubService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PeriodeRepository $periodeRepository,
        private readonly ExtractionRegistry $extractionRegistry,
        private readonly LotRemplacementService $lotRemplacementService,
        private readonly FormatImportRegistry $formatImportRegistry,
        private readonly Security $security,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function persisterStub(
        string $source,
        ?int $periodeId,
        int $nbLignes,
        string $montantTotal,
        string $fichierNom,
        ?string $fichierSha,
    ): array {
        if ($nbLignes <= 0) {
            throw new DonneesInvalidesException('Import vide : le lot précédent est conservé.');
        }

        $periode = $this->resoudrePeriode($periodeId);
        $def = $this->extractionRegistry->trouver($source);
        $formatCode = $this->formatImportRegistry->codeFormatPourSource($source);
        $formatEnum = $this->versFormatEnum($formatCode);

        $params = [
            'source' => $def?->sourceLot ?? $source,
            'source_preset' => $source,
            'format_definition' => $formatCode,
            'mode' => 'excel_stub',
        ];

        LotRemplacementService::assertRemplacementAutorise($nbLignes);
        $this->lotRemplacementService->remplacerPrecedents($periode, $params['source'], $nbLignes);

        $lot = new LotImport($periode, $formatEnum, $params);
        $lot->setNbLignes($nbLignes);
        $lot->setMontantTotal($montantTotal);
        $lot->setFichierNom($fichierNom);
        $lot->setFichierSha256($fichierSha);
        $lot->setStatut(StatutLotImport::ACTIF);
        $acteur = $this->security->getUser();
        if ($acteur instanceof Utilisateur) {
            $lot->setImportePar($acteur);
        }
        $this->em->persist($lot);
        $this->em->flush();

        return [
            'lot_id' => $lot->getId(),
            'nb_lignes' => $lot->getNbLignes(),
            'montant_total' => $lot->getMontantTotal(),
            'statut' => $lot->getStatut()->value,
            'stub' => true,
            'message' => 'Lot enregistré (import métier complet à venir pour cette source).',
        ];
    }

    private function resoudrePeriode(?int $periodeId): Periode
    {
        if ($periodeId !== null) {
            $periode = $this->periodeRepository->find($periodeId);
            if ($periode instanceof Periode && $periode->getId() !== null) {
                return $periode;
            }
        }
        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->orderBy('p.exercice', 'DESC')
            ->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getResult();
        $courante = $periodes[0] ?? null;
        if (!$courante instanceof Periode || $courante->getId() === null) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $courante;
    }

    private function versFormatEnum(string $code): FormatImport
    {
        $base = match (true) {
            str_starts_with($code, 'F') && preg_match('/^F(\d+)/', $code, $m) === 1 => 'F'.$m[1],
            default => $code,
        };

        return FormatImport::tryFrom($base) ?? FormatImport::F12;
    }
}