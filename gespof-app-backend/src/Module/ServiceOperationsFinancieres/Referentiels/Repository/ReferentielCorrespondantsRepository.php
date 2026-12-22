<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteCorrespondant;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotCorrespondants as Lignes;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ResolutionCorrespondant;
use Doctrine\DBAL\Connection;

/**
 * Référentiel des correspondants (tables sof_correspondant_*) : listes paginées de l'écran
 * (recherche sans accents, filtres, tri en liste blanche) et lecture d'ensemble pour le fléchage et
 * la chaîne du mois.
 *
 * @phpstan-import-type ReferentielCorrespondants from ResolutionCorrespondant
 */
final class ReferentielCorrespondantsRepository
{
    public const RESSOURCES = ['categories', 'comptes', 'racines'];

    private const HORS_SROT = CompteCorrespondant::HORS_SROT;

    /** Ligne effective d'un compte : la sienne, sinon celle de sa catégorie, sinon « Hors SROT ». */
    private const LIGNE_COMPTE = [
        'recettes' => "coalesce(c.ligne_recettes, k.ligne_recettes, '".self::HORS_SROT."')",
        'depenses' => "coalesce(c.ligne_depenses, k.ligne_depenses, '".self::HORS_SROT."')",
    ];

    /** Clés de tri acceptées par ressource → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'categories' => [
            'categorie' => 'k.libelle', 'recettes' => 'k.ligne_recettes', 'depenses' => 'k.ligne_depenses',
            'nb_comptes' => 'nb_comptes', 'ordre' => 'k.ordre', 'statut' => 'k.actif',
        ],
        'comptes' => [
            'compte' => 'c.compte', 'libelle' => 'c.libelle', 'categorie' => 'k.ordre',
            'recettes' => self::LIGNE_COMPTE['recettes'], 'depenses' => self::LIGNE_COMPTE['depenses'], 'statut' => 'c.actif',
        ],
        'racines' => ['racine' => 'r.racine', 'categorie' => 'k.ordre', 'nb_comptes' => 'nb_comptes', 'statut' => 'r.actif'],
    ];

    private const TRIS_DEFAUT = [
        'categories' => ['k.ordre ASC', 'k.libelle ASC'],
        'comptes' => ['c.compte ASC'],
        'racines' => ['r.racine ASC'],
    ];

    /** Autres référentiels, dans « Aussi suivi dans » (familles de sof_compte_extraction, puis tables fiscale et TVA). */
    private const AUTRES_REFERENTIELS = [
        'PETROLE' => 'Recettes pétrolières',
        'DOUANE' => 'Recettes douanes',
        'FISCAL' => 'Recettes fiscales',
        'TVA' => 'Remboursements TVA',
        'AVANCES' => 'Avances au budget',
        'CREDITS_DELEGUES' => 'Crédits délégués',
        'FICHES_COMPTES' => 'Fiches de comptes',
    ];

    public function __construct(
        private readonly Connection $connexion,
    ) {
    }

    /**
     * @return list<string>
     */
    public function trisAutorises(string $ressource): array
    {
        return array_keys(self::TRIS[$ressource] ?? []);
    }

    /**
     * Liste paginée. La page demandée au-delà de la dernière est ramenée à la dernière.
     *
     * @param array<string, mixed> $criteres
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int}
     */
    public function paginer(string $ressource, array $criteres): array
    {
        [$select, $from, $conditions, $params] = $this->requete($ressource, $criteres);
        $where = implode(' AND ', $conditions);
        $total = (int) $this->connexion->fetchOne(sprintf('SELECT COUNT(*) FROM %s WHERE %s', $from, $where), $params);

        $parPage = $criteres['par_page'] ?? null;
        $page = max(1, (int) ($criteres['page'] ?? 1));
        $sql = sprintf('SELECT %s FROM %s WHERE %s ORDER BY %s', $select, $from, $where, implode(', ', $this->ordreSql($ressource, $criteres)));
        if ($parPage !== null) {
            $page = min($page, max(1, (int) ceil($total / $parPage)));
            $sql .= sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage);
        }
        $ailleurs = $ressource === 'comptes' ? $this->autresReferentiels() : [];

        return [
            'items' => array_map(
                fn (array $l): array => $this->formater($ressource, $l, $ailleurs),
                $this->connexion->fetchAllAssociative($sql, $params),
            ),
            'total' => $total,
            'page' => $page,
        ];
    }

    /**
     * Une ligne. Clés : identifiant de la catégorie, numéro du compte, racine.
     *
     * @return array<string, mixed>|null
     */
    public function trouver(string $ressource, string $cle): ?array
    {
        return $this->paginer($ressource, ['cle' => $cle, 'statut' => 'tous', 'par_page' => 1])['items'][0] ?? null;
    }

    /** Identifiant d'une catégorie par son libellé exact. */
    public function idCategorie(string $libelle): ?int
    {
        $id = $this->connexion->fetchOne('SELECT id FROM sof_correspondant_categorie WHERE libelle = :l', ['l' => $libelle]);

        return $id !== false ? (int) $id : null;
    }

    /**
     * Listes des formulaires et des filtres.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return [
            'categories' => array_map(
                static fn (array $l): array => ['id' => (int) $l['id'], 'libelle' => (string) $l['libelle'], 'actif' => (bool) $l['actif']],
                $this->connexion->fetchAllAssociative('SELECT id, libelle, actif FROM sof_correspondant_categorie ORDER BY ordre, libelle'),
            ),
            'lignes_recettes' => Lignes::options(Lignes::RECETTES),
            'lignes_depenses' => Lignes::options(Lignes::DEPENSES),
        ];
    }

    /**
     * Tout le référentiel, actif ou non : catégories par libellé, comptes et racines par numéro.
     *
     * @return ReferentielCorrespondants
     */
    public function referentielComplet(): array
    {
        $texte = static fn (mixed $v): ?string => $v !== null && $v !== '' ? (string) $v : null;
        $out = ['categories' => [], 'comptes' => [], 'racines' => []];
        foreach ($this->connexion->fetchAllAssociative('SELECT * FROM sof_correspondant_categorie ORDER BY ordre, libelle') as $l) {
            $out['categories'][(string) $l['libelle']] = [
                'id' => (int) $l['id'],
                'libelle' => (string) $l['libelle'],
                'R' => $texte($l['ligne_recettes']),
                'D' => $texte($l['ligne_depenses']),
                'motif_R' => $texte($l['motif_recettes']),
                'motif_D' => $texte($l['motif_depenses']),
                'actif' => (bool) $l['actif'],
            ];
        }
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT c.*, k.libelle AS categorie FROM sof_correspondant_compte c
             JOIN sof_correspondant_categorie k ON k.id = c.categorie_id ORDER BY c.compte',
        ) as $l) {
            $out['comptes'][(string) $l['compte']] = [
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'inclut' => (bool) $l['inclut_sous_comptes'],
                'categorie' => (string) $l['categorie'],
                'R' => $texte($l['ligne_recettes']),
                'D' => $texte($l['ligne_depenses']),
                'motif' => $texte($l['motif_hors_srot']),
                'actif' => (bool) $l['actif'],
            ];
        }
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT r.racine, r.actif, k.libelle AS categorie FROM sof_correspondant_racine r
             LEFT JOIN sof_correspondant_categorie k ON k.id = r.categorie_id ORDER BY r.racine',
        ) as $l) {
            $out['racines'][(string) $l['racine']] = [
                'racine' => (string) $l['racine'],
                'categorie' => $texte($l['categorie']),
                'actif' => (bool) $l['actif'],
            ];
        }

        return $out;
    }

    /**
     * Ce qui dépend d'une catégorie : comptes, racines surveillées, montants du fichier DSI.
     *
     * @return array{comptes: int, racines: int, mouvements: int}
     */
    public function usagesCategorie(int $id): array
    {
        $l = $this->connexion->fetchAssociative(
            'SELECT (SELECT count(*) FROM sof_correspondant_compte WHERE categorie_id = k.id) AS comptes,
                    (SELECT count(*) FROM sof_correspondant_racine WHERE categorie_id = k.id) AS racines,
                    (SELECT count(*) FROM sof_correspondant_mouvement m WHERE m.categorie = k.libelle) AS mouvements
             FROM sof_correspondant_categorie k WHERE k.id = :id',
            ['id' => $id],
        ) ?: [];

        return [
            'comptes' => (int) ($l['comptes'] ?? 0),
            'racines' => (int) ($l['racines'] ?? 0),
            'mouvements' => (int) ($l['mouvements'] ?? 0),
        ];
    }

    /** Montants du fichier DSI sur un compte ; une racine compte aussi ceux de ses sous-comptes. */
    public function nbMouvements(string $compte, bool $inclutSousComptes): int
    {
        return (int) $this->connexion->fetchOne(
            'SELECT count(*) FROM sof_correspondant_mouvement WHERE compte = :c'.($inclutSousComptes ? " OR compte LIKE :c || '%'" : ''),
            ['c' => $compte],
        );
    }

    /**
     * Racines de comptes (« inclut les sous-comptes ») qui recouvrent celle-ci ou qu'elle recouvre.
     *
     * @return list<string>
     */
    public function racinesRecouvrantes(string $racine): array
    {
        return array_map('strval', $this->connexion->fetchFirstColumn(
            "SELECT compte FROM sof_correspondant_compte
             WHERE inclut_sous_comptes = true AND compte <> :r AND (compte LIKE :r || '%' OR :r LIKE compte || '%') ORDER BY compte",
            ['r' => $racine],
        ));
    }

    public function ordreSuivant(): int
    {
        return 1 + (int) $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_correspondant_categorie');
    }

    /** Premier jour du premier mois encore modifiable, ou null. */
    public function debutPeriodesOuvertes(): ?\DateTimeImmutable
    {
        $debut = $this->connexion->fetchOne("SELECT min(make_date(exercice_annee, mois, 1)) FROM sof_periode WHERE statut IN ('ouverte', 'en_controle')");

        return is_string($debut) ? new \DateTimeImmutable($debut) : null;
    }

    /**
     * Comptes et motifs (« 4742-% ») des autres référentiels, avec le nom de celui-ci.
     *
     * @return list<array{motif: string, referentiel: string}>
     */
    public function autresReferentiels(): array
    {
        $parReferentiel = array_fill_keys(array_keys(self::AUTRES_REFERENTIELS), []);
        foreach ($this->connexion->fetchAllAssociative(
            "SELECT compte, famille FROM sof_compte_extraction WHERE actif = true
             UNION SELECT compte, 'FISCAL' FROM sof_fiscal_compte WHERE actif = true
             UNION SELECT compte, 'TVA' FROM sof_tva_compte WHERE actif = true ORDER BY 2, 1",
        ) as $l) {
            if (isset($parReferentiel[$l['famille']])) {
                $parReferentiel[$l['famille']][] = ['motif' => (string) $l['compte'], 'referentiel' => self::AUTRES_REFERENTIELS[$l['famille']]];
            }
        }

        return array_merge(...array_values($parReferentiel));
    }

    /**
     * @param array<string, mixed> $criteres
     *
     * @return array{0: string, 1: string, 2: list<string>, 3: array<string, mixed>}
     */
    private function requete(string $ressource, array $criteres): array
    {
        $params = [];
        $where = ['1 = 1'];
        [$alias, $select, $from, $recherche, $cle] = match ($ressource) {
            'categories' => [
                'k',
                'k.*, (SELECT count(*) FROM sof_correspondant_compte c WHERE c.categorie_id = k.id AND c.actif = true) AS nb_comptes',
                'sof_correspondant_categorie k',
                ['k.libelle', 'k.ligne_recettes', 'k.ligne_depenses', 'k.motif_recettes', 'k.motif_depenses'],
                'CAST(k.id AS TEXT)',
            ],
            'comptes' => [
                'c',
                'c.*, k.libelle AS categorie, k.actif AS categorie_active, k.ligne_recettes AS categorie_recettes,
                 k.ligne_depenses AS categorie_depenses, k.motif_recettes, k.motif_depenses',
                'sof_correspondant_compte c JOIN sof_correspondant_categorie k ON k.id = c.categorie_id',
                ['c.compte', 'c.libelle', 'k.libelle'],
                'c.compte',
            ],
            'racines' => [
                'r',
                "r.*, k.libelle AS categorie, k.actif AS categorie_active,
                 (SELECT count(*) FROM sof_correspondant_compte c WHERE c.actif = true AND c.compte LIKE r.racine || '-%') AS nb_comptes",
                'sof_correspondant_racine r LEFT JOIN sof_correspondant_categorie k ON k.id = r.categorie_id',
                ['r.racine', 'k.libelle'],
                'r.racine',
            ],
            default => throw new \InvalidArgumentException(sprintf('Ressource inconnue : %s', $ressource)),
        };

        $statut = $criteres['statut'] ?? 'actifs';
        if ($statut !== 'tous') {
            $where[] = $alias.'.actif = '.($statut === 'inactifs' ? 'false' : 'true');
        }
        if (($criteres['categorie'] ?? null) !== null && $ressource !== 'categories') {
            $where[] = 'k.id = :categorie';
            $params['categorie'] = (int) $criteres['categorie'];
        }
        foreach (['recettes', 'depenses'] as $sens) {
            if (($criteres[$sens] ?? null) === null || $ressource === 'racines') {
                continue;
            }
            $where[] = ($ressource === 'comptes' ? self::LIGNE_COMPTE[$sens] : "coalesce(k.ligne_$sens, '".self::HORS_SROT."')").' = :'.$sens;
            $params[$sens] = $criteres[$sens];
        }
        if ($ressource === 'comptes' && ($criteres['exception'] ?? null) !== null) {
            $where[] = '(c.ligne_recettes IS NOT NULL OR c.ligne_depenses IS NOT NULL) = '.($criteres['exception'] ? 'true' : 'false');
        }

        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q !== '') {
            $where[] = sprintf("unaccent(lower(concat_ws(' ', %s))) LIKE unaccent(lower(:q)) ESCAPE '\\'", implode(', ', $recherche));
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        if (($criteres['cle'] ?? null) !== null) {
            $where[] = $cle.' = :cle';
            $params['cle'] = $criteres['cle'];
        }

        return [$select, $from, $where, $params];
    }

    /**
     * @param array<string, mixed> $criteres
     *
     * @return list<string>
     */
    private function ordreSql(string $ressource, array $criteres): array
    {
        $tri = $criteres['tri'] ?? null;
        $defaut = self::TRIS_DEFAUT[$ressource];
        if ($tri === null || !isset(self::TRIS[$ressource][$tri])) {
            return $defaut;
        }

        return [self::TRIS[$ressource][$tri].' '.(($criteres['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC').' NULLS LAST', ...$defaut];
    }

    /**
     * @param array<string, mixed>                            $l
     * @param list<array{motif: string, referentiel: string}> $ailleurs
     *
     * @return array<string, mixed>
     */
    private function formater(string $ressource, array $l, array $ailleurs): array
    {
        $texte = static fn (mixed $v): ?string => $v !== null && $v !== '' ? (string) $v : null;
        if ($ressource === 'categories') {
            return [
                'id' => (int) $l['id'],
                'categorie' => (string) $l['libelle'],
                'recettes' => self::ligne(Lignes::RECETTES, $texte($l['ligne_recettes']), $texte($l['motif_recettes'])),
                'depenses' => self::ligne(Lignes::DEPENSES, $texte($l['ligne_depenses']), $texte($l['motif_depenses'])),
                'nb_comptes' => (int) $l['nb_comptes'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ];
        }
        $categorie = $l['categorie_id'] !== null
            ? ['id' => (int) $l['categorie_id'], 'libelle' => (string) $l['categorie'], 'actif' => (bool) $l['categorie_active']]
            : null;
        if ($ressource === 'racines') {
            return [
                'racine' => (string) $l['racine'],
                'categorie' => $categorie,
                'nb_comptes' => (int) $l['nb_comptes'],
                'actif' => (bool) $l['actif'],
            ];
        }
        $effective = static function (string $sens, string $nom) use ($l, $texte): array {
            $propre = $texte($l['ligne_'.$nom]);

            return match (true) {
                $propre === self::HORS_SROT => self::ligne($sens, null, $texte($l['motif_hors_srot']), true),
                $propre !== null => self::ligne($sens, $propre, null, true),
                default => self::ligne($sens, $texte($l['categorie_'.$nom]), $texte($l['motif_'.$nom])),
            };
        };
        $compte = (string) $l['compte'];

        return [
            'compte' => $compte,
            'libelle' => (string) $l['libelle'],
            'inclut_sous_comptes' => (bool) $l['inclut_sous_comptes'],
            'categorie' => $categorie,
            'recettes' => $effective(Lignes::RECETTES, 'recettes'),
            'depenses' => $effective(Lignes::DEPENSES, 'depenses'),
            // Saisie propre au compte : null = suit la catégorie.
            'ligne_recettes_particuliere' => $texte($l['ligne_recettes']),
            'ligne_depenses_particuliere' => $texte($l['ligne_depenses']),
            'motif_hors_srot' => $texte($l['motif_hors_srot']),
            'suivi_ailleurs' => self::suiviAilleurs($compte, (bool) $l['inclut_sous_comptes'], $ailleurs),
            'actif' => (bool) $l['actif'],
        ];
    }

    /**
     * Ligne d'un sens. Sans code : « Hors SROT », avec son motif.
     *
     * @return array{code: ?string, libelle: string, motif: ?string, exception: bool}
     */
    private static function ligne(string $sens, ?string $code, ?string $motif, bool $exception = false): array
    {
        return [
            'code' => $code,
            'libelle' => $code !== null ? (Lignes::libelles($sens)[$code] ?? '') : 'Hors SROT',
            'motif' => $code === null ? $motif : null,
            'exception' => $exception,
        ];
    }

    /**
     * Noms des autres référentiels qui suivent un compte.
     *
     * @param list<array{motif: string, referentiel: string}> $ailleurs {@see self::autresReferentiels()}
     *
     * @return list<string>
     */
    public static function suiviAilleurs(string $compte, bool $inclutSousComptes, array $ailleurs): array
    {
        $noms = [];
        foreach ($ailleurs as $a) {
            $prefixe = rtrim($a['motif'], '%');
            $couvre = str_ends_with($a['motif'], '%') ? str_starts_with($compte, $prefixe) : $compte === $a['motif'];
            if ($couvre || ($inclutSousComptes && str_starts_with($prefixe, $compte))) {
                $noms[$a['referentiel']] = true;
            }
        }

        return array_keys($noms);
    }
}
