<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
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
        private readonly ?ReferentielFiscalRepository $referentielFiscal = null,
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
     * Couples pétrole actifs — repli sur les 15 couples référence si table vide.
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
     * Motifs de compte (LIKE Oracle) pour une famille — DB puis repli seed.
     * Recettes fiscales : comptes actifs de leur référentiel, sans repli.
     *
     * @return list<string>
     */
    public function motifsCompte(FamilleCompteExtraction $famille, ?\DateTimeInterface $date = null): array
    {
        if ($famille === FamilleCompteExtraction::RECETTES_FISCALES) {
            return $this->referentielFiscal?->comptesAExtraire()['comptes'] ?? [];
        }
        $date ??= new \DateTimeImmutable();
        $rows = $this->actifs($famille, $date);
        if ($rows === []) {
            return $this->motifsSeed($famille);
        }

        return array_values(array_unique(array_map(
            static fn (CompteExtraction $c): string => $c->getCompte(),
            $rows,
        )));
    }

    /**
     * Premier motif (éventuellement filtré par type métier : ETAT, POSTE…).
     */
    public function motifCompte(
        FamilleCompteExtraction $famille,
        ?string $type = null,
        ?\DateTimeInterface $date = null,
    ): ?string {
        $date ??= new \DateTimeImmutable();
        $typeNormalise = $type !== null ? strtoupper(trim($type)) : null;
        $rows = $this->actifs($famille, $date);
        if ($rows !== []) {
            foreach ($rows as $c) {
                if ($typeNormalise !== null) {
                    $t = strtoupper(trim((string) $c->getType()));
                    if ($t !== $typeNormalise) {
                        continue;
                    }
                }

                return $c->getCompte();
            }
            if ($typeNormalise !== null) {
                return null;
            }

            return $rows[0]->getCompte();
        }

        $seed = $this->motifsSeed($famille);
        if ($typeNormalise !== null) {
            foreach (ComptesExtractionSeed::toutes() as $ligne) {
                if ($ligne['famille'] !== $famille) {
                    continue;
                }
                if (strtoupper(trim((string) ($ligne['type'] ?? ''))) !== $typeNormalise) {
                    continue;
                }

                return (string) $ligne['compte'];
            }

            return null;
        }

        return $seed[0] ?? null;
    }

    /**
     * Nature associée au premier compte TVA actif (repli « 81 »).
     */
    public function natureTva(?\DateTimeInterface $date = null): string
    {
        $date ??= new \DateTimeImmutable();
        foreach ($this->actifs(FamilleCompteExtraction::TVA, $date) as $c) {
            $n = $c->getNature();
            if ($n !== null && $n !== '') {
                return $n;
            }
        }

        return '81';
    }

    /**
     * @return list<int|string>
     */
    public function naturesTva(?\DateTimeInterface $date = null): array
    {
        $date ??= new \DateTimeImmutable();
        $out = [];
        foreach ($this->actifs(FamilleCompteExtraction::TVA, $date) as $c) {
            $n = $c->getNature();
            if ($n === null || $n === '') {
                continue;
            }
            $out[] = is_numeric($n) ? (int) $n : $n;
        }

        return $out !== [] ? array_values(array_unique($out)) : [81];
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

    /**
     * @return list<string>
     */
    private function motifsSeed(FamilleCompteExtraction $famille): array
    {
        return match ($famille) {
            FamilleCompteExtraction::TVA => ['4781-31'],
            FamilleCompteExtraction::AVANCES => ['4701-5%', '4706-1%'],
            FamilleCompteExtraction::CREDITS_DELEGUES => ['4742-%'],
            FamilleCompteExtraction::MOUVEMENTS_FONDS => array_column(ComptesExtractionSeed::mouvementsFonds(), 'compte'),
            FamilleCompteExtraction::DOUANE,
            FamilleCompteExtraction::PETROLE,
            FamilleCompteExtraction::RECETTES_FISCALES,
            FamilleCompteExtraction::FICHES_COMPTES,
            FamilleCompteExtraction::DEVERSEMENTS => [],
        };
    }
}