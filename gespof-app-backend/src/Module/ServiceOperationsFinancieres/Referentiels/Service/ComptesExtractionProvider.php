<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesExtractionSeed;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;

/**
 * Lecture du référentiel comptes d'extraction avec repli sur les constantes historiques.
 */
class ComptesExtractionProvider
{
    public function __construct(
        private readonly CompteExtractionRepository $repository,
        private readonly CodeBeacRepository $codeBeacRepository,
    ) {
    }

    /**
     * @return list<CompteExtraction>
     */
    public function actifs(FamilleCompteExtraction $famille, \DateTimeInterface $date): array
    {
        try {
            return $this->repository->listerActifs($famille, $date);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Couples pétrole actifs — repli sur les 31 couples actifs 2025 si table vide.
     *
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    public function feuillesPetrole(\DateTimeInterface $date): array
    {
        return $this->couplesPetrole($date);
    }

    /**
     * @return list<array{compte: string, nature: ?string, libelle: string}>
     */
    public function couplesPetrole(\DateTimeInterface $date): array
    {
        $rows = $this->actifs(FamilleCompteExtraction::PETROLE, $date);
        if ($rows === []) {
            return ComptesPetroleReferentiel::toutesFeuilles();
        }

        $out = [];
        foreach ($rows as $c) {
            $out[] = [
                'compte' => $c->getCompte(),
                'nature' => $c->getNature() === null || $c->getNature() === '' ? null : $c->getNature(),
                'libelle' => $c->getLibelle(),
            ];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    public function motifsCompte(FamilleCompteExtraction $famille, \DateTimeInterface $date): array
    {
        $rows = $this->actifs($famille, $date);
        if ($rows === []) {
            return match ($famille) {
                FamilleCompteExtraction::TVA => ['4781-31'],
                FamilleCompteExtraction::AVANCES => ['4701-5%', '4706-1%'],
                FamilleCompteExtraction::CREDITS_DELEGUES => ['4742-%'],
                FamilleCompteExtraction::RECETTES_FISCALES => ['1812%', '4781%', '4783%'],
                FamilleCompteExtraction::MOUVEMENTS_FONDS => array_column(ComptesExtractionSeed::mouvementsFonds(), 'compte'),
                default => [],
            };
        }

        return array_values(array_unique(array_map(
            static fn (CompteExtraction $c): string => $c->getCompte(),
            $rows,
        )));
    }

    public function typeDepuisCodeBeac(?string $code): ?TypeRecetteTransfert
    {
        $entree = $this->codeBeacRepository->find(strtoupper(trim((string) $code)));
        if ($entree instanceof CodeBeac) {
            return TypeRecetteTransfert::tryFrom($entree->getType())
                ?? TypeRecetteTransfert::depuisLibelleCompte($entree->getType());
        }

        return ComptesPetroleReferentiel::typeDepuisCodeBeac($code);
    }
}