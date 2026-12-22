<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteTva;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreTva;
use Doctrine\DBAL\Connection;

/**
 * Référentiel des remboursements de TVA (tables sof_tva_compte et sof_tva_parametre) : liste paginée
 * de l'écran (recherche sans accents, filtres, tri en liste blanche) et lecture pour la chaîne.
 *
 * Table et nature vides en base = « sans nature » ; null dans les lectures.
 */
final class ReferentielTvaRepository
{
    /** Clés de tri acceptées → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'compte' => 'c.compte', 'table' => 'c.table_nature', 'nature' => "NULLIF(c.nature, '')::int", 'libelle' => 'c.libelle',
        'role' => 'c.role', 'disponibilites' => 'c.disponibilites', 'statut' => 'c.actif',
    ];

    private const TRI_DEFAUT = ['c.role ASC', 'c.compte ASC', "NULLIF(c.nature, '')::int ASC NULLS LAST", 'c.table_nature ASC'];

    public function __construct(
        private readonly Connection $connexion,
    ) {
    }

    /**
     * @return list<string>
     */
    public function trisAutorises(): array
    {
        return array_keys(self::TRIS);
    }

    /**
     * Liste paginée. La page demandée au-delà de la dernière est ramenée à la dernière.
     *
     * @param array<string, mixed> $criteres
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int}
     */
    public function paginer(array $criteres): array
    {
        $where = ['1 = 1'];
        $params = [];
        $statut = $criteres['statut'] ?? 'actifs';
        if ($statut !== 'tous') {
            $where[] = 'c.actif = '.($statut === 'inactifs' ? 'false' : 'true');
        }
        foreach (['id' => 'c.id', 'role' => 'c.role', 'table' => 'c.table_nature'] as $critere => $colonne) {
            if (($criteres[$critere] ?? null) !== null) {
                $where[] = $colonne.' = :'.$critere;
                $params[$critere] = $criteres[$critere];
            }
        }
        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q !== '') {
            $where[] = "unaccent(lower(concat_ws(' ', c.compte, c.table_nature || '/' || c.nature, c.libelle))) LIKE unaccent(lower(:q)) ESCAPE '\\'";
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $filtre = implode(' AND ', $where);
        $total = (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_tva_compte c WHERE '.$filtre, $params);

        $ordre = self::TRI_DEFAUT;
        $tri = $criteres['tri'] ?? null;
        if ($tri !== null && isset(self::TRIS[$tri])) {
            array_unshift($ordre, self::TRIS[$tri].(($criteres['ordre'] ?? 'asc') === 'desc' ? ' DESC' : ' ASC').' NULLS LAST');
        }
        $sql = 'SELECT c.* FROM sof_tva_compte c WHERE '.$filtre.' ORDER BY '.implode(', ', $ordre);
        $parPage = $criteres['par_page'] ?? null;
        $page = max(1, (int) ($criteres['page'] ?? 1));
        if ($parPage !== null) {
            $page = min($page, max(1, (int) ceil($total / $parPage)));
            $sql .= sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage);
        }

        return [
            'items' => array_map(self::formater(...), $this->connexion->fetchAllAssociative($sql, $params)),
            'total' => $total,
            'page' => $page,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function trouver(int $id): ?array
    {
        return $this->paginer(['id' => $id, 'statut' => 'tous', 'par_page' => 1])['items'][0] ?? null;
    }

    /** Ligne de mêmes compte, table, nature et rôle. */
    public function idExistant(string $compte, string $table, string $nature, string $role): ?int
    {
        $id = $this->connexion->fetchOne(
            'SELECT id FROM sof_tva_compte WHERE compte = :c AND table_nature = :t AND nature = :n AND role = :r',
            ['c' => $compte, 't' => $table, 'n' => $nature, 'r' => $role],
        );

        return $id !== false ? (int) $id : null;
    }

    /** Autres lignes actives de ce rôle. */
    public function nbAutresActives(string $role, int $id): int
    {
        return (int) $this->connexion->fetchOne(
            'SELECT count(*) FROM sof_tva_compte WHERE role = :role AND actif = true AND id <> :id',
            ['role' => $role, 'id' => $id],
        );
    }

    /**
     * Lignes actives, pour la chaîne et l'import IG. Table et nature vides : « sans nature ».
     *
     * @return list<array{compte: string, table_nature: string, nature: string, role: string, disponibilites: string}>
     */
    public function lignesActives(?string $role = null): array
    {
        return array_map(static fn (array $l): array => array_map('strval', $l), $this->connexion->fetchAllAssociative(
            "SELECT compte, table_nature, nature, role, coalesce(disponibilites, '') AS disponibilites FROM sof_tva_compte
             WHERE actif = true".($role !== null ? ' AND role = :role' : '').' ORDER BY role, compte, table_nature, nature',
            $role !== null ? ['role' => $role] : [],
        ));
    }

    /** Opérations déjà lues sur cette ligne : lots importés (XRGM et XRAM, ou VIDR) et chaîne du mois. */
    public function nbOperations(CompteTva $ligne): int
    {
        $params = ['compte' => $ligne->getCompte(), 'nature' => $ligne->getNature()];
        $sql = $ligne->getRole() === CompteTva::MANDATS_DC
            ? "SELECT count(*) FROM sof_dc_mandat m JOIN sof_lot_import l ON l.id = m.lot_id AND l.parametres->>'source' IN ('dc-tva', 'dc-rap-tva')
               WHERE m.compte = :compte AND coalesce(m.nat, '') = :nature"
            : "SELECT count(*) FROM sof_ig_operation o JOIN sof_lot_import l ON l.id = o.lot_id AND l.parametres->>'source' = 'ig-tva'
               WHERE o.c_it = :compte AND coalesce(o.c_nat, '') = :nature";

        $chaine = $ligne->getRole() === CompteTva::MANDATS_DC ? 'sof_tva_mandat' : 'sof_tva_reglement_ig';

        return (int) $this->connexion->fetchOne(
            "SELECT ($sql) + (SELECT count(*) FROM $chaine c WHERE c.compte = :compte AND coalesce(c.nature, '') = :nature)",
            $params,
        );
    }

    /**
     * Listes des formulaires et des filtres.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $paires = static fn (array $libelles): array => array_map(
            static fn (string $code, string $libelle): array => ['code' => $code, 'libelle' => $libelle],
            array_map('strval', array_keys($libelles)),
            array_values($libelles),
        );

        return [
            'roles' => $paires(CompteTva::ROLES),
            'tables' => $paires(CompteTva::TABLES),
            'disponibilites' => $paires(CompteTva::DISPONIBILITES),
            'lignes_srot' => $this->lignesSrot(),
            'appariements' => $paires(ParametreTva::APPARIEMENTS),
            'rattachements' => $paires(ParametreTva::RATTACHEMENTS),
            'nb_societes_tva' => (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_societe_petroliere WHERE liste_tva = true AND actif = true'),
        ];
    }

    /**
     * Feuilles actives de la Nomenclature SROT recettes.
     *
     * @return list<array{code: string, libelle: string}>
     */
    public function lignesSrot(): array
    {
        return array_map(
            // Sans le point de niveau de la nomenclature (« . REMBOURSEMENTS COURANTS »).
            static fn (array $l): array => ['code' => (string) $l['code'], 'libelle' => ltrim(trim((string) $l['libelle']), '. ')],
            $this->connexion->fetchAllAssociative(
                'SELECT r.code, r.libelle FROM sof_rubrique_recette r
                 WHERE r.actif = true AND NOT EXISTS (SELECT 1 FROM sof_rubrique_recette e WHERE e.parent_code = r.code)
                 ORDER BY r.ordre, r.code',
            ),
        );
    }

    /**
     * @return array<string, string> clé → valeur
     */
    public function parametres(): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue('SELECT cle, valeur FROM sof_tva_parametre ORDER BY cle'));
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function formater(array $l): array
    {
        $disponibilites = $l['disponibilites'] !== null ? (string) $l['disponibilites'] : null;

        return [
            'id' => (int) $l['id'],
            'compte' => (string) $l['compte'],
            'table_nature' => $l['table_nature'] !== '' ? (string) $l['table_nature'] : null,
            'nature' => $l['nature'] !== '' ? (string) $l['nature'] : null,
            'libelle' => (string) $l['libelle'],
            'role' => ['code' => (string) $l['role'], 'libelle' => CompteTva::ROLES[(string) $l['role']] ?? (string) $l['role']],
            'disponibilites' => $disponibilites !== null
                ? ['code' => $disponibilites, 'libelle' => CompteTva::DISPONIBILITES[$disponibilites] ?? $disponibilites]
                : null,
            'actif' => (bool) $l['actif'],
        ];
    }
}
