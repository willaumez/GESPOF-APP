<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\CompteDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeCompteDouane;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;

/**
 * Lecture des comptes douanes pour recettes / extraction.
 * Source de vérité : sof_compte_extraction (famille DOUANE).
 * Repli temporaire : sof_compte_douane si la table extraction est vide (fixtures legacy).
 */
final class CompteDouaneLecteur
{
    private const COMPTE_RUSID = '4663-218';

    public function __construct(
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
        private readonly CompteDouaneRepository $compteDouaneRepository,
    ) {
    }

    /**
     * @return list<CompteDouane>
     */
    public function actifs(?\DateTimeInterface $date = null): array
    {
        $date ??= new \DateTimeImmutable();
        $refs = $this->comptesExtractionProvider->actifs(FamilleCompteExtraction::DOUANE, $date);
        if ($refs !== []) {
            $out = [];
            foreach ($refs as $ref) {
                $out[] = $this->depuisExtraction($ref);
            }

            return $out;
        }

        return $this->compteDouaneRepository->listerActifs();
    }

    public function trouver(string $compte, ?\DateTimeInterface $date = null): ?CompteDouane
    {
        $compte = trim($compte);
        if ($compte === '') {
            return null;
        }
        $date ??= new \DateTimeImmutable();
        $refs = $this->comptesExtractionProvider->actifs(FamilleCompteExtraction::DOUANE, $date);

        foreach ($refs as $ref) {
            if ($ref->getCompte() === $compte) {
                return $this->depuisExtraction($ref);
            }
        }

        // Table extraction non vide pour DOUANE : ne pas retomber sur l'ancienne table.
        if ($refs !== []) {
            return null;
        }

        $legacy = $this->compteDouaneRepository->trouverParCompte($compte);
        if ($legacy instanceof CompteDouane && $legacy->isActif()) {
            return $legacy;
        }

        return null;
    }

    /**
     * @return list<CompteDouane>
     */
    public function horsRusid(?\DateTimeInterface $date = null): array
    {
        return array_values(array_filter(
            $this->actifs($date),
            static fn (CompteDouane $c): bool => $c->getType() !== TypeCompteDouane::RUSID
                && $c->getCompte() !== self::COMPTE_RUSID,
        ));
    }

    public function bancaireSeulement(CompteDouane $compte, ?\DateTimeInterface $date = null): bool
    {
        $date ??= new \DateTimeImmutable();
        foreach ($this->comptesExtractionProvider->actifs(FamilleCompteExtraction::DOUANE, $date) as $ref) {
            if ($ref->getCompte() === $compte->getCompte()) {
                return $ref->isBancaireSeulement();
            }
        }

        return str_starts_with($compte->getCompte(), '4784-1');
    }

    private function depuisExtraction(CompteExtraction $ref): CompteDouane
    {
        $type = $this->resoudreType($ref->getCompte(), $ref->getType());
        $vue = new CompteDouane($type, $ref->getCompte(), $ref->getLibelle());
        $vue->setActif($ref->isActif());

        return $vue;
    }

    private function resoudreType(string $compte, ?string $typeBrut): TypeCompteDouane
    {
        $normalise = strtoupper(str_replace([' ', '-'], '_', trim((string) $typeBrut)));
        $normalise = preg_replace('/_+/', '_', $normalise) ?? $normalise;
        $depuisType = TypeCompteDouane::tryFrom($normalise);
        if ($depuisType instanceof TypeCompteDouane) {
            return $depuisType;
        }

        if ($compte === self::COMPTE_RUSID) {
            return TypeCompteDouane::RUSID;
        }
        if (str_starts_with($compte, '4784-1')) {
            return TypeCompteDouane::DOUANE_A_CREDIT;
        }
        if (str_starts_with($compte, '4784-2')) {
            return TypeCompteDouane::DOUANE_AU_COMPTANT;
        }
        if ($compte === '4784-31') {
            return TypeCompteDouane::DOUANE_MANUELLE;
        }
        if (str_starts_with($compte, '1812-')) {
            return TypeCompteDouane::COMPTE_DE_TRANSFERT;
        }

        return TypeCompteDouane::DOUANE_AU_COMPTANT;
    }
}
