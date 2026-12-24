<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleReglementOrdonnance as Regle;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Imports\Support\CleDoublonXrgv;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository as Repository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Référentiel « Règlements sur ordonnances » : les règles de classement d'un règlement, lues dans
 * l'ordre (la première qui s'applique donne la ligne SROT de dépenses, ou « Hors SROT » avec son
 * motif). Le moteur de fléchage applique ces règles à la place de la table paramétrable REGLEMENTS,
 * pour les règlements comme pour les avances au budget. Toute écriture est journalisée.
 */
final class ReferentielReglementsService
{
    /** Source des feuilles de la Nomenclature SROT dépenses alimentées par les règlements. */
    public const SOURCE_NOMENCLATURE = 'REGLEMENTS';

    public function __construct(
        private readonly Repository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly FlechageDeterministeService $flechage,
        private readonly FlechageParametrableService $flechageParametrable,
        private readonly ReferentielLecteur $lecteur,
    ) {
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * Règles dans l'ordre, colonnes des doublons et listes des formulaires.
     *
     * @return array<string, mixed>
     */
    public function obtenir(): array
    {
        $regles = $this->repository->dansLOrdre();
        $motifs = [];
        foreach ($regles as $r) {
            if ($r->getMotifHors() !== null) {
                $motifs[$r->getMotifHors()] = true;
            }
        }

        return [
            'regles' => array_map(fn (Regle $r): array => $this->serialiser($r), $regles),
            'doublons' => [
                'colonnes' => array_map('mb_strtoupper', CleDoublonXrgv::COLONNES),
            ],
            'options' => [
                'exercices' => self::liste(Regle::EXERCICES),
                'titres' => self::liste(Regle::TITRES),
                'conditions_nature' => self::liste(Regle::CONDITIONS_NATURE),
                'lignes_srot' => $this->lignesSrot(),
                'motifs' => array_keys($motifs),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(int $id): array
    {
        return $this->serialiser($this->regle($id));
    }

    // ------------------------------------------------------------------
    // Actions (chef SOF)
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(array $donnees): array
    {
        $regle = $this->enregistrer(null, $donnees);
        $apres = $this->serialiser($regle);
        $this->journaliser('CREER', (int) $regle->getId(), null, $apres);

        return $apres;
    }

    /**
     * Champs absents : inchangés (l'interrupteur « Actif » n'envoie que actif).
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function modifier(int $id, array $donnees): array
    {
        $regle = $this->regle($id);
        $avant = $this->serialiser($regle);
        $this->enregistrer($regle, $donnees);
        $apres = $this->serialiser($regle);
        $this->journaliser('MODIFIER', $id, $avant, $apres);

        return $apres;
    }

    /**
     * @return array{supprime: true}
     */
    public function supprimer(int $id): array
    {
        $regle = $this->regle($id);
        $avant = $this->serialiser($regle);
        $this->em->remove($regle);
        $this->em->flush();
        $this->viderCaches();
        $this->journaliser('SUPPRIMER', $id, $avant, null);

        return ['supprime' => true];
    }

    // ------------------------------------------------------------------
    // Tester une ligne
    // ------------------------------------------------------------------

    /**
     * Classe une ligne saisie avec les règles enregistrées et montre la règle qui s'applique.
     *
     * @param array<string, mixed> $donnees exercice (ANT ou COURANT), titre, nature, categorie, mode
     *
     * @return array<string, mixed>
     */
    public function tester(array $donnees): array
    {
        $exercice = strtoupper(trim((string) ($donnees['exercice'] ?? '')));
        if (!in_array($exercice, [Regle::EXERCICE_ANTERIEUR, Regle::EXERCICE_COURANT], true)) {
            throw DonneesInvalidesException::pourChamps(['exercice' => 'Choisissez l’exercice : antérieur ou courant.']);
        }
        $titre = trim((string) ($donnees['titre'] ?? ''));
        $nature = trim((string) ($donnees['nature'] ?? ''));
        $categorie = mb_strtoupper(trim((string) ($donnees['categorie'] ?? '')));
        $mode = trim((string) ($donnees['mode'] ?? ''));

        $motif = TableReglementsCalcul::motifAClasser($titre, $nature);
        if ($motif !== null) {
            return ['statut' => 'A_CLASSER', 'code' => null, 'libelle' => null, 'motif' => $motif, 'regle' => null];
        }

        $res = $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
            'categorie' => $categorie,
            'type' => $exercice === Regle::EXERCICE_ANTERIEUR ? 'ANT' : 'EX',
            'titre' => $titre,
            'nature' => $nature,
            'mdr' => $mode === '' ? 0 : $mode,
        ], new \DateTimeImmutable('today'));

        $ordre = isset($res['meta']['regle']) ? (int) $res['meta']['regle'] : null;
        $regle = $ordre !== null ? $this->repository->parOrdre($ordre) : null;
        if (!$regle instanceof Regle) {
            return ['statut' => 'A_CLASSER', 'code' => null, 'libelle' => null, 'motif' => 'Aucune règle active ne s’applique à cette ligne.', 'regle' => null];
        }
        $code = $regle->getCodeSrot();

        return [
            'statut' => $code !== null ? 'RETENU' : 'HORS_SROT',
            'code' => $code,
            'libelle' => $code !== null ? ($this->libellesSrot()[$code] ?? null) : null,
            'motif' => $regle->getMotifHors(),
            'regle' => $this->serialiser($regle),
        ];
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrer(?Regle $regle, array $d): Regle
    {
        $erreurs = [];
        $a = static fn (string $cle): bool => $regle === null || array_key_exists($cle, $d);

        $ordre = $regle?->getOrdre() ?? 0;
        if ($a('ordre')) {
            $lu = filter_var(trim((string) ($d['ordre'] ?? '')), FILTER_VALIDATE_INT);
            if (!is_int($lu) || $lu < 1 || $lu > 99999) {
                $erreurs['ordre'] = 'L’ordre est un nombre entier de 1 à 99999.';
            } else {
                $ordre = $lu;
                $autre = $this->repository->parOrdre($lu);
                if ($autre !== null && $autre->getId() !== $regle?->getId()) {
                    $erreurs['ordre'] = sprintf('La règle %d existe déjà : choisissez un autre ordre.', $lu);
                }
            }
        }

        $exercice = $regle?->getExercice() ?? Regle::EXERCICE_TOUS;
        if ($a('exercice')) {
            $exercice = $this->choix($d['exercice'] ?? Regle::EXERCICE_TOUS, Regle::EXERCICES);
            if ($exercice === null) {
                $erreurs['exercice'] = 'Choisissez l’exercice : Tous, Antérieur ou Courant.';
            }
        }

        $titre = $regle?->getTitre() ?? Regle::TITRE_TOUS;
        if ($a('titre')) {
            $titre = $this->choix($d['titre'] ?? Regle::TITRE_TOUS, Regle::TITRES);
            if ($titre === null) {
                $erreurs['titre'] = 'Choisissez le titre : Tous, 1 à 6, ou Hors 1 à 6.';
            }
        }

        $condition = $regle?->getNatureCondition() ?? Regle::NATURES_TOUTES;
        $natures = $regle?->getNatures() ?? [];
        if ($a('nature_condition') || array_key_exists('natures', $d)) {
            $condition = $this->choix($d['nature_condition'] ?? $condition, Regle::CONDITIONS_NATURE);
            $natures = $this->natures($d['natures'] ?? $natures);
            if ($condition === null) {
                $erreurs['nature_condition'] = 'Choisissez la condition : Toutes, Commence par, ou Est l’une de.';
            } elseif ($condition === Regle::NATURES_TOUTES) {
                $natures = [];
            } elseif ($natures === null) {
                $erreurs['natures'] = sprintf('Une nature s’écrit en chiffres, %d au plus (ex. 661 ou 661901).', TableReglementsCalcul::CHIFFRES_NATURE);
            } elseif ($natures === []) {
                $erreurs['natures'] = 'Indiquez au moins une nature.';
            }
        }

        $categories = $regle?->getCategorieAutreQue();
        if (array_key_exists('categorie_autre_que', $d)) {
            $categories = $this->categories($d['categorie_autre_que']);
            if ($categories === false) {
                $erreurs['categorie_autre_que'] = 'Une catégorie s’écrit en lettres (ex. REG, TPG).';
            }
        }

        $mode = $regle?->getModeMinimum();
        if (array_key_exists('mode_minimum', $d)) {
            $brut = trim((string) ($d['mode_minimum'] ?? ''));
            $lu = filter_var($brut, FILTER_VALIDATE_INT);
            if ($brut === '') {
                $mode = null;
            } elseif (!is_int($lu) || $lu < 0) {
                $erreurs['mode_minimum'] = 'Le mode de règlement est un nombre entier (ex. 700).';
            } else {
                $mode = $lu;
            }
        }

        $code = $regle?->getCodeSrot();
        $motif = $regle?->getMotifHors();
        if ($a('code_srot') || array_key_exists('motif_hors', $d)) {
            $code = $this->premierMot($d['code_srot'] ?? ($a('code_srot') ? '' : $code));
            $code = $code === '' ? null : mb_strtoupper($code);
            $motif = trim((string) ($d['motif_hors'] ?? ($motif ?? '')));
            if ($code !== null && !isset($this->libellesSrot()[$code])) {
                $erreurs['code_srot'] = sprintf('« %s » n’est pas une ligne SROT de dépenses alimentée par les règlements (les agrégats sont refusés).', $code);
            } elseif ($code === null && $motif === '') {
                $erreurs['motif_hors'] = 'Une règle « Hors SROT » a besoin de son motif.';
            } elseif (mb_strlen($motif) > 80) {
                $erreurs['motif_hors'] = 'Le motif ne doit pas dépasser 80 caractères.';
            }
        }

        $note = $regle?->getNote() ?? '';
        if (array_key_exists('note', $d)) {
            $note = trim((string) ($d['note'] ?? ''));
            if (mb_strlen($note) > 200) {
                $erreurs['note'] = 'La note ne doit pas dépasser 200 caractères.';
            }
        }

        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($regle?->isActif() ?? true);

        if ($erreurs === []) {
            $signature = self::signature((string) $exercice, (string) $titre, (string) $condition, (array) $natures, is_string($categories) ? $categories : null, $mode);
            foreach ($this->repository->dansLOrdre() as $autre) {
                if ($autre->getId() !== $regle?->getId() && self::signature($autre->getExercice(), $autre->getTitre(), $autre->getNatureCondition(), $autre->getNatures(), $autre->getCategorieAutreQue(), $autre->getModeMinimum()) === $signature) {
                    $erreurs['ordre'] = sprintf('La règle %d a déjà ces conditions : modifiez-la plutôt.', $autre->getOrdre());
                    break;
                }
            }
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        if ($regle === null) {
            $regle = new Regle($ordre);
            $this->em->persist($regle);
        }
        $regle->setOrdre($ordre)
            ->setExercice((string) $exercice)
            ->setTitre((string) $titre)
            ->setNatures((string) $condition, (array) $natures)
            ->setCategorieAutreQue(is_string($categories) ? $categories : null)
            ->setModeMinimum($mode)
            ->setResultat($code, $code === null ? $motif : null)
            ->setNote($note)
            ->setActif($actif);
        $this->em->flush();
        $this->viderCaches();

        return $regle;
    }

    /**
     * Les conditions d'une règle : deux règles aux mêmes conditions sont refusées (la seconde ne
     * s'appliquerait jamais).
     *
     * @param list<string> $natures
     */
    private static function signature(string $exercice, string $titre, string $condition, array $natures, ?string $categories, ?int $mode): string
    {
        sort($natures);

        return implode('#', [$exercice, $titre, $condition, implode('|', $natures), (string) $categories, (string) $mode]);
    }

    /** Les règles modifiées s'appliquent tout de suite (moteur, chaînes compilées, fléchage). */
    private function viderCaches(): void
    {
        $this->lecteur->viderCache();
        $this->flechageParametrable->reset();
        $this->flechage->reset();
    }

    private function regle(int $id): Regle
    {
        return $this->repository->find($id) ?? throw new DonneesInvalidesException('Cette règle est introuvable.');
    }

    // ------------------------------------------------------------------
    // Champs
    // ------------------------------------------------------------------

    /**
     * Natures saisies (liste, ou texte séparé par des virgules, espaces ou « | »), sans doublon.
     * Null : une valeur n'est pas en chiffres.
     *
     * @return list<string>|null
     */
    private function natures(mixed $valeur): ?array
    {
        $morceaux = is_array($valeur) ? $valeur : preg_split('/[\s,;|]+/', (string) ($valeur ?? ''));
        $out = [];
        foreach ((array) $morceaux as $m) {
            $m = trim((string) $m);
            if ($m === '') {
                continue;
            }
            if (preg_match('/^\d{1,'.TableReglementsCalcul::CHIFFRES_NATURE.'}$/', $m) !== 1) {
                return null;
            }
            $out[$m] = true;
        }

        return array_map('strval', array_keys($out));
    }

    /** Catégories « REG, TPG » → « REG|TPG » ; vide : null (toutes) ; false : saisie illisible. */
    private function categories(mixed $valeur): string|false|null
    {
        $morceaux = is_array($valeur) ? $valeur : preg_split('/[\s,;|]+/', (string) ($valeur ?? ''));
        $out = [];
        foreach ((array) $morceaux as $m) {
            $m = mb_strtoupper(trim((string) $m));
            if ($m === '') {
                continue;
            }
            if (preg_match('/^[A-Z0-9]{1,10}$/', $m) !== 1) {
                return false;
            }
            $out[$m] = true;
        }

        return $out === [] ? null : implode('|', array_keys($out));
    }

    /**
     * @param array<string, string> $choix code → libellé
     */
    private function choix(mixed $valeur, array $choix): ?string
    {
        $saisie = mb_strtolower(trim((string) ($valeur ?? '')));
        foreach ($choix as $code => $libelle) {
            if ($saisie === mb_strtolower((string) $code) || $saisie === mb_strtolower($libelle)) {
                return (string) $code;
            }
        }

        return null;
    }

    private function booleen(mixed $valeur): bool
    {
        return is_bool($valeur) ? $valeur : in_array(mb_strtolower(trim((string) $valeur)), ['1', 'oui', 'true', 'vrai', 'actif'], true);
    }

    /** Premier mot d'une cellule (« Z · Autres biens et services » → Z). */
    private function premierMot(mixed $valeur): string
    {
        $mots = preg_split('/[\s·—–]+/u', trim((string) ($valeur ?? '')));

        return trim((string) ($mots[0] ?? ''));
    }

    // ------------------------------------------------------------------
    // Sérialisation
    // ------------------------------------------------------------------

    /**
     * @return array<string, mixed>
     */
    private function serialiser(Regle $r): array
    {
        $libelles = $this->libellesSrot();
        $code = $r->getCodeSrot();

        return [
            'id' => $r->getId(),
            'ordre' => $r->getOrdre(),
            'exercice' => ['code' => $r->getExercice(), 'libelle' => Regle::EXERCICES[$r->getExercice()] ?? $r->getExercice()],
            'titre' => ['code' => $r->getTitre(), 'libelle' => Regle::TITRES[$r->getTitre()] ?? $r->getTitre()],
            'nature_condition' => ['code' => $r->getNatureCondition(), 'libelle' => Regle::CONDITIONS_NATURE[$r->getNatureCondition()] ?? $r->getNatureCondition()],
            'natures' => $r->getNatures(),
            'categorie_autre_que' => $r->getCategorieAutreQue() !== null ? explode('|', $r->getCategorieAutreQue()) : [],
            'mode_minimum' => $r->getModeMinimum(),
            'code_srot' => $code,
            'libelle_srot' => $code !== null ? ($libelles[$code] ?? null) : null,
            'motif_hors' => $r->getMotifHors(),
            'note' => $r->getNote(),
            'actif' => $r->isActif(),
            'phrase' => TableReglementsCalcul::phrase($r, $code !== null ? ($libelles[$code] ?? null) : null),
        ];
    }

    /**
     * @return list<array{code: string, libelle: string, ligne_rd: int}>
     */
    private function lignesSrot(): array
    {
        return array_map(
            static fn (array $l): array => ['code' => $l['code'], 'libelle' => $l['libelle'], 'ligne_rd' => $l['ligne_rd']],
            LignesSrotNomenclature::lignes(LignesSrotNomenclature::DEPENSES, self::SOURCE_NOMENCLATURE),
        );
    }

    /**
     * @return array<string, string> code → libellé
     */
    private function libellesSrot(): array
    {
        return LignesSrotNomenclature::libelles(LignesSrotNomenclature::DEPENSES, self::SOURCE_NOMENCLATURE);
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

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, int $id, ?array $avant, ?array $apres): void
    {
        $utilisateur = $this->security->getUser();
        $this->journalAuditService->enregistrer(
            $action,
            'referentiel_reglements_ordonnances',
            (string) $id,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
    }
}
