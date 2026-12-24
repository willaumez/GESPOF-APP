<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureAvance as Nature;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TitreGrandeNature as Titre;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesCatalogue;
use App\Module\ServiceOperationsFinancieres\Imports\Service\IgAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Référentiel « Avances au budget » : exercice d'une avance (lecture seule), natures à 2 chiffres,
 * natures à 6 chiffres (règles des règlements, bouton « Tester ») et grille du titre budgétaire, la seule
 * de GESPOF (aussi pour les crédits délégués). Le moteur de fléchage applique ces règles à la place des
 * tables ABCD, TITRE_AB et TITRE_AVANCES. Toute écriture est journalisée.
 */
final class ReferentielAvancesBudgetService
{
    private const TITRE_MAX = 6;
    private const MOTIF_MAX = 120;
    /** Catégorie et mode de règlement d'une avance pour les règles des règlements (classeur). */
    public const CATEGORIE_REGLEMENTS = 'REG';
    public const MODE_REGLEMENTS = 0;
    /** Type d'exercice attendu par les règles des règlements. */
    public const TYPE_REGLEMENTS = [Nature::EXERCICE => 'EX', Nature::ANTERIEURE => 'ANT'];

    public function __construct(
        private readonly Repository $repository,
        private readonly ExerciceRepository $exercices,
        private readonly IgAvancesBudgetService $imports,
        private readonly ReferentielReglementsRepository $reglements,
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
            'exercice' => $exercice !== null ? ['annee' => $exercice->getAnnee(), 'deux_chiffres' => Calcul::deuxChiffres($exercice->getAnnee())] : null,
            'familles' => array_map(static fn (array $f): array => ['compte' => $f['compte'], 'prefixe' => $f['prefixe'], 'lot' => $f['source']], $this->imports->familles()),
            'natures' => array_map(fn (Nature $n): array => $this->serialiserNature($n), $this->repository->natures()),
            'titres' => array_map(fn (Titre $t): array => $this->serialiserTitre($t), $this->repository->grille()),
            'options' => [
                'exercices' => array_map(static fn (string $c, string $l): array => ['code' => $c, 'libelle' => $l], array_keys(Nature::EXERCICES), Nature::EXERCICES),
                'titres' => array_map(static fn (int $t): array => ['code' => $t, 'libelle' => self::libelleTitre($t)], range(0, self::TITRE_MAX)),
                'lignes_srot' => array_map(
                    static fn (array $l): array => ['code' => $l['code'], 'libelle' => $l['libelle'], 'ligne_rd' => $l['ligne_rd']],
                    LignesSrotNomenclature::lignes(LignesSrotNomenclature::DEPENSES, ''),
                ),
            ],
        ];
    }

    /**
     * « Tester » : titre, règle et ligne SROT d'une nature pour un exercice d'avance.
     *
     * @return array<string, mixed>
     */
    public function tester(string $exercice, string $nature): array
    {
        $exercice = strtoupper(trim($exercice));
        $erreurs = [];
        if (!isset(Nature::EXERCICES[$exercice])) {
            $erreurs['exercice'] = 'Choisissez l’exercice de l’avance : de l’exercice ou antérieure.';
        }
        $texte = trim($nature);
        $nat = Calcul::nature($texte);
        if ($texte !== '' && $nat === null) {
            $erreurs['nature'] = 'La nature s’écrit en chiffres (2 ou 6), ou reste vide.';
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        $titre = Calcul::titre($nat, $this->repository->grille());
        $out = [
            'exercice' => ['code' => $exercice, 'libelle' => Nature::EXERCICES[$exercice]],
            'nature' => $nat,
            'grande_nature' => Calcul::grandeNature($nat),
            'titre' => ['code' => $titre, 'libelle' => self::libelleTitre($titre)],
            'source' => Calcul::estNatureCourte($nat) ? 'NATURES' : 'REGLEMENTS',
            'code_srot' => null,
            'libelle_srot' => null,
            'motif' => null,
            'regle' => null,
            'a_classer' => false,
        ];
        $natures = $this->repository->naturesActives();
        if (Calcul::estNatureCourte($nat)) {
            $ligne = Calcul::ligneSrot($nat, $exercice, $natures);
            $out['a_classer'] = $ligne === null;
            $out['code_srot'] = $ligne['code_srot'] ?? null;
            $out['motif'] = $ligne === null ? 'Nature absente du référentiel : à classer' : $ligne['motif'];
        } else {
            $res = $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
                'categorie' => self::CATEGORIE_REGLEMENTS,
                'type' => self::TYPE_REGLEMENTS[$exercice],
                'titre' => (string) $titre,
                'nature' => (string) $nat,
                'mdr' => self::MODE_REGLEMENTS,
            ], new \DateTimeImmutable('today'));
            $code = (string) ($res['code'] ?? '');
            $regle = isset($res['meta']['regle']) ? $this->reglements->parOrdre((int) $res['meta']['regle']) : null;
            $out['code_srot'] = $code !== '' && $code !== 'NONE' ? $code : null;
            $out['motif'] = $out['code_srot'] === null ? ($regle?->getMotifHors() ?? $res['motif'] ?? null) : null;
            $out['regle'] = $regle !== null ? ['ordre' => $regle->getOrdre(), 'phrase' => TableReglementsCalcul::phrase($regle)] : null;
        }
        $out['libelle_srot'] = $out['code_srot'] !== null ? (LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '')[$out['code_srot']] ?? null) : null;
        $out['titre_budgetaire'] = Calcul::titreBudgetaire($out['code_srot'], $titre, $nat, $natures);

        return $out;
    }

    // ------------------------------------------------------------------
    // Natures à 2 chiffres (chef SOF)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $donnees natures, code_exercice, motif_exercice, code_anterieure, motif_anterieure, titre_budgetaire, actif
     *
     * @return array<string, mixed>
     */
    public function creerNature(array $donnees): array
    {
        $v = $this->validerNature(null, $donnees);
        $n = new Nature($v['natures'], $v['code_exercice'], $v['motif_exercice'], $v['code_anterieure'], $v['motif_anterieure'], $v['titre_budgetaire'], $this->repository->ordreSuivant(), $v['actif'], $this->nomActeur());
        $this->em->persist($n);
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserNature($n);
        $this->journaliser('CREER', 'nature', (string) $n->getId(), null, $apres);

        return $apres;
    }

    /**
     * @param array<string, mixed> $donnees champs absents : inchangés
     *
     * @return array<string, mixed>
     */
    public function modifierNature(int $id, array $donnees): array
    {
        $n = $this->nature($id);
        $avant = $this->serialiserNature($n);
        $v = $this->validerNature($n, $donnees + [
            'natures' => $n->getNatures(),
            'code_exercice' => $n->code(Nature::EXERCICE),
            'motif_exercice' => $n->motif(Nature::EXERCICE),
            'code_anterieure' => $n->code(Nature::ANTERIEURE),
            'motif_anterieure' => $n->motif(Nature::ANTERIEURE),
            'titre_budgetaire' => $n->getTitreBudgetaire(),
            'actif' => $n->estActif(),
        ]);
        $n->modifier($v['natures'], $v['code_exercice'], $v['motif_exercice'], $v['code_anterieure'], $v['motif_anterieure'], $v['titre_budgetaire'], $v['actif'], $this->nomActeur());
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserNature($n);
        $this->journaliser('MODIFIER', 'nature', (string) $id, $avant, $apres);

        return $apres;
    }

    /**
     * @return array{supprime: true}
     */
    public function supprimerNature(int $id): array
    {
        $n = $this->nature($id);
        $avant = $this->serialiserNature($n);
        $this->em->remove($n);
        $this->em->flush();
        $this->viderCaches();
        $this->journaliser('SUPPRIMER', 'nature', (string) $id, $avant, null);

        return ['supprime' => true];
    }

    // ------------------------------------------------------------------
    // Grille du titre budgétaire (chef SOF)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $donnees titre_avance, titre_credit_delegue (champs absents : inchangés)
     *
     * @return array<string, mixed>
     */
    public function modifierTitre(int $id, array $donnees): array
    {
        $t = $this->repository->ligneGrille($id) ?? throw new DonneesInvalidesException('Cette ligne de la grille est introuvable.');
        $avant = $this->serialiserTitre($t);
        $erreurs = [];
        $titres = [];
        foreach (['titre_avance' => $t->getTitreAvance(), 'titre_credit_delegue' => $t->getTitreCreditDelegue()] as $champ => $actuel) {
            $titres[$champ] = $actuel;
            if (array_key_exists($champ, $donnees)) {
                $valeur = filter_var($donnees[$champ], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::TITRE_MAX]]);
                if (!is_int($valeur)) {
                    $erreurs[$champ] = sprintf('Le titre va de 0 à %d.', self::TITRE_MAX);
                    continue;
                }
                $titres[$champ] = $valeur;
            }
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        $t->modifierTitres($titres['titre_avance'], $titres['titre_credit_delegue']);
        $this->em->flush();
        $this->viderCaches();
        $apres = $this->serialiserTitre($t);
        $this->journaliser('MODIFIER', 'titre', (string) $id, $avant, $apres);

        return $apres;
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $d
     *
     * @return array{natures: list<string>, code_exercice: ?string, motif_exercice: ?string, code_anterieure: ?string, motif_anterieure: ?string, titre_budgetaire: int, actif: bool}
     */
    private function validerNature(?Nature $actuelle, array $d): array
    {
        $erreurs = [];
        $brutes = \is_array($d['natures'] ?? null) ? $d['natures'] : preg_split('/[\s,;]+/', (string) ($d['natures'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $natures = [];
        foreach ((array) $brutes as $brute) {
            $nat = trim((string) $brute);
            if (preg_match('/^\d{2}$/', $nat) !== 1) {
                $erreurs['natures'] = sprintf('« %s » n’est pas une nature à 2 chiffres.', $nat);
                break;
            }
            $natures[$nat] = $nat;
        }
        $natures = array_values($natures);
        sort($natures);
        if (!isset($erreurs['natures'])) {
            foreach ($this->repository->natures() as $autre) {
                if ($autre->getId() === $actuelle?->getId()) {
                    continue;
                }
                $communes = array_intersect($natures, $autre->getNatures());
                if ($communes !== []) {
                    $erreurs['natures'] = sprintf('La nature %s est déjà dans une autre ligne : modifiez-la.', reset($communes));
                    break;
                }
                if ($natures === [] && $autre->estNatureVide()) {
                    $erreurs['natures'] = 'La ligne « nature vide » existe déjà : modifiez-la.';
                    break;
                }
            }
        }

        $lignes = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $resultat = ['natures' => $natures];
        foreach (['exercice', 'anterieure'] as $cote) {
            $code = mb_strtoupper(trim((string) ($d['code_'.$cote] ?? '')));
            $motif = trim((string) ($d['motif_'.$cote] ?? ''));
            if ($code !== '') {
                if (!isset($lignes[$code])) {
                    $erreurs['code_'.$cote] = sprintf('« %s » n’est pas une ligne SROT de dépenses (les agrégats sont refusés).', $code);
                }
                $motif = '';
            } elseif ($motif === '') {
                $erreurs['motif_'.$cote] = 'Choisissez une ligne SROT, ou donnez le motif hors SROT.';
            } elseif (mb_strlen($motif) > self::MOTIF_MAX) {
                $erreurs['motif_'.$cote] = sprintf('Le motif ne doit pas dépasser %d caractères.', self::MOTIF_MAX);
            }
            $resultat['code_'.$cote] = $code !== '' ? $code : null;
            $resultat['motif_'.$cote] = $motif !== '' ? $motif : null;
        }

        $titre = filter_var($d['titre_budgetaire'] ?? 0, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::TITRE_MAX]]);
        if (!is_int($titre)) {
            $erreurs['titre_budgetaire'] = sprintf('Le titre budgétaire va de 0 à %d.', self::TITRE_MAX);
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        return $resultat + ['titre_budgetaire' => (int) $titre, 'actif' => filter_var($d['actif'] ?? true, FILTER_VALIDATE_BOOL)];
    }

    private function nature(int $id): Nature
    {
        return $this->repository->find($id) ?? throw new DonneesInvalidesException('Cette nature est introuvable.');
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserNature(Nature $n): array
    {
        $lignes = LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, '');
        $cote = static fn (string $exercice): array => [
            'code_srot' => $n->code($exercice),
            'libelle_srot' => $n->code($exercice) !== null ? ($lignes[$n->code($exercice)] ?? null) : null,
            'motif' => $n->code($exercice) === null ? $n->motif($exercice) : null,
        ];

        return [
            'id' => $n->getId(),
            'natures' => $n->getNatures(),
            'libelle' => $n->estNatureVide() ? 'vide' : implode(', ', $n->getNatures()),
            'exercice' => $cote(Nature::EXERCICE),
            'anterieure' => $cote(Nature::ANTERIEURE),
            'titre_budgetaire' => $n->getTitreBudgetaire(),
            'actif' => $n->estActif(),
            'modifie_par' => $n->getModifiePar(),
            'modifie_le' => $n->getModifieLe()->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serialiserTitre(Titre $t): array
    {
        return [
            'id' => $t->getId(),
            'grandes_natures' => $t->getGrandesNatures(),
            'libelle' => self::libelleGrandesNatures($t->getGrandesNatures()),
            'titre_avance' => ['code' => $t->getTitreAvance(), 'libelle' => self::libelleTitre($t->getTitreAvance())],
            'titre_credit_delegue' => ['code' => $t->getTitreCreditDelegue(), 'libelle' => self::libelleTitre($t->getTitreCreditDelegue())],
        ];
    }

    /**
     * « 60, 61, 62 », « 20 à 26 », « 00 », « autre ».
     *
     * @param list<int> $grandes
     */
    public static function libelleGrandesNatures(array $grandes): string
    {
        if ($grandes === []) {
            return 'autre';
        }
        sort($grandes);
        $suite = \count($grandes) > 3 && end($grandes) - $grandes[0] === \count($grandes) - 1;

        return $suite
            ? sprintf('%02d à %02d', $grandes[0], end($grandes))
            : implode(', ', array_map(static fn (int $g): string => sprintf('%02d', $g), $grandes));
    }

    public static function libelleTitre(int $titre): string
    {
        return $titre === 0 ? 'inconnu' : ExecutionDepensesCatalogue::libelleTitre((string) $titre);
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
        $this->journalAuditService->enregistrer($action, 'referentiel_avances_budget_'.$objet, $cle, $this->acteur(), $avant, $apres);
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
