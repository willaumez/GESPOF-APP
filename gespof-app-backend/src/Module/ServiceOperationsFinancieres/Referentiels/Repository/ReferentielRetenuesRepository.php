<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use Doctrine\DBAL\Connection;

/**
 * Référentiel des retenues pension et CNAMGS (tables sof_retenue_compte et sof_retenue_parametre) :
 * liste paginée de l'écran (recherche sans accents, filtres, tri en liste blanche) et lecture pour la
 * chaîne du mois.
 */
final class ReferentielRetenuesRepository
{
    /** Source des lignes SROT que ces comptes alimentent, dans la Nomenclature SROT recettes. */
    public const SOURCE_NOMENCLATURE = 'MANUELLES';

    /** Clés de tri acceptées → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'compte' => 'c.compte', 'libelle_ligne' => 'c.libelle_ligne', 'libelle' => 'c.libelle',
        'ligne_srot' => 'c.ligne_srot', 'ordre' => 'c.ordre', 'statut' => 'c.actif',
    ];

    private const TRI_DEFAUT = ['c.actif DESC', 'c.ordre ASC', 'c.compte ASC'];

    /** Tables de la chaîne du mois qui citent un compte : un compte cité ne se supprime pas. */
    private const TABLES_UTILISATRICES = ['sof_retenue_mouvement', 'sof_retenue_ajustement'];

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
        foreach (['compte' => 'c.compte', 'ligne_srot' => 'c.ligne_srot'] as $critere => $colonne) {
            if (($criteres[$critere] ?? null) !== null) {
                $where[] = $colonne.' = :'.$critere;
                $params[$critere] = $criteres[$critere];
            }
        }
        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q !== '') {
            $where[] = "unaccent(lower(concat_ws(' ', c.compte, c.libelle_ligne, c.libelle, c.ligne_srot))) LIKE unaccent(lower(:q)) ESCAPE '\\'";
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $filtre = implode(' AND ', $where);
        $total = (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_retenue_compte c WHERE '.$filtre, $params);

        $ordre = self::TRI_DEFAUT;
        $tri = $criteres['tri'] ?? null;
        if ($tri !== null && isset(self::TRIS[$tri])) {
            array_unshift($ordre, self::TRIS[$tri].(($criteres['ordre'] ?? 'asc') === 'desc' ? ' DESC' : ' ASC'));
        }
        $sql = 'SELECT c.* FROM sof_retenue_compte c WHERE '.$filtre.' ORDER BY '.implode(', ', $ordre);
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
    public function trouver(string $compte): ?array
    {
        return $this->paginer(['compte' => $compte, 'statut' => 'tous', 'par_page' => 1])['items'][0] ?? null;
    }

    /**
     * Comptes actifs, pour la chaîne du mois.
     *
     * @return list<array{compte: string, libelle_ligne: string, ligne_srot: string, ordre: int}>
     */
    public function comptesActifs(): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'libelle_ligne' => (string) $l['libelle_ligne'],
            'ligne_srot' => (string) $l['ligne_srot'],
            'ordre' => (int) $l['ordre'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT compte, libelle_ligne, ligne_srot, ordre FROM sof_retenue_compte WHERE actif = true ORDER BY ordre, compte',
        ));
    }

    /**
     * Tous les comptes, actifs et inactifs, pour la chaîne du mois.
     *
     * @return list<array{compte: string, libelle_ligne: string, ligne_srot: string, actif: bool}>
     */
    public function tousLesComptes(): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'libelle_ligne' => (string) $l['libelle_ligne'],
            'ligne_srot' => (string) $l['ligne_srot'],
            'actif' => (bool) $l['actif'],
        ], $this->connexion->fetchAllAssociative('SELECT compte, libelle_ligne, ligne_srot, actif FROM sof_retenue_compte ORDER BY ordre, compte'));
    }

    /** Lignes de la chaîne du mois qui citent ce compte (mouvements, ajustements). */
    public function nbUtilisations(string $compte): int
    {
        $total = 0;
        foreach (self::TABLES_UTILISATRICES as $table) {
            if ($this->connexion->fetchOne('SELECT to_regclass(:t)', ['t' => $table]) !== null) {
                $total += (int) $this->connexion->fetchOne("SELECT count(*) FROM $table WHERE compte = :c", ['c' => $compte]);
            }
        }

        return $total;
    }

    /**
     * Lignes SROT que ces comptes peuvent alimenter (410, 420).
     *
     * @return array<string, string> code → libellé
     */
    public static function lignesSrot(): array
    {
        return LignesSrotNomenclature::libelles(LignesSrotNomenclature::RECETTES, self::SOURCE_NOMENCLATURE);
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
            'lignes_srot' => LignesSrotNomenclature::options(LignesSrotNomenclature::RECETTES, self::SOURCE_NOMENCLATURE),
            'sources' => $paires(ParametreRetenue::SOURCES),
            'montants' => $paires(ParametreRetenue::MONTANTS),
        ];
    }

    /**
     * @return array<string, string> clé → valeur
     */
    public function parametres(): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue('SELECT cle, valeur FROM sof_retenue_parametre ORDER BY cle'));
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function formater(array $l): array
    {
        $ligne = (string) $l['ligne_srot'];

        return [
            'compte' => (string) $l['compte'],
            'libelle_ligne' => (string) $l['libelle_ligne'],
            'libelle' => (string) $l['libelle'],
            'ligne_srot' => ['code' => $ligne, 'libelle' => self::lignesSrot()[$ligne] ?? ''],
            'ordre' => (int) $l['ordre'],
            'actif' => (bool) $l['actif'],
        ];
    }
}
