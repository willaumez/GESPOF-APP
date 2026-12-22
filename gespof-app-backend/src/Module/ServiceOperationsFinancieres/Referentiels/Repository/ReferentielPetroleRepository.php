<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use Doctrine\DBAL\Connection;

/**
 * Lecture du référentiel des recettes pétrolières (4 ressources) : recherche sans accents,
 * filtres, tri en liste blanche et pagination, en une requête de comptage et une de lecture.
 *
 * @phpstan-type Criteres array{
 *   q?: ?string,
 *   page?: int,
 *   par_page?: ?int,
 *   tri?: ?string,
 *   ordre?: string,
 *   type?: ?string,
 *   role?: ?string,
 *   statut?: string,
 *   valide_au?: ?string,
 *   liste_tva?: ?bool,
 *   societe?: ?string,
 *   cle?: string|int|null
 * }
 */
final class ReferentielPetroleRepository
{
    public const RESSOURCES = ['types', 'comptes', 'societes', 'societes-types'];

    /** Clés de tri acceptées par ressource → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'types' => [
            'code' => 't.code',
            'libelle' => 't.libelle',
            'ligne_srot' => 't.ligne_srot_code',
            'nb_comptes' => 'nb_comptes',
            'nb_societes' => 'nb_societes',
            'ordre' => 't.ordre',
            'statut' => 't.actif',
        ],
        'comptes' => [
            'compte' => 'c.compte',
            'nature' => "lpad(coalesce(c.nature, ''), 6, '0')",
            'fichier' => 'c.fichier',
            'libelle' => 'c.libelle',
            'ligne_srot' => 't.ligne_srot_code',
            'type' => 't.ordre',
            'valide_du' => 'c.valide_du',
            'valide_au' => 'c.valide_au',
            'statut' => 'en_vigueur',
        ],
        'societes' => [
            'matricule' => "lpad(s.matricule, 16, '0')",
            'nif' => 's.champ_nif',
            'nom' => 's.nom',
            'principale' => 'p.nom',
            'nb_types' => 'nb_types',
            'liste_tva' => 's.liste_tva',
            'statut' => 's.actif',
        ],
        'societes-types' => [
            'type' => 't.ordre',
            'nif' => "lpad(s.matricule, 16, '0')",
            'societe' => 's.nom',
            'ordre' => 'st.ordre',
            'valide_du' => 'st.valide_du',
            'valide_au' => 'st.valide_au',
            'statut' => 'en_vigueur',
        ],
    ];

    /** Tri par défaut : ordre du type, puis compte, puis nature (ou équivalent). */
    private const TRIS_DEFAUT = [
        'types' => ['t.ordre ASC', 't.code ASC'],
        // TRANSFERT (comptes de transfert) en tête : à qualifier, distinct des blocs RD Model.
        'comptes' => [
            "CASE WHEN t.code = 'TRANSFERT' THEN 0 ELSE 1 END ASC",
            't.ordre ASC NULLS LAST',
            'c.compte ASC',
            "lpad(coalesce(c.nature, ''), 6, '0') ASC",
        ],
        'societes' => ['s.nom ASC', "lpad(s.matricule, 16, '0') ASC"],
        'societes-types' => ['t.ordre ASC', 'st.ordre ASC', "lpad(s.matricule, 16, '0') ASC"],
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
     * @param Criteres $criteres
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int}
     */
    public function paginer(string $ressource, array $criteres): array
    {
        $requete = $this->requete($ressource, $criteres);
        $where = implode(' AND ', $requete['where']);

        $total = (int) $this->connexion->fetchOne(
            sprintf('SELECT COUNT(*) FROM %s WHERE %s', $requete['from'], $where),
            $requete['params'],
        );

        $parPage = $criteres['par_page'] ?? null;
        $page = max(1, (int) ($criteres['page'] ?? 1));
        $sql = sprintf(
            'SELECT %s FROM %s WHERE %s ORDER BY %s',
            $requete['select'],
            $requete['from'],
            $where,
            implode(', ', $this->ordreSql($ressource, $criteres)),
        );
        if ($parPage !== null) {
            $pages = max(1, (int) ceil($total / $parPage));
            $page = min($page, $pages);
            $sql .= sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage);
        }

        $items = array_map(
            fn (array $ligne): array => $this->formater($ressource, $ligne),
            $this->connexion->fetchAllAssociative($sql, $requete['params']),
        );

        return ['items' => $items, 'total' => $total, 'page' => $page];
    }

    /**
     * Une ligne (id pour comptes et sociétés par type, code pour les types, matricule pour les sociétés).
     *
     * @return array<string, mixed>|null
     */
    public function trouver(string $ressource, string $cle): ?array
    {
        $resultat = $this->paginer($ressource, ['cle' => $cle, 'statut' => 'tous', 'par_page' => 1]);

        return $resultat['items'][0] ?? null;
    }

    /**
     * Listes des formulaires et des filtres.
     *
     * @return array{
     *   types: list<array{code: string, libelle: string, actif: bool, ligne_srot: ?array{code: string, libelle: string}}>,
     *   lignes_srot: list<array{code: string, libelle: string}>,
     *   societes: list<array{matricule: string, nom: string, nif: ?string, actif: bool}>
     * }
     */
    public function options(): array
    {
        $types = array_map(
            static fn (array $l): array => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'actif' => (bool) $l['actif'],
                'ligne_srot' => $l['ligne_srot_code'] !== null
                    ? ['code' => (string) $l['ligne_srot_code'], 'libelle' => self::libelleRubrique($l['ligne_srot_libelle'])]
                    : null,
            ],
            $this->connexion->fetchAllAssociative(
                'SELECT t.code, t.libelle, t.actif, t.ligne_srot_code, r.libelle AS ligne_srot_libelle
                 FROM sof_type_recette_petroliere t
                 LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code
                 ORDER BY t.ordre, t.code',
            ),
        );

        // Feuilles actives de la Nomenclature SROT recettes.
        $lignesSrot = array_map(
            static fn (array $l): array => [
                'code' => (string) $l['code'],
                'libelle' => self::libelleRubrique($l['libelle']),
            ],
            $this->connexion->fetchAllAssociative(
                'SELECT r.code, r.libelle FROM sof_rubrique_recette r
                 WHERE r.actif = true
                   AND NOT EXISTS (SELECT 1 FROM sof_rubrique_recette e WHERE e.parent_code = r.code)
                 ORDER BY r.ordre, r.code',
            ),
        );

        $societes = array_map(
            static fn (array $l): array => [
                'matricule' => (string) $l['matricule'],
                'nom' => (string) $l['nom'],
                'nif' => $l['champ_nif'] !== null ? (string) $l['champ_nif'] : null,
                'actif' => (bool) $l['actif'],
            ],
            $this->connexion->fetchAllAssociative(
                "SELECT matricule, nom, champ_nif, actif FROM sof_societe_petroliere ORDER BY nom, lpad(matricule, 16, '0')",
            ),
        );

        return ['types' => $types, 'lignes_srot' => $lignesSrot, 'societes' => $societes];
    }

    public function ligneSrotEstFeuilleActive(string $code): bool
    {
        return (bool) $this->connexion->fetchOne(
            'SELECT 1 FROM sof_rubrique_recette r WHERE r.code = :code AND r.actif = true
               AND NOT EXISTS (SELECT 1 FROM sof_rubrique_recette e WHERE e.parent_code = r.code)',
            ['code' => $code],
        );
    }

    /**
     * Couples compte × nature PETROLE identiques (nature vide = toutes), hors une ligne.
     *
     * @return list<array{id: int, valide_du: ?string, valide_au: ?string}>
     */
    public function comptesMemeCouple(string $compte, ?string $nature, ?int $horsId): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT id, valide_du, valide_au FROM sof_compte_extraction
             WHERE famille = :famille AND compte = :compte
               AND coalesce(nature, '') = :nature AND (:hors::int IS NULL OR id <> :hors::int)",
            [
                'famille' => FamilleCompteExtraction::PETROLE->value,
                'compte' => $compte,
                'nature' => $nature ?? '',
                'hors' => $horsId,
            ],
        );

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'valide_du' => $l['valide_du'] !== null ? (string) $l['valide_du'] : null,
            'valide_au' => $l['valide_au'] !== null ? (string) $l['valide_au'] : null,
        ], $lignes);
    }

    /**
     * Lignes du même couple type × société, hors une ligne.
     *
     * @return list<array{id: int, valide_du: ?string, valide_au: ?string}>
     */
    public function societesTypesMemeCouple(string $type, string $matricule, ?int $horsId): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT id, valide_du, valide_au FROM sof_societe_type_petrole
             WHERE type_code = :type AND societe_matricule = :matricule AND (:hors::int IS NULL OR id <> :hors::int)',
            ['type' => $type, 'matricule' => $matricule, 'hors' => $horsId],
        );

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'valide_du' => $l['valide_du'] !== null ? (string) $l['valide_du'] : null,
            'valide_au' => $l['valide_au'] !== null ? (string) $l['valide_au'] : null,
        ], $lignes);
    }

    public function ordreSuivantCompte(): int
    {
        return 1 + (int) $this->connexion->fetchOne(
            'SELECT coalesce(max(ordre), 0) FROM sof_compte_extraction WHERE famille = :famille',
            ['famille' => FamilleCompteExtraction::PETROLE->value],
        );
    }

    public function ordreSuivantSocieteType(string $type): int
    {
        return 1 + (int) $this->connexion->fetchOne(
            'SELECT coalesce(max(ordre), 0) FROM sof_societe_type_petrole WHERE type_code = :type',
            ['type' => $type],
        );
    }

    public function ordreSuivantType(): int
    {
        return 1 + (int) $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_type_recette_petroliere');
    }

    /**
     * @param Criteres $criteres
     *
     * @return array{select: string, from: string, where: list<string>, params: array<string, mixed>}
     */
    private function requete(string $ressource, array $criteres): array
    {
        $statut = $criteres['statut'] ?? 'actifs';
        $dateReference = $criteres['valide_au'] ?? null;
        $params = [];
        $where = ['1 = 1'];
        $cle = $criteres['cle'] ?? null;

        switch ($ressource) {
            case 'types':
                $select = sprintf(
                    't.code, t.libelle, t.ordre, t.actif, t.ligne_srot_code, r.libelle AS ligne_srot_libelle,
                     (SELECT coalesce(json_agg(b.code ORDER BY b.code), \'[]\') FROM sof_code_beac b
                       WHERE b.type_recette_code = t.code) AS codes_beac,
                     (SELECT count(*) FROM sof_compte_extraction c
                       WHERE c.type_recette_code = t.code AND c.famille = :famille AND %s) AS nb_comptes,
                     (SELECT count(*) FROM sof_societe_type_petrole st
                       WHERE st.type_code = t.code AND %s) AS nb_societes',
                    self::compteEnVigueur('c', 'CURRENT_DATE'),
                    self::periodeEnVigueur('st', 'CURRENT_DATE'),
                );
                $from = 'sof_type_recette_petroliere t LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code';
                $params['famille'] = FamilleCompteExtraction::PETROLE->value;
                $this->filtreStatutDrapeau($where, 't.actif', $statut);
                $this->filtreRecherche($where, $params, $criteres, [
                    't.code', 't.libelle', 't.ligne_srot_code', 'r.libelle',
                    "(SELECT string_agg(b.code, ' ') FROM sof_code_beac b WHERE b.type_recette_code = t.code)",
                ]);
                if ($cle !== null) {
                    $where[] = 't.code = :cle';
                    $params['cle'] = (string) $cle;
                }
                break;

            case 'comptes':
                $select = sprintf(
                    'c.id, c.compte, c.nature, c.fichier, c.libelle, c.valide_du, c.valide_au,
                     t.code AS type_code, t.libelle AS type_libelle, t.ordre AS type_ordre,
                     t.ligne_srot_code, r.libelle AS ligne_srot_libelle,
                     (%s) AS en_vigueur',
                    self::compteEnVigueur('c', 'CURRENT_DATE'),
                );
                $from = 'sof_compte_extraction c
                    LEFT JOIN sof_type_recette_petroliere t ON t.code = c.type_recette_code
                    LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code';
                $where[] = 'c.famille = :famille';
                $params['famille'] = FamilleCompteExtraction::PETROLE->value;
                $this->filtreStatutPeriode($where, $params, self::compteEnVigueur('c', ':date_reference::date'), $statut, $dateReference);
                if (($criteres['type'] ?? null) !== null) {
                    $where[] = 'c.type_recette_code = :type';
                    $params['type'] = $criteres['type'];
                }
                // Rôle : comptes de transfert (type TRANSFERT) vs comptes de recettes (les autres).
                if (($criteres['role'] ?? null) === 'transfert') {
                    $where[] = 'c.type_recette_code = :role_transfert';
                    $params['role_transfert'] = ComptesPetroleReferentiel::TYPE_TRANSFERT;
                } elseif (($criteres['role'] ?? null) === 'recette') {
                    $where[] = '(c.type_recette_code IS NULL OR c.type_recette_code <> :role_transfert)';
                    $params['role_transfert'] = ComptesPetroleReferentiel::TYPE_TRANSFERT;
                }
                $this->filtreRecherche($where, $params, $criteres, [
                    'c.compte', 'c.nature', 'c.fichier', 'c.libelle', 't.code', 't.libelle',
                ]);
                if ($cle !== null) {
                    $where[] = 'c.id = :cle';
                    $params['cle'] = (int) $cle;
                }
                break;

            case 'societes':
                $select = sprintf(
                    's.matricule, s.champ_nif, s.nom, s.liste_tva, s.actif,
                     s.societe_principale_matricule, p.nom AS principale_nom,
                     (SELECT coalesce(json_agg(json_build_object(\'code\', x.code, \'libelle\', x.libelle) ORDER BY x.ordre), \'[]\')
                        FROM (SELECT DISTINCT t.code, t.libelle, t.ordre FROM sof_societe_type_petrole st
                              JOIN sof_type_recette_petroliere t ON t.code = st.type_code
                              WHERE st.societe_matricule = s.matricule AND %1$s) x) AS types_payes,
                     (SELECT count(DISTINCT st.type_code) FROM sof_societe_type_petrole st
                       WHERE st.societe_matricule = s.matricule AND %1$s) AS nb_types',
                    self::periodeEnVigueur('st', 'CURRENT_DATE'),
                );
                $from = 'sof_societe_petroliere s LEFT JOIN sof_societe_petroliere p ON p.matricule = s.societe_principale_matricule';
                $this->filtreStatutDrapeau($where, 's.actif', $statut);
                if (($criteres['liste_tva'] ?? null) !== null) {
                    $where[] = $criteres['liste_tva'] ? 's.liste_tva = true' : 's.liste_tva = false';
                }
                if (($criteres['type'] ?? null) !== null) {
                    $where[] = sprintf(
                        'EXISTS (SELECT 1 FROM sof_societe_type_petrole st WHERE st.societe_matricule = s.matricule AND st.type_code = :type AND %s)',
                        self::periodeEnVigueur('st', 'CURRENT_DATE'),
                    );
                    $params['type'] = $criteres['type'];
                }
                $this->filtreRecherche($where, $params, $criteres, ['s.matricule', 's.champ_nif', 's.nom', 'p.nom']);
                if ($cle !== null) {
                    $where[] = 's.matricule = :cle';
                    $params['cle'] = (string) $cle;
                }
                break;

            case 'societes-types':
                $select = sprintf(
                    'st.id, st.ordre, st.valide_du, st.valide_au,
                     t.code AS type_code, t.libelle AS type_libelle, t.ordre AS type_ordre,
                     s.matricule, s.champ_nif, s.nom, (%s) AS en_vigueur',
                    self::periodeEnVigueur('st', 'CURRENT_DATE'),
                );
                $from = 'sof_societe_type_petrole st
                    JOIN sof_type_recette_petroliere t ON t.code = st.type_code
                    JOIN sof_societe_petroliere s ON s.matricule = st.societe_matricule';
                $this->filtreStatutPeriode($where, $params, self::periodeEnVigueur('st', ':date_reference::date'), $statut, $dateReference);
                if (($criteres['type'] ?? null) !== null) {
                    $where[] = 'st.type_code = :type';
                    $params['type'] = $criteres['type'];
                }
                if (($criteres['societe'] ?? null) !== null) {
                    $where[] = 'st.societe_matricule = :societe';
                    $params['societe'] = $criteres['societe'];
                }
                $this->filtreRecherche($where, $params, $criteres, [
                    't.code', 't.libelle', 's.matricule', 's.champ_nif', 's.nom',
                ]);
                if ($cle !== null) {
                    $where[] = 'st.id = :cle';
                    $params['cle'] = (int) $cle;
                }
                break;

            default:
                throw new \InvalidArgumentException(sprintf('Ressource inconnue : %s', $ressource));
        }

        return ['select' => $select, 'from' => $from, 'where' => $where, 'params' => $params];
    }

    /**
     * Compte en vigueur à une date : dans sa période de validité, et actif
     * (un compte inactif reste lu pour les dates de sa période s'il a une fin de validité).
     */
    private static function compteEnVigueur(string $alias, string $date): string
    {
        return sprintf(
            '(%1$s.actif = true OR %1$s.valide_au IS NOT NULL) AND %2$s',
            $alias,
            self::periodeEnVigueur($alias, $date),
        );
    }

    private static function periodeEnVigueur(string $alias, string $date): string
    {
        return sprintf(
            '(%1$s.valide_du IS NULL OR %1$s.valide_du <= %2$s) AND (%1$s.valide_au IS NULL OR %1$s.valide_au >= %2$s)',
            $alias,
            $date,
        );
    }

    /**
     * @param list<string> $where
     */
    private function filtreStatutDrapeau(array &$where, string $colonne, string $statut): void
    {
        if ($statut === 'actifs') {
            $where[] = $colonne.' = true';
        } elseif ($statut === 'inactifs') {
            $where[] = $colonne.' = false';
        }
    }

    /**
     * Statut évalué à la date de référence (« valide au » du filtre, sinon aujourd'hui).
     *
     * @param list<string>         $where
     * @param array<string, mixed> $params
     */
    private function filtreStatutPeriode(array &$where, array &$params, string $enVigueur, string $statut, ?string $dateReference): void
    {
        if ($statut === 'tous' && $dateReference === null) {
            return;
        }
        $params['date_reference'] = $dateReference ?? (new \DateTimeImmutable('today'))->format('Y-m-d');
        if ($statut === 'inactifs') {
            $where[] = sprintf('NOT (%s)', $enVigueur);
        } elseif ($statut === 'actifs' || $dateReference !== null) {
            $where[] = sprintf('(%s)', $enVigueur);
        }
    }

    /**
     * Recherche insensible à la casse et aux accents sur les colonnes de l'onglet.
     *
     * @param list<string>         $where
     * @param array<string, mixed> $params
     * @param array<string, mixed> $criteres
     * @param list<string>         $colonnes
     */
    private function filtreRecherche(array &$where, array &$params, array $criteres, array $colonnes): void
    {
        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q === '') {
            return;
        }
        $where[] = sprintf(
            "unaccent(lower(concat_ws(' ', %s))) LIKE unaccent(lower(:q)) ESCAPE '\\'",
            implode(', ', $colonnes),
        );
        $params['q'] = '%'.addcslashes($q, '%_\\').'%';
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
        $sens = ($criteres['ordre'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';

        return [self::TRIS[$ressource][$tri].' '.$sens.' NULLS LAST', ...$defaut];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private function formater(string $ressource, array $l): array
    {
        $ligneSrot = isset($l['ligne_srot_code'])
            ? ['code' => (string) $l['ligne_srot_code'], 'libelle' => self::libelleRubrique($l['ligne_srot_libelle'] ?? null)]
            : null;

        return match ($ressource) {
            'types' => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'ligne_srot' => $ligneSrot,
                'codes_beac' => self::json($l['codes_beac']),
                'nb_comptes' => (int) $l['nb_comptes'],
                'nb_societes' => (int) $l['nb_societes'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            'comptes' => [
                'id' => (int) $l['id'],
                'compte' => (string) $l['compte'],
                'nature' => $l['nature'] !== null && $l['nature'] !== '' ? (string) $l['nature'] : null,
                'fichier' => $l['fichier'] !== null && $l['fichier'] !== '' ? (string) $l['fichier'] : null,
                'libelle' => (string) $l['libelle'],
                'ligne_srot' => $ligneSrot,
                'type' => $l['type_code'] !== null
                    ? ['code' => (string) $l['type_code'], 'libelle' => (string) $l['type_libelle'], 'ordre' => (int) $l['type_ordre']]
                    : null,
                'valide_du' => $l['valide_du'] !== null ? (string) $l['valide_du'] : null,
                'valide_au' => $l['valide_au'] !== null ? (string) $l['valide_au'] : null,
                'actif' => (bool) $l['en_vigueur'],
            ],
            'societes' => [
                'matricule' => (string) $l['matricule'],
                'nif' => $l['champ_nif'] !== null ? (string) $l['champ_nif'] : null,
                'nom' => (string) $l['nom'],
                'societe_principale' => $l['societe_principale_matricule'] !== null
                    ? ['matricule' => (string) $l['societe_principale_matricule'], 'nom' => (string) $l['principale_nom']]
                    : null,
                'types_payes' => self::json($l['types_payes']),
                'nb_types' => (int) $l['nb_types'],
                'liste_tva' => (bool) $l['liste_tva'],
                'actif' => (bool) $l['actif'],
            ],
            'societes-types' => [
                'id' => (int) $l['id'],
                'type' => ['code' => (string) $l['type_code'], 'libelle' => (string) $l['type_libelle'], 'ordre' => (int) $l['type_ordre']],
                'societe' => [
                    'matricule' => (string) $l['matricule'],
                    'nif' => $l['champ_nif'] !== null ? (string) $l['champ_nif'] : null,
                    'nom' => (string) $l['nom'],
                ],
                'ordre' => (int) $l['ordre'],
                'valide_du' => $l['valide_du'] !== null ? (string) $l['valide_du'] : null,
                'valide_au' => $l['valide_au'] !== null ? (string) $l['valide_au'] : null,
                'actif' => (bool) $l['en_vigueur'],
            ],
            default => $l,
        };
    }

    /**
     * @return list<mixed>
     */
    private static function json(mixed $valeur): array
    {
        if (!is_string($valeur) || $valeur === '') {
            return [];
        }
        $decode = json_decode($valeur, true);

        return is_array($decode) ? array_values($decode) : [];
    }

    /** Libellé de rubrique sans le point de niveau de la nomenclature (« . I.S. PETROLE »). */
    private static function libelleRubrique(mixed $libelle): string
    {
        return ltrim(trim((string) $libelle), '. ');
    }
}
