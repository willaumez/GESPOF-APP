<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeCompteDouanier;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use Doctrine\DBAL\Connection;

/**
 * Référentiel des recettes douanes : types de comptes (sof_type_compte_douane) et comptes
 * (sof_compte_extraction, famille DOUANE, colonne `type` = code du type).
 *
 * Liste paginée (recherche sans accents, filtres, tri en liste blanche) pour l'écran, et lecture
 * des comptes actifs pour les extractions, le traitement du mois et le rapprochement.
 *
 * @phpstan-type Criteres array{
 *   q?: ?string,
 *   page?: int,
 *   par_page?: ?int,
 *   tri?: ?string,
 *   ordre?: string,
 *   type?: ?string,
 *   nature?: ?string,
 *   statut?: string,
 *   cle?: ?string
 * }
 * @phpstan-type CompteActif array{
 *   compte: string,
 *   libelle: string,
 *   type: string,
 *   type_libelle: string,
 *   libelle_total: string,
 *   nature: string,
 *   bancaire_seulement: bool,
 *   ligne_srot: ?string
 * }
 */
final class ReferentielDouaneRepository
{
    public const RESSOURCES = ['types', 'comptes'];

    /** Clés de tri acceptées par ressource → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'types' => [
            'code' => 't.code',
            'libelle' => 't.libelle',
            'nature' => 't.nature',
            'bancaire' => 't.bancaire_seulement',
            'ligne_srot' => 't.ligne_srot_code',
            'nb_comptes' => 'nb_comptes',
            'ordre' => 't.ordre',
            'statut' => 't.actif',
        ],
        'comptes' => [
            'compte' => 'c.compte',
            'libelle' => 'c.libelle',
            'type' => 't.ordre',
            'nature' => 't.nature',
            'bancaire' => 'c.bancaire_seulement',
            'ordre' => 'c.ordre',
            'statut' => 'c.actif',
        ],
    ];

    /** Tri par défaut : ordre des blocs du RD Model, puis ordre dans le bloc. */
    private const TRIS_DEFAUT = [
        'types' => ['t.ordre ASC', 't.code ASC'],
        'comptes' => ['t.ordre ASC NULLS LAST', 'c.ordre ASC', 'c.compte ASC'],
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
     * Une ligne : code du type, numéro du compte.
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
     *   types: list<array{code: string, libelle: string, nature: string, bancaire_seulement: bool, actif: bool}>,
     *   natures: list<array{code: string, libelle: string}>,
     *   lignes_srot: list<array{code: string, libelle: string}>
     * }
     */
    public function options(): array
    {
        $types = array_map(
            static fn (array $l): array => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'nature' => (string) $l['nature'],
                'bancaire_seulement' => (bool) $l['bancaire_seulement'],
                'actif' => (bool) $l['actif'],
            ],
            $this->connexion->fetchAllAssociative(
                'SELECT code, libelle, nature, bancaire_seulement, actif FROM sof_type_compte_douane ORDER BY ordre, code',
            ),
        );

        $natures = [];
        foreach (TypeCompteDouanier::NATURES as $code => $libelle) {
            $natures[] = ['code' => $code, 'libelle' => $libelle];
        }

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

        return ['types' => $types, 'natures' => $natures, 'lignes_srot' => $lignesSrot];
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
     * Comptes d'un type, tous statuts confondus.
     *
     * @return array{total: int, inactifs: int}
     */
    public function comptesDuType(string $code): array
    {
        $ligne = $this->connexion->fetchAssociative(
            'SELECT count(*) AS total, count(*) FILTER (WHERE actif = false) AS inactifs
             FROM sof_compte_extraction WHERE famille = :famille AND type = :type',
            ['famille' => FamilleCompteExtraction::DOUANE->value, 'type' => $code],
        );

        return ['total' => (int) ($ligne['total'] ?? 0), 'inactifs' => (int) ($ligne['inactifs'] ?? 0)];
    }

    /**
     * Ce qui a déjà été enregistré sur un compte : opérations importées ou traitées, lignes de
     * rapprochement renseignées, valeurs du RD Model (montants mensuels, fléchage, saisie RUSID).
     *
     * @return array{operations: int, rapprochements: int, valeurs: int}
     */
    public function usagesCompte(string $compte): array
    {
        $operations = (int) $this->connexion->fetchOne(
            'SELECT (SELECT count(*) FROM sof_ig_operation WHERE c_it = :compte)
                  + (SELECT count(*) FROM sof_douane_operation WHERE compte = :compte)',
            ['compte' => $compte],
        );

        // Une ligne créée à l'affichage (tout à zéro, sans commentaire ni validation) ne compte pas.
        $rapprochements = (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_rapprochement
             WHERE domaine = 'DOUANE' AND cle = :compte
               AND (montant_domf <> 0 OR montant_externe <> 0 OR commentaire IS NOT NULL OR valide_le IS NOT NULL)",
            ['compte' => $compte],
        );

        $valeurs = (int) $this->connexion->fetchOne(
            'SELECT (SELECT count(*) FROM sof_montant_mensuel WHERE rubrique_code = :compte AND montant <> 0)
                  + (SELECT count(*) FROM sof_ligne_flechee WHERE rubrique_code = :compte)
                  + (SELECT count(*) FROM sof_montant_saisi_compte WHERE compte = :compte AND montant <> 0)',
            ['compte' => $compte],
        );

        return ['operations' => $operations, 'rapprochements' => $rapprochements, 'valeurs' => $valeurs];
    }

    /**
     * Comptes extraits : actifs, d'un type actif, dans l'ordre du RD Model (blocs puis comptes).
     *
     * @return list<CompteActif>
     */
    public function comptesActifs(): array
    {
        return array_map(
            static fn (array $l): array => [
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'type' => (string) $l['type'],
                'type_libelle' => (string) $l['type_libelle'],
                'libelle_total' => (string) $l['libelle_total'],
                'nature' => (string) $l['nature'],
                'bancaire_seulement' => (bool) $l['bancaire_seulement'],
                'ligne_srot' => $l['ligne_srot_code'] !== null ? (string) $l['ligne_srot_code'] : null,
            ],
            $this->connexion->fetchAllAssociative(
                'SELECT c.compte, c.libelle, c.type, c.bancaire_seulement,
                        t.libelle AS type_libelle, t.libelle_total, t.nature, t.ligne_srot_code
                 FROM sof_compte_extraction c
                 JOIN sof_type_compte_douane t ON t.code = c.type
                 WHERE c.famille = :famille AND c.actif = true AND t.actif = true
                 ORDER BY t.ordre, t.code, c.ordre, c.compte',
                ['famille' => FamilleCompteExtraction::DOUANE->value],
            ),
        );
    }

    /**
     * Types actifs dans l'ordre des blocs du RD Model.
     *
     * @return list<array{code: string, libelle: string, libelle_total: string, nature: string, ligne_srot: ?string, prefixe_controle: ?string}>
     */
    public function typesActifs(): array
    {
        return array_map(
            static fn (array $l): array => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'libelle_total' => (string) $l['libelle_total'],
                'nature' => (string) $l['nature'],
                'ligne_srot' => $l['ligne_srot_code'] !== null ? (string) $l['ligne_srot_code'] : null,
                'prefixe_controle' => $l['prefixe_controle'] !== null ? (string) $l['prefixe_controle'] : null,
            ],
            $this->connexion->fetchAllAssociative(
                'SELECT code, libelle, libelle_total, nature, ligne_srot_code, prefixe_controle
                 FROM sof_type_compte_douane WHERE actif = true ORDER BY ordre, code',
            ),
        );
    }

    /**
     * Tout le référentiel, actif ou non, pour l'état RD Model : un montant retenu sur un compte
     * désactivé depuis l'extraction reste porté sur son bloc.
     *
     * @return array{
     *   types: array<string, array{code: string, libelle: string, libelle_total: string, nature: string, ligne_srot: ?string, ligne_srot_libelle: ?string, ordre: int, actif: bool}>,
     *   comptes: array<string, array{compte: string, libelle: string, type: ?string, ordre: int, actif: bool}>
     * }
     */
    public function referentielComplet(): array
    {
        $types = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT t.code, t.libelle, t.libelle_total, t.nature, t.ligne_srot_code, r.libelle AS ligne_srot_libelle, t.ordre, t.actif
             FROM sof_type_compte_douane t LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code
             ORDER BY t.ordre, t.code',
        ) as $l) {
            $types[(string) $l['code']] = [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'libelle_total' => (string) $l['libelle_total'],
                'nature' => (string) $l['nature'],
                'ligne_srot' => $l['ligne_srot_code'] !== null ? (string) $l['ligne_srot_code'] : null,
                'ligne_srot_libelle' => $l['ligne_srot_code'] !== null ? self::libelleRubrique($l['ligne_srot_libelle']) : null,
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ];
        }
        $comptes = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT compte, libelle, type, ordre, actif FROM sof_compte_extraction
             WHERE famille = :famille ORDER BY ordre, compte',
            ['famille' => FamilleCompteExtraction::DOUANE->value],
        ) as $l) {
            $comptes[(string) $l['compte']] = [
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'type' => $l['type'] !== null && $l['type'] !== '' ? (string) $l['type'] : null,
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ];
        }

        return ['types' => $types, 'comptes' => $comptes];
    }

    /**
     * Numéros de tous les comptes du référentiel, actifs ou non : un compte désactivé est connu,
     * il n'est pas signalé comme « non référencé ».
     *
     * @return list<string>
     */
    public function comptesReferences(): array
    {
        return array_map('strval', $this->connexion->fetchFirstColumn(
            'SELECT compte FROM sof_compte_extraction WHERE famille = :famille ORDER BY compte',
            ['famille' => FamilleCompteExtraction::DOUANE->value],
        ));
    }

    public function compteExiste(string $compte): bool
    {
        return (bool) $this->connexion->fetchOne(
            'SELECT 1 FROM sof_compte_extraction WHERE famille = :famille AND compte = :compte',
            ['famille' => FamilleCompteExtraction::DOUANE->value, 'compte' => $compte],
        );
    }

    public function ordreSuivantType(): int
    {
        return 1 + (int) $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_type_compte_douane');
    }

    /** Ordre suivant dans le bloc du type. */
    public function ordreSuivantCompte(string $type): int
    {
        return 1 + (int) $this->connexion->fetchOne(
            'SELECT coalesce(max(ordre), 0) FROM sof_compte_extraction WHERE famille = :famille AND type = :type',
            ['famille' => FamilleCompteExtraction::DOUANE->value, 'type' => $type],
        );
    }

    /**
     * @param Criteres $criteres
     *
     * @return array{select: string, from: string, where: list<string>, params: array<string, mixed>}
     */
    private function requete(string $ressource, array $criteres): array
    {
        $statut = $criteres['statut'] ?? 'actifs';
        $params = ['famille' => FamilleCompteExtraction::DOUANE->value];
        $where = ['1 = 1'];
        $cle = $criteres['cle'] ?? null;

        switch ($ressource) {
            case 'types':
                $select = 't.code, t.libelle, t.libelle_total, t.nature, t.bancaire_seulement, t.prefixe_controle,
                     t.ordre, t.actif, t.ligne_srot_code, r.libelle AS ligne_srot_libelle,
                     (SELECT count(*) FROM sof_compte_extraction c
                       WHERE c.famille = :famille AND c.type = t.code AND c.actif = true) AS nb_comptes';
                $from = 'sof_type_compte_douane t LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code';
                $this->filtreStatut($where, 't.actif', $statut);
                if (($criteres['nature'] ?? null) !== null) {
                    $where[] = 't.nature = :nature';
                    $params['nature'] = $criteres['nature'];
                }
                $this->filtreRecherche($where, $params, $criteres, [
                    't.code', 't.libelle', 't.libelle_total', 't.ligne_srot_code', 'r.libelle',
                ]);
                if ($cle !== null) {
                    $where[] = 't.code = :cle';
                    $params['cle'] = $cle;
                }
                break;

            case 'comptes':
                $select = 'c.id, c.compte, c.libelle, c.bancaire_seulement, c.ordre, c.actif,
                     c.type AS type_code, t.libelle AS type_libelle, t.libelle_total AS type_libelle_total,
                     t.ordre AS type_ordre, t.nature, t.actif AS type_actif, t.ligne_srot_code,
                     r.libelle AS ligne_srot_libelle';
                $from = 'sof_compte_extraction c
                    LEFT JOIN sof_type_compte_douane t ON t.code = c.type
                    LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code';
                $where[] = 'c.famille = :famille';
                $this->filtreStatut($where, 'c.actif', $statut);
                if (($criteres['type'] ?? null) !== null) {
                    $where[] = 'c.type = :type';
                    $params['type'] = $criteres['type'];
                }
                if (($criteres['nature'] ?? null) !== null) {
                    $where[] = 't.nature = :nature';
                    $params['nature'] = $criteres['nature'];
                }
                $this->filtreRecherche($where, $params, $criteres, ['c.compte', 'c.libelle', 't.libelle']);
                if ($cle !== null) {
                    $where[] = 'c.compte = :cle';
                    $params['cle'] = $cle;
                }
                break;

            default:
                throw new \InvalidArgumentException(sprintf('Ressource inconnue : %s', $ressource));
        }

        return ['select' => $select, 'from' => $from, 'where' => $where, 'params' => $params];
    }

    /**
     * @param list<string> $where
     */
    private function filtreStatut(array &$where, string $colonne, string $statut): void
    {
        if ($statut === 'actifs') {
            $where[] = $colonne.' = true';
        } elseif ($statut === 'inactifs') {
            $where[] = $colonne.' = false';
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
        $nature = isset($l['nature'])
            ? ['code' => (string) $l['nature'], 'libelle' => TypeCompteDouanier::NATURES[(string) $l['nature']] ?? (string) $l['nature']]
            : null;

        return match ($ressource) {
            'types' => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'libelle_total' => (string) $l['libelle_total'],
                'nature' => $nature,
                'bancaire_seulement' => (bool) $l['bancaire_seulement'],
                'ligne_srot' => $ligneSrot,
                'prefixe_controle' => $l['prefixe_controle'] !== null ? (string) $l['prefixe_controle'] : null,
                'nb_comptes' => (int) $l['nb_comptes'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            'comptes' => [
                'id' => (int) $l['id'],
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'type' => $l['type_code'] !== null && $l['type_code'] !== ''
                    ? [
                        'code' => (string) $l['type_code'],
                        'libelle' => (string) ($l['type_libelle'] ?? $l['type_code']),
                        'libelle_total' => (string) ($l['type_libelle_total'] ?? ''),
                        'ordre' => (int) ($l['type_ordre'] ?? 0),
                        'actif' => (bool) ($l['type_actif'] ?? false),
                    ]
                    : null,
                'nature' => $nature,
                'ligne_srot' => $ligneSrot,
                'bancaire_seulement' => (bool) $l['bancaire_seulement'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            default => $l,
        };
    }

    /** Libellé de rubrique sans le point de niveau de la nomenclature (« . A. DOUANES »). */
    private static function libelleRubrique(mixed $libelle): string
    {
        return ltrim(trim((string) $libelle), '. ');
    }
}
