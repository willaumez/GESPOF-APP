<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Exception\RubriqueIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * CRUD référentiel comptes d'extraction (SPEC §6.4).
 */
class CompteExtractionService
{
    private const MOTIF_COMPTE = '/^\d{4}(-[0-9A-Z%]+)*%?$/';

    public function __construct(
        private readonly CompteExtractionRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lister(
        ?string $famille = null,
        ?bool $actifsSeulement = true,
        ?string $recherche = null,
    ): array {
        $familleEnum = $famille !== null && $famille !== ''
            ? FamilleCompteExtraction::tryFrom(strtoupper($famille))
            : null;

        return array_map(
            fn (CompteExtraction $c): array => $this->serialiser($c, true),
            $this->repository->lister($familleEnum, $actifsSeulement, $recherche),
        );
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(array $donnees): array
    {
        $entite = $this->construire($donnees);
        $entite->setCreePar($this->acteur());
        $entite->setModifiePar($this->acteur());
        $this->verifierUniciteActive($entite);
        $this->em->persist($entite);
        $this->em->flush();

        $apres = $this->serialiser($entite, true);
        $this->journalAuditService->enregistrer('CREER', 'compte_extraction', (string) $entite->getId(), $this->acteur(), null, $apres);

        return $apres;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $id, array $donnees, bool $confirmer = false): array
    {
        $entite = $this->exiger($id);
        $avant = $this->serialiser($entite, true);
        $nbLots = $this->repository->compterLotsParCompte($entite->getCompte(), $this->natureOuNull($entite));
        if ($nbLots > 0 && !$confirmer) {
            throw new DonneesInvalidesException(sprintf(
                'Ce compte figure dans %d lot(s) ; la modification s\'applique aux prochaines extractions. Confirmez pour poursuivre.',
                $nbLots,
            ));
        }

        $this->appliquer($entite, $donnees);
        $entite->setModifiePar($this->acteur());
        $this->verifierUniciteActive($entite, $entite->getId());
        $this->em->flush();

        $apres = $this->serialiser($entite, true);
        $this->journalAuditService->enregistrer(
            'MODIFIER',
            'compte_extraction',
            (string) $entite->getId(),
            $this->acteur(),
            $avant,
            $apres,
        );

        return $apres;
    }

    /**
     * @return array<string, mixed>
     */
    public function supprimer(int $id): array
    {
        $entite = $this->exiger($id);
        $this->refuserPetrole($entite->getFamille());
        $avant = $this->serialiser($entite, true);
        $nbLots = $this->repository->compterLotsParCompte($entite->getCompte(), $this->natureOuNull($entite));

        if ($nbLots === 0) {
            $this->em->remove($entite);
            $this->em->flush();
            $this->journalAuditService->enregistrer(
                'SUPPRIMER',
                'compte_extraction',
                (string) $id,
                $this->acteur(),
                $avant,
                null,
            );

            return [
                'action' => 'suppression',
                'message' => 'Compte supprimé.',
                'nb_lots' => 0,
            ];
        }

        $entite->setActif(false);
        $entite->setValideAu(new \DateTimeImmutable());
        $entite->setModifiePar($this->acteur());
        $this->em->flush();

        $apres = $this->serialiser($entite, true);
        $this->journalAuditService->enregistrer(
            'DESACTIVER',
            'compte_extraction',
            (string) $entite->getId(),
            $this->acteur(),
            $avant,
            $apres,
        );

        return [
            'action' => 'desactivation',
            'message' => sprintf(
                'Ce compte figure dans %d lot(s) : désactivation (aucune suppression en cascade).',
                $nbLots,
            ),
            'nb_lots' => $nbLots,
            'compte' => $apres,
        ];
    }

    public function exporterCsv(?string $famille = null): string
    {
        $lignes = $this->lister($famille, null);
        $fh = fopen('php://temp', 'r+b');
        if ($fh === false) {
            throw new DonneesInvalidesException('Export CSV impossible.');
        }
        fputcsv($fh, [
            'id', 'famille', 'compte', 'nature', 'libelle', 'type', 'code_srot',
            'bancaire_seulement', 'regroupement', 'actif', 'ordre',
            'valide_du', 'valide_au', 'fichier', 'feuille',
        ], ';');
        foreach ($lignes as $l) {
            fputcsv($fh, [
                $l['id'],
                $l['famille'],
                $l['compte'],
                $l['nature'],
                $l['libelle'],
                $l['type'],
                $l['code_srot'] ?? '',
                $l['bancaire_seulement'] ? 'oui' : 'non',
                $l['regroupement'] ?? '',
                $l['actif'] ? 'oui' : 'non',
                $l['ordre'],
                $l['valide_du'] ?? '',
                $l['valide_au'] ?? '',
                $l['fichier'] ?? '',
                $l['feuille'] ?? '',
            ], ';');
        }
        rewind($fh);
        $csv = stream_get_contents($fh);
        fclose($fh);

        return $csv === false ? '' : $csv;
    }

    /**
     * @return array{crees: int, modifies: int, ignores: int, apercu: list<array<string, mixed>>}
     */
    public function apercuImportCsv(string $contenu): array
    {
        return $this->traiterImportCsv($contenu, true);
    }

    /**
     * @return array{crees: int, modifies: int, ignores: int, apercu: list<array<string, mixed>>}
     */
    public function validerImportCsv(string $contenu): array
    {
        return $this->traiterImportCsv($contenu, false);
    }

    /**
     * @return array{crees: int, modifies: int, ignores: int, apercu: list<array<string, mixed>>}
     */
    private function traiterImportCsv(string $contenu, bool $dryRun): array
    {
        $rapport = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'apercu' => []];
        $fh = fopen('php://memory', 'r+b');
        if ($fh === false) {
            throw new DonneesInvalidesException('Fichier CSV illisible.');
        }
        fwrite($fh, $contenu);
        rewind($fh);
        $entetes = fgetcsv($fh, 0, ';', '"', '\\');
        if (!is_array($entetes)) {
            fclose($fh);
            throw new DonneesInvalidesException('CSV vide ou sans en-tête.');
        }
        $entetes = array_map(static fn ($h) => trim(mb_strtolower((string) $h)), $entetes);

        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }
            $assoc = [];
            foreach ($entetes as $i => $cle) {
                $assoc[$cle] = isset($row[$i]) ? trim((string) $row[$i]) : '';
            }
            if (($assoc['compte'] ?? '') === '') {
                continue;
            }
            $donnees = [
                'famille' => $assoc['famille'] ?? FamilleCompteExtraction::DOUANE->value,
                'compte' => $assoc['compte'] ?? '',
                'nature' => $assoc['nature'] ?? '',
                'libelle' => $assoc['libelle'] ?? '',
                'type' => $assoc['type'] ?? '',
                'code_srot' => $assoc['code_srot'] ?? null,
                'bancaire_seulement' => $assoc['bancaire_seulement'] ?? 'non',
                'regroupement' => $assoc['regroupement'] ?? null,
                'actif' => $assoc['actif'] ?? 'oui',
                'ordre' => $assoc['ordre'] ?? '1',
                'valide_du' => $assoc['valide_du'] ?? null,
                'valide_au' => $assoc['valide_au'] ?? null,
                'fichier' => $assoc['fichier'] ?? null,
                'feuille' => $assoc['feuille'] ?? null,
            ];
            $idBrut = $assoc['id'] ?? '';
            $existant = is_numeric($idBrut) ? $this->repository->find((int) $idBrut) : null;

            try {
                if ($existant instanceof CompteExtraction) {
                    if (!$dryRun) {
                        $this->appliquer($existant, $donnees);
                        $existant->setModifiePar($this->acteur());
                    }
                    ++$rapport['modifies'];
                    $rapport['apercu'][] = $this->ligneApercuImport('modifier', $donnees);
                } else {
                    if (!$dryRun) {
                        $entite = $this->construire($donnees);
                        $entite->setCreePar($this->acteur());
                        $entite->setModifiePar($this->acteur());
                        $this->em->persist($entite);
                    }
                    ++$rapport['crees'];
                    $rapport['apercu'][] = $this->ligneApercuImport('creer', $donnees);
                }
            } catch (DonneesInvalidesException $e) {
                ++$rapport['ignores'];
                $rapport['apercu'][] = $this->ligneApercuImport('erreur', $donnees, $e->getMessage());
            }
        }
        fclose($fh);

        if (!$dryRun) {
            $this->em->flush();
        }

        return $rapport;
    }

    private function construire(array $donnees): CompteExtraction
    {
        $famille = FamilleCompteExtraction::tryFrom(strtoupper(trim((string) ($donnees['famille'] ?? ''))));
        if (!$famille instanceof FamilleCompteExtraction) {
            throw new DonneesInvalidesException('Famille de compte invalide.');
        }
        $this->refuserPetrole($famille);
        $compte = trim((string) ($donnees['compte'] ?? ''));
        $this->verifierMotifCompte($compte, $famille);
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '') {
            throw new DonneesInvalidesException('Le libellé est obligatoire.');
        }
        $nature = $this->parserNullableString($donnees['nature'] ?? null);
        $entite = new CompteExtraction($famille, $compte, $libelle, $nature);
        $type = $this->parserNullableString($donnees['type'] ?? null);
        if ($type !== null) {
            $entite->setType($type);
        }
        $entite->setBancaireSeulement($this->parserOui($donnees['bancaire_seulement'] ?? false));
        $entite->setCodeSrot($this->parserNullableString($donnees['code_srot'] ?? null));
        $entite->setRegroupement($this->parserNullableString($donnees['regroupement'] ?? null));
        $entite->setActif($this->parserOui($donnees['actif'] ?? true));
        $entite->setOrdre((int) ($donnees['ordre'] ?? 0));
        $entite->setValideDu($this->parserDate($donnees['valide_du'] ?? null));
        $entite->setValideAu($this->parserDate($donnees['valide_au'] ?? null));
        $entite->setFichier($this->parserNullableString($donnees['fichier'] ?? null));
        $entite->setFeuille($this->parserNullableString($donnees['feuille'] ?? null));

        return $entite;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function appliquer(CompteExtraction $entite, array $donnees): void
    {
        $this->refuserPetrole($entite->getFamille());
        if (array_key_exists('libelle', $donnees)) {
            $libelle = trim((string) $donnees['libelle']);
            if ($libelle === '') {
                throw new DonneesInvalidesException('Le libellé est obligatoire.');
            }
            $entite->setLibelle($libelle);
        }
        if (array_key_exists('type', $donnees)) {
            $entite->setType($this->parserNullableString($donnees['type']));
        }
        if (array_key_exists('nature', $donnees)) {
            $entite->setNature($this->parserNullableString($donnees['nature']));
        }
        if (array_key_exists('bancaire_seulement', $donnees)) {
            $entite->setBancaireSeulement($this->parserOui($donnees['bancaire_seulement']));
        }
        if (array_key_exists('code_srot', $donnees)) {
            $entite->setCodeSrot($this->parserNullableString($donnees['code_srot']));
        }
        if (array_key_exists('regroupement', $donnees)) {
            $entite->setRegroupement($this->parserNullableString($donnees['regroupement']));
        }
        if (array_key_exists('actif', $donnees)) {
            $entite->setActif($this->parserOui($donnees['actif']));
        }
        if (array_key_exists('ordre', $donnees)) {
            $entite->setOrdre((int) $donnees['ordre']);
        }
        if (array_key_exists('valide_du', $donnees)) {
            $entite->setValideDu($this->parserDate($donnees['valide_du']));
        }
        if (array_key_exists('valide_au', $donnees)) {
            $entite->setValideAu($this->parserDate($donnees['valide_au']));
        }
        if (array_key_exists('fichier', $donnees)) {
            $entite->setFichier($this->parserNullableString($donnees['fichier']));
        }
        if (array_key_exists('feuille', $donnees)) {
            $entite->setFeuille($this->parserNullableString($donnees['feuille']));
        }
    }

    /**
     * Ligne d'aperçu d'import (dry-run ou validation) — champs métier lisibles pour le dialog.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private function ligneApercuImport(string $action, array $donnees, ?string $motif = null): array
    {
        $ligne = [
            'action' => $action,
            'famille' => (string) ($donnees['famille'] ?? ''),
            'compte' => (string) ($donnees['compte'] ?? ''),
            'nature' => (string) ($donnees['nature'] ?? ''),
            'libelle' => (string) ($donnees['libelle'] ?? ''),
            'type' => (string) ($donnees['type'] ?? ''),
            'code_srot' => (string) ($donnees['code_srot'] ?? ''),
            'actif' => (string) ($donnees['actif'] ?? ''),
            'ordre' => (string) ($donnees['ordre'] ?? ''),
        ];
        if ($motif !== null && $motif !== '') {
            $ligne['motif'] = $motif;
        }

        return $ligne;
    }

    private function verifierMotifCompte(string $compte, FamilleCompteExtraction $famille): void
    {
        if ($famille === FamilleCompteExtraction::DEVERSEMENTS) {
            return;
        }
        if (!preg_match(self::MOTIF_COMPTE, $compte)) {
            throw new DonneesInvalidesException(sprintf('Compte « %s » : format invalide.', $compte));
        }
    }

    private function verifierUniciteActive(CompteExtraction $entite, ?int $horsId = null): void
    {
        if (!$entite->isActif()) {
            return;
        }
        $doublon = $this->repository->trouverActifParCle(
            $entite->getFamille(),
            $entite->getCompte(),
            $entite->getNature(),
        );
        if ($doublon instanceof CompteExtraction && $doublon->getId() !== $horsId) {
            throw new DonneesInvalidesException(sprintf(
                'Un compte actif existe déjà pour %s / %s / %s.',
                $entite->getFamille()->value,
                $entite->getCompte(),
                $entite->getNature() ?? '—',
            ));
        }
    }

    /**
     * Les comptes PETROLE, DOUANE, RECETTES_FISCALES et TVA se gèrent dans leur référentiel, pas dans
     * cet écran.
     */
    private function refuserPetrole(FamilleCompteExtraction $famille): void
    {
        if ($famille === FamilleCompteExtraction::PETROLE) {
            throw new DonneesInvalidesException(
                'Les comptes pétroliers se gèrent dans Configuration › Référentiels › Recettes pétrolières.',
            );
        }
        if ($famille === FamilleCompteExtraction::DOUANE) {
            throw new DonneesInvalidesException(
                'Les comptes douaniers se gèrent dans Configuration › Référentiels › Recettes douanes.',
            );
        }
        if ($famille === FamilleCompteExtraction::RECETTES_FISCALES) {
            throw new DonneesInvalidesException(
                'Les comptes des recettes fiscales se gèrent dans Configuration › Référentiels › Recettes fiscales.',
            );
        }
        if ($famille === FamilleCompteExtraction::TVA) {
            throw new DonneesInvalidesException(
                'Les comptes de TVA se gèrent dans Configuration › Référentiels › Remboursements TVA.',
            );
        }
    }

    private function exiger(int $id): CompteExtraction
    {
        $entite = $this->repository->find($id);
        if (!$entite instanceof CompteExtraction) {
            throw new RubriqueIntrouvableException(sprintf('Compte d\'extraction #%d introuvable.', $id));
        }

        return $entite;
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiser(CompteExtraction $c, bool $avecUtilisation = false): array
    {
        $out = [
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
        ];
        if ($avecUtilisation) {
            $out['nb_lots'] = $this->repository->compterLotsParCompte($c->getCompte(), $this->natureOuNull($c));
        }

        return $out;
    }

    private function natureOuNull(CompteExtraction $c): ?string
    {
        $n = $c->getNature();

        return $n === null || $n === '' ? null : $n;
    }

    private function parserOui(mixed $valeur): bool
    {
        if (is_bool($valeur)) {
            return $valeur;
        }

        return in_array(strtolower(trim((string) $valeur)), ['1', 'true', 'oui', 'yes', 'o'], true);
    }

    private function parserNullableString(mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $t = trim((string) $valeur);

        return $t === '' ? null : $t;
    }

    private function parserDate(mixed $valeur): ?\DateTimeImmutable
    {
        if ($valeur === null || trim((string) $valeur) === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('Y-m-d', (string) $valeur);

        return $d instanceof \DateTimeImmutable ? $d : null;
    }

    private function acteur(): ?Utilisateur
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }
}