<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\Entite\Utilisateur;
use Doctrine\ORM\EntityManagerInterface;

class ReferentielStructureService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ValidationLigneReferentiel $validation,
        private readonly JournalAuditService $journalAuditService,
    ) {
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function creerReferentiel(array $donnees, ?Utilisateur $auteur = null): Referentiel
    {
        $code = strtoupper(trim((string) ($donnees['code'] ?? '')));
        if ($code === '') {
            throw new DonneesInvalidesException('Code de référentiel obligatoire.');
        }
        if ($this->referentielRepository->findOneByCode($code) !== null) {
            throw new DonneesInvalidesException(sprintf('Référentiel « %s » existe déjà.', $code));
        }

        $nature = NatureReferentiel::from(strtoupper((string) ($donnees['nature'] ?? 'LISTE')));
        $ref = new Referentiel($code, (string) ($donnees['libelle'] ?? $code), $nature);
        $ref->setColonnesCle(array_values((array) ($donnees['colonnes_cle'] ?? [])));
        $ref->setParExercice((bool) ($donnees['par_exercice'] ?? false));
        $ref->setRoleModification((string) ($donnees['role_modification'] ?? 'CHEF_SOF'));
        $ref->setSourceOrigine(isset($donnees['source_origine']) ? (string) $donnees['source_origine'] : null);
        $ref->setDescription(isset($donnees['description']) ? (string) $donnees['description'] : null);

        $this->em->persist($ref);
        $this->em->flush();

        $this->journalAuditService->enregistrer(
            'creer',
            'sof_referentiel',
            $code,
            $auteur,
            null,
            ['code' => $code, 'nature' => $nature->value],
        );

        return $ref;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function ajouterColonne(Referentiel $referentiel, array $donnees, ?Utilisateur $auteur = null): ReferentielColonne
    {
        $code = trim((string) ($donnees['code'] ?? ''));
        if ($code === '') {
            throw new DonneesInvalidesException('Code de colonne obligatoire.');
        }
        if ($this->colonneRepository->findOneParCode($referentiel, $code) !== null) {
            throw new DonneesInvalidesException(sprintf('Colonne « %s » déjà déclarée.', $code));
        }

        $role = RoleColonneReferentiel::from(strtoupper((string) ($donnees['role'] ?? 'ATTRIBUT')));
        $type = TypeColonneReferentiel::from(strtolower((string) ($donnees['type'] ?? 'texte')));
        $this->verifierRoleNature($referentiel, $role);

        $expr = isset($donnees['expression']) ? trim((string) $donnees['expression']) : null;
        if ($role === RoleColonneReferentiel::DERIVEE && $expr !== null && $expr !== '') {
            $this->validation->validerExpressionDerivee($expr);
        }

        $colonne = new ReferentielColonne(
            $referentiel,
            $code,
            (string) ($donnees['libelle'] ?? $code),
            $type,
            $role,
        );
        $colonne->setObligatoire((bool) ($donnees['obligatoire'] ?? false));
        $colonne->setValeursAutorisees(isset($donnees['valeurs_autorisees']) ? (array) $donnees['valeurs_autorisees'] : null);
        $colonne->setExpression($expr !== '' ? $expr : null);
        $colonne->setUnite(isset($donnees['unite']) ? (string) $donnees['unite'] : null);
        $colonne->setOrdre((int) ($donnees['ordre'] ?? 0));
        $colonne->setSysteme((bool) ($donnees['systeme'] ?? false));

        $cibleCode = isset($donnees['referentiel_cible']) ? strtoupper((string) $donnees['referentiel_cible']) : null;
        if ($cibleCode !== null && $cibleCode !== '') {
            $colonne->setReferentielCible(
                $this->referentielRepository->findOneByCode($cibleCode)
                    ?? throw new DonneesInvalidesException(sprintf('Référentiel cible « %s » introuvable.', $cibleCode)),
            );
        }

        $this->em->persist($colonne);
        $this->em->flush();

        $this->journalAuditService->enregistrer(
            'ajouter_colonne',
            'sof_referentiel',
            $referentiel->getCode(),
            $auteur,
            null,
            ['colonne' => $code, 'role' => $role->value],
        );

        return $colonne;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    public function modifierColonne(ReferentielColonne $colonne, array $donnees, ?Utilisateur $auteur = null): ReferentielColonne
    {
        if ($colonne->isSysteme()) {
            $libelle = $donnees['libelle'] ?? null;
            if ($libelle === null) {
                throw new DonneesInvalidesException('Une colonne système ne peut modifier que son libellé.');
            }
            $colonne->setLibelle((string) $libelle);
            $this->em->flush();
            $this->journalAuditService->enregistrer(
                'modifier_colonne',
                'sof_referentiel',
                $colonne->getReferentiel()->getCode(),
                $auteur,
                null,
                ['colonne' => $colonne->getCode(), 'libelle' => $libelle],
            );

            return $colonne;
        }

        if (isset($donnees['type']) && strtolower((string) $donnees['type']) !== $colonne->getType()->value) {
            if ($colonne->isSysteme()) {
                throw new DonneesInvalidesException('Le type d\'une colonne système ne peut pas être modifié.');
            }
            $colonne->setType(TypeColonneReferentiel::from(strtolower((string) $donnees['type'])));
        }
        if (isset($donnees['libelle'])) {
            $colonne->setLibelle((string) $donnees['libelle']);
        }
        if (isset($donnees['obligatoire'])) {
            $colonne->setObligatoire((bool) $donnees['obligatoire']);
        }
        if (\array_key_exists('valeurs_autorisees', $donnees)) {
            $colonne->setValeursAutorisees($donnees['valeurs_autorisees'] !== null ? (array) $donnees['valeurs_autorisees'] : null);
        }
        if (isset($donnees['expression'])) {
            $expr = trim((string) $donnees['expression']);
            if ($colonne->getRole() === RoleColonneReferentiel::DERIVEE && $expr !== '') {
                $this->validation->validerExpressionDerivee($expr);
            }
            $colonne->setExpression($expr !== '' ? $expr : null);
        }
        if (isset($donnees['ordre'])) {
            $colonne->setOrdre((int) $donnees['ordre']);
        }

        $this->em->flush();
        $this->journalAuditService->enregistrer(
            'modifier_colonne',
            'sof_referentiel',
            $colonne->getReferentiel()->getCode(),
            $auteur,
            null,
            ['colonne' => $colonne->getCode()],
        );

        return $colonne;
    }

    public function terminerColonne(ReferentielColonne $colonne, \DateTimeImmutable $valideAu, ?Utilisateur $auteur = null): ReferentielColonne
    {
        if ($colonne->isSysteme()) {
            throw new DonneesInvalidesException('Une colonne système ne peut pas être terminée.');
        }
        if ($colonne->getValideAu() !== null) {
            throw new DonneesInvalidesException('Cette colonne est déjà terminée.');
        }
        $colonne->setValideAu($valideAu);
        $this->em->flush();

        $this->journalAuditService->enregistrer(
            'terminer_colonne',
            'sof_referentiel',
            $colonne->getReferentiel()->getCode(),
            $auteur,
            null,
            ['colonne' => $colonne->getCode(), 'valide_au' => $valideAu->format('Y-m-d')],
        );

        return $colonne;
    }

    private function verifierRoleNature(Referentiel $referentiel, RoleColonneReferentiel $role): void
    {
        $listeRoles = [RoleColonneReferentiel::CLE, RoleColonneReferentiel::ATTRIBUT];
        $tableRoles = [
            RoleColonneReferentiel::ENTREE,
            RoleColonneReferentiel::DERIVEE,
            RoleColonneReferentiel::SORTIE,
        ];

        if ($referentiel->getNature() === NatureReferentiel::TABLE_DECISION && !\in_array($role, $tableRoles, true)) {
            throw new DonneesInvalidesException('Rôle incompatible avec une table de décision.');
        }
        if ($referentiel->getNature() === NatureReferentiel::LISTE && !\in_array($role, $listeRoles, true)) {
            throw new DonneesInvalidesException('Rôle incompatible avec une liste.');
        }
    }
}