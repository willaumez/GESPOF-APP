<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ExceptionCreditDelegue as Exception;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue as Ligne;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCatalogue;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCreditsDeleguesRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableCreditsDeleguesCalcul;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Référentiel « Crédits délégués » : exercice d'un crédit (préfixe AD de l'exercice, exceptions par
 * n° d'AD), ligne SROT de chaque exercice et disponibilités retenues, titre budgétaire (lecture seule).
 * Le moteur de fléchage applique ces règles à la place des tables CDEL_EXERCICE et CDEL_CODE. Toute
 * écriture est journalisée.
 */
final class ReferentielCreditsDeleguesService
{
    /** Table du titre budgétaire, partagée avec les avances au budget (lecture seule ici). */
    private const TABLE_TITRE = 'TITRE_AB';

    public function __construct(
        private readonly Repository $repository,
        private readonly ExerciceRepository $exercices,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly ReferentielLecteur $lecteur,
        private readonly FlechageParametrableService $flechageParametrable,
        private readonly FlechageDeterministeService $flechage,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(?int $annee): array
    {
        $exercice = $annee !== null ? $this->exercices->findByAnnee($annee) : null;

        return [
            'exercice' => $exercice !== null ? ['annee' => $exercice->getAnnee(), 'prefixe_ad' => $exercice->getPrefixeAd()] : null,
            'ad_non_conforme' => [
                'chiffres' => TableCreditsDeleguesCalcul::CHIFFRES_AD,
                'exercice_propose' => ['code' => TableCreditsDeleguesCalcul::PROPOSITION_AD_NON_CONFORME, 'libelle' => Ligne::EXERCICES[TableCreditsDeleguesCalcul::PROPOSITION_AD_NON_CONFORME]],
            ],
            'exceptions' => array_map(fn (Exception $e): array => $this->serialiserException($e), $this->repository->exceptions()),
            'lignes' => array_values(array_map(fn (Ligne $l): array => $this->serialiserLigne($l), $this->repository->lignes())),
            'titres' => $this->grilleTitres(),
            'options' => [
                'exercices' => self::liste(Ligne::EXERCICES),
                'disponibilites' => self::liste(Ligne::DISPONIBILITES),
                'lignes_srot' => array_map(
                    static fn (array $l): array => ['code' => $l['code'], 'libelle' => $l['libelle'], 'ligne_rd' => $l['ligne_rd']],
                    LignesSrotNomenclature::lignes(LignesSrotNomenclature::DEPENSES, ''),
                ),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Exceptions par n° d'AD (chef SOF)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $donnees numero_ad, exercice, motif
     *
     * @return array<string, mixed>
     */
    public function creerException(array $donnees): array
    {
        [$ad, $exercice, $motif] = $this->validerException(null, $donnees);
        $e = new Exception($ad, $exercice, $motif, $this->nomActeur());
        $this->em->persist($e);
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserException($e);
        $this->journaliser('CREER', 'exception', (string) $e->getId(), null, $apres);

        return $apres;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function modifierException(int $id, array $donnees): array
    {
        $e = $this->exception($id);
        $avant = $this->serialiserException($e);
        [$ad, $exercice, $motif] = $this->validerException($e, $donnees + ['numero_ad' => $e->getNumeroAd(), 'exercice' => $e->getExercice(), 'motif' => $e->getMotif()]);
        $e->setNumeroAd($ad)->setExercice($exercice)->setMotif($motif);
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserException($e);
        $this->journaliser('MODIFIER', 'exception', (string) $id, $avant, $apres);

        return $apres;
    }

    /**
     * @return array{supprime: true}
     */
    public function supprimerException(int $id): array
    {
        $e = $this->exception($id);
        $avant = $this->serialiserException($e);
        $this->em->remove($e);
        $this->em->flush();
        $this->viderCaches();
        $this->journaliser('SUPPRIMER', 'exception', (string) $id, $avant, null);

        return ['supprime' => true];
    }

    // ------------------------------------------------------------------
    // Lignes SROT (chef SOF)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $donnees code_srot, disponibilites, motif_hors (champs absents : inchangés)
     *
     * @return array<string, mixed>
     */
    public function modifierLigne(string $exercice, array $donnees): array
    {
        $ligne = $this->repository->lignes()[strtoupper($exercice)] ?? throw new DonneesInvalidesException('Cet exercice n’a pas de ligne dans le référentiel.');
        $avant = $this->serialiserLigne($ligne);
        $erreurs = [];

        $code = $ligne->getCodeSrot();
        if (array_key_exists('code_srot', $donnees)) {
            $code = mb_strtoupper(trim((string) ($donnees['code_srot'] ?? '')));
            if (!isset(LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '')[$code])) {
                $erreurs['code_srot'] = sprintf('« %s » n’est pas une ligne SROT de dépenses (les agrégats sont refusés).', $code);
            }
        }

        $disponibilites = $ligne->getDisponibilites();
        if (array_key_exists('disponibilites', $donnees)) {
            $disponibilites = [];
            foreach ((array) $donnees['disponibilites'] as $d) {
                $d = strtoupper(trim((string) $d));
                if (!isset(Ligne::DISPONIBILITES[$d])) {
                    $erreurs['disponibilites'] = sprintf('Disponibilité inconnue : « %s » (N, B ou R).', $d);
                    break;
                }
                $disponibilites[$d] = $d;
            }
            $disponibilites = array_values(array_intersect(array_keys(Ligne::DISPONIBILITES), $disponibilites));
        }

        $motif = $ligne->getMotifHors();
        if (array_key_exists('motif_hors', $donnees)) {
            $motif = trim((string) ($donnees['motif_hors'] ?? ''));
            if ($motif === '') {
                $erreurs['motif_hors'] = 'Le motif hors SROT est obligatoire.';
            } elseif (mb_strlen($motif) > 80) {
                $erreurs['motif_hors'] = 'Le motif ne doit pas dépasser 80 caractères.';
            }
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $ligne->setCodeSrot($code)->setDisponibilites($disponibilites)->setMotifHors($motif);
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserLigne($ligne);
        $this->journaliser('MODIFIER', 'ligne', $ligne->getExercice(), $avant, $apres);

        return $apres;
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $d
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function validerException(?Exception $e, array $d): array
    {
        $erreurs = [];
        $ad = trim((string) ($d['numero_ad'] ?? ''));
        if (preg_match('/^\d{6,20}$/', $ad) !== 1) {
            $erreurs['numero_ad'] = 'Le n° d’AD s’écrit en chiffres (ex. 2421001041).';
        } else {
            $autre = $this->repository->exceptionParAd($ad);
            if ($autre !== null && $autre->getId() !== $e?->getId()) {
                $erreurs['numero_ad'] = 'Ce n° d’AD a déjà une exception : modifiez-la.';
            }
        }
        $exercice = strtoupper(trim((string) ($d['exercice'] ?? '')));
        if (!isset(Ligne::EXERCICES[$exercice])) {
            $erreurs['exercice'] = 'Choisissez l’exercice forcé : courant ou arriéré.';
        }
        $motif = trim((string) ($d['motif'] ?? ''));
        if ($motif === '') {
            $erreurs['motif'] = 'Le motif est obligatoire.';
        } elseif (mb_strlen($motif) > 200) {
            $erreurs['motif'] = 'Le motif ne doit pas dépasser 200 caractères.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        return [$ad, $exercice, $motif];
    }

    /**
     * Grille du titre budgétaire en mode crédits délégués : grande nature (2 premiers chiffres) → titre.
     *
     * @return list<array{grandes_natures: string, titre: string, libelle: string}>
     */
    private function grilleTitres(): array
    {
        try {
            $table = $this->lecteur->compilerPourDate(self::TABLE_TITRE, new \DateTimeImmutable('today'));
        } catch (\Throwable) {
            return [];
        }
        $regles = $table->regles;
        usort($regles, static fn ($a, $b): int => $a->priorite <=> $b->priorite);
        $out = [];
        foreach ($regles as $r) {
            $cdel = strtolower(trim($r->cellules['CDEL'] ?? ''));
            if (trim($r->cellules['NAT'] ?? '') !== '' || ($cdel !== '' && $cdel !== 'vrai')) {
                continue;
            }
            $gnat = trim($r->cellules['GNAT'] ?? '');
            $titre = trim($r->cellules['TITRE'] ?? '');
            $grandes = $gnat === '' ? 'autre' : (string) preg_replace(['/^(\d+)\.\.(\d+)$/', '/\|/'], ['$1 à $2', ', '], $gnat);
            $out[] = [
                'grandes_natures' => $grandes,
                'titre' => $titre,
                'libelle' => $titre === '0' ? 'inconnu' : ExecutionDepensesCatalogue::libelleTitre($titre),
            ];
        }

        return $out;
    }

    private function exception(int $id): Exception
    {
        return $this->repository->find($id) ?? throw new DonneesInvalidesException('Cette exception est introuvable.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserException(Exception $e): array
    {
        return [
            'id' => $e->getId(),
            'numero_ad' => $e->getNumeroAd(),
            'exercice' => ['code' => $e->getExercice(), 'libelle' => Ligne::EXERCICES[$e->getExercice()] ?? $e->getExercice()],
            'motif' => $e->getMotif(),
            'conforme' => TableCreditsDeleguesCalcul::adConforme($e->getNumeroAd()),
            'cree_par' => $e->getCreePar(),
            'cree_le' => $e->getCreeLe()->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserLigne(Ligne $l): array
    {
        return [
            'exercice' => ['code' => $l->getExercice(), 'libelle' => Ligne::EXERCICES[$l->getExercice()] ?? $l->getExercice()],
            'code_srot' => $l->getCodeSrot(),
            'libelle_srot' => LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '')[$l->getCodeSrot()] ?? null,
            'disponibilites' => $l->getDisponibilites(),
            'motif_hors' => $l->getMotifHors(),
        ];
    }

    /**
     * @param array<string, string> $choix
     *
     * @return list<array{code: string, libelle: string}>
     */
    private static function liste(array $choix): array
    {
        $out = [];
        foreach ($choix as $code => $libelle) {
            $out[] = ['code' => (string) $code, 'libelle' => $libelle];
        }

        return $out;
    }

    /** Les règles modifiées s'appliquent tout de suite (moteur, chaînes compilées, fléchage). */
    private function viderCaches(): void
    {
        $this->lecteur->viderCache();
        $this->flechageParametrable->reset();
        $this->flechage->reset();
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $objet, string $cle, ?array $avant, ?array $apres): void
    {
        $this->journalAuditService->enregistrer($action, 'referentiel_credits_delegues_'.$objet, $cle, $this->acteur(), $avant, $apres);
    }

    private function acteur(): ?Utilisateur
    {
        $u = $this->security->getUser();

        return $u instanceof Utilisateur ? $u : null;
    }

    private function nomActeur(): ?string
    {
        $u = $this->acteur();

        return $u !== null ? trim($u->getPrenom().' '.$u->getNom()) : null;
    }
}
