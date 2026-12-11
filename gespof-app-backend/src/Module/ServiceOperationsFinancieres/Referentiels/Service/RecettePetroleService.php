<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RecettePetroleRepository;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Page Configuration › Recette-pétrole : comptes PETROLE + sociétés.
 * Délègue les écritures aux services CRUD existants (tables / JSON inchangés).
 */
final class RecettePetroleService
{
    public function __construct(
        private readonly RecettePetroleRepository $repository,
        private readonly CompteExtractionService $compteExtractionService,
        private readonly SocietePetroliereService $societePetroliereService,
    ) {
    }

    /**
     * @return array{
     *   comptes: list<array<string, mixed>>,
     *   societes: list<array<string, mixed>>,
     *   alerte_nif: array{present: bool, nif: string}|null
     * }
     */
    public function page(
        ?bool $actifsSeulement = true,
        ?string $rechercheComptes = null,
    ): array {
        $comptes = array_map(
            fn (CompteExtraction $c): array => $this->serialiserCompte($c),
            $this->repository->listerComptesPetrole($actifsSeulement, $rechercheComptes),
        );
        $societes = array_map(
            fn (SocietePetroliere $s): array => $this->serialiserSociete($s),
            $this->repository->listerSocietes(),
        );

        $alerte = null;
        if ($this->repository->alerteNifAbsentPresent()) {
            $alerte = [
                'present' => true,
                'nif' => RecettePetroleRepository::NIF_ABSENT_PETROLE,
            ];
        }

        return [
            'comptes' => $comptes,
            'societes' => $societes,
            'alerte_nif' => $alerte,
        ];
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creerCompte(array $donnees): array
    {
        $donnees['famille'] = FamilleCompteExtraction::PETROLE->value;

        return $this->compteExtractionService->creer($donnees);
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrerCompte(int $id, array $donnees, bool $confirmer = false): array
    {
        $this->exigerComptePetrole($id);
        $donnees['famille'] = FamilleCompteExtraction::PETROLE->value;

        return $this->compteExtractionService->enregistrer($id, $donnees, $confirmer);
    }

    /**
     * @return array<string, mixed>
     */
    public function supprimerCompte(int $id): array
    {
        $this->exigerComptePetrole($id);

        return $this->compteExtractionService->supprimer($id);
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creerSociete(array $donnees): array
    {
        return $this->societePetroliereService->creer($donnees);
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrerSociete(string $matricule, array $donnees): array
    {
        return $this->societePetroliereService->enregistrer($matricule, $donnees);
    }

    public function supprimerSociete(string $matricule): void
    {
        $this->societePetroliereService->supprimer($matricule);
    }

    private function exigerComptePetrole(int $id): CompteExtraction
    {
        $entite = $this->repository->trouverCompte($id);
        if (!$entite instanceof CompteExtraction) {
            throw new DonneesInvalidesException(
                sprintf('Compte pétrole #%d introuvable.', $id),
            );
        }

        return $entite;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserCompte(CompteExtraction $c): array
    {
        $nature = $c->getNature();
        $natureNull = $nature === null || $nature === '' ? null : $nature;

        return [
            'id' => $c->getId(),
            'famille' => $c->getFamille()->value,
            'famille_libelle' => $c->getFamille()->libelle(),
            'compte' => $c->getCompte(),
            'nature' => $c->getNature(),
            'libelle' => $c->getLibelle(),
            'type' => $c->getType(),
            'code_srot' => $c->getCodeSrot(),
            'bancaire_seulement' => $c->isBancaireSeulement(),
            'regroupement' => $c->getRegroupement(),
            'actif' => $c->isActif(),
            'ordre' => $c->getOrdre(),
            'valide_du' => $c->getValideDu()?->format('Y-m-d'),
            'valide_au' => $c->getValideAu()?->format('Y-m-d'),
            'fichier' => $c->getFichier(),
            'feuille' => $c->getFeuille(),
            'cree_le' => $c->getCreeLe()->format(\DateTimeInterface::ATOM),
            'modifie_le' => $c->getModifieLe()?->format(\DateTimeInterface::ATOM),
            'nb_lots' => $this->repository->compterLotsParCompte($c->getCompte(), $natureNull),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserSociete(SocietePetroliere $s): array
    {
        return [
            'matricule' => $s->getMatricule(),
            'nom' => $s->getNom(),
            'champ_nif' => $s->getChampNif(),
            'redevance_sup_min' => $s->getRedevanceSupMin(),
            'petrole' => $s->isPetrole(),
            'perimetre' => $s->isPetrole() ? 'Pétrole' : 'Hors pétrole',
        ];
    }
}
