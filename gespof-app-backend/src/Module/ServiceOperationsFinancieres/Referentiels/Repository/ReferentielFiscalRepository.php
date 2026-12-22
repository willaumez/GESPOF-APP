<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\GroupeCompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneMatriceFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Référentiel des recettes fiscales (tables sof_fiscal_*) : listes paginées de l'écran
 * (recherche sans accents, filtres, tri en liste blanche) et lecture d'ensemble pour les
 * extractions et la chaîne du mois.
 *
 * Ligne SROT d'un code RF : la sienne, sinon celle de sa sous-rubrique (détail) ; aucune pour une
 * recette pétrolière, reportée par la chaîne pétrole.
 *
 * @phpstan-type CompteFiscalRef array{
 *   compte: string, libelle: string, groupe: string, role: string, table_nature: ?string, exercice: string,
 *   controle_contentieux: bool, disponibilite_ordre: bool, petroliere_probable: bool, actif: bool
 * }
 * @phpstan-type CodeRfRef array{
 *   code: string, libelle: string, niveau: string, parent: ?string, ligne_srot: ?string, petroliere: bool, validee: bool, actif: bool
 * }
 * @phpstan-type NatureRef array{
 *   table_nature: string, nature: string, libelle: string, code_rf: ?string, ligne_srot: ?string, petroliere: bool, validee: bool, actif: bool
 * }
 * @phpstan-type ReferentielFiscal array{
 *   comptes: array<string, CompteFiscalRef>,
 *   codes_rf: array<string, CodeRfRef>,
 *   natures: array<string, NatureRef>,
 *   modes: array<int|string, array{code: string, libelle: string, mode_recouvrement: string, prise_en_charge_transfert: bool, actif: bool}>,
 *   parametres: array<string, string>
 * }
 */
final class ReferentielFiscalRepository
{
    public const RESSOURCES = ['groupes', 'comptes', 'matrice', 'natures', 'modes'];

    /** Clés de tri acceptées par ressource → expression SQL (jamais la valeur reçue). */
    private const TRIS = [
        'groupes' => [
            'code' => 'g.code', 'libelle' => 'g.libelle', 'role' => 'g.role', 'table' => 'g.table_nature',
            'nb_comptes' => 'nb_comptes', 'ordre' => 'g.ordre', 'statut' => 'g.actif',
        ],
        'comptes' => [
            'compte' => 'c.compte', 'libelle' => 'c.libelle', 'groupe' => 'g.ordre', 'role' => 'g.role',
            'table' => 'g.table_nature', 'exercice' => 'c.exercice', 'controle' => 'c.controle_contentieux', 'statut' => 'c.actif',
        ],
        'matrice' => [
            'ordre' => 'm.ordre', 'libelle' => 'm.libelle', 'ligne_srot' => 'm.ligne_resolue', 'correspondance' => 'm.validee',
        ],
        'natures' => [
            'table' => 'n.table_nature', 'nature' => 'CAST(n.nature AS INT)', 'libelle' => 'n.libelle', 'code_rf' => 'm.ordre',
            'ligne_srot' => 'coalesce(m.ligne_resolue, n.ligne_srot_directe_code)', 'petroliere' => 'n.petroliere',
            'correspondance' => 'n.validee', 'statut' => 'n.actif',
        ],
        'modes' => [
            'code' => 'r.code', 'libelle' => 'r.libelle', 'mode' => 'r.mode_recouvrement',
            'transfert' => 'r.prise_en_charge_transfert', 'statut' => 'r.actif',
        ],
    ];

    private const TRIS_DEFAUT = [
        'groupes' => ['g.ordre ASC', 'g.code ASC'],
        'comptes' => ['g.ordre ASC', 'c.ordre ASC', 'c.compte ASC'],
        // Ordre de l'arbre : rubrique, sous-rubrique, détail.
        'matrice' => ['m.rang_rubrique ASC', 'm.rang_sous_rubrique ASC', 'm.rang_detail ASC', 'm.code_rf ASC'],
        'natures' => ['n.table_nature ASC', 'CAST(n.nature AS INT) ASC'],
        'modes' => ['r.code ASC'],
    ];

    /** Matrice avec la ligne SROT résolue (héritage) et le rang dans l'arbre. */
    private const MATRICE = <<<'SQL'
        (SELECT x.code_rf, x.libelle, x.niveau, x.parent_code, x.ligne_srot_code, x.petroliere, x.validee, x.ordre, x.actif,
                p.libelle AS parent_libelle,
                CASE WHEN x.petroliere THEN NULL
                     ELSE coalesce(x.ligne_srot_code, CASE WHEN x.niveau = 'DETAIL' THEN p.ligne_srot_code END) END AS ligne_resolue,
                (x.niveau = 'DETAIL' AND NOT x.petroliere AND x.ligne_srot_code IS NULL AND p.ligne_srot_code IS NOT NULL) AS heritee,
                coalesce(a.ordre, p.ordre, x.ordre) AS rang_rubrique,
                CASE x.niveau WHEN 'DETAIL' THEN p.ordre WHEN 'SOUS_RUBRIQUE' THEN x.ordre ELSE -1 END AS rang_sous_rubrique,
                CASE WHEN x.niveau = 'DETAIL' THEN x.ordre ELSE -1 END AS rang_detail
         FROM sof_fiscal_matrice x
         LEFT JOIN sof_fiscal_matrice p ON p.code_rf = x.parent_code
         LEFT JOIN sof_fiscal_matrice a ON a.code_rf = p.parent_code)
        SQL;

    /** Opérations IG déjà importées pour les recettes fiscales. */
    private const OPERATIONS = "sof_ig_operation o JOIN sof_lot_import l ON l.id = o.lot_id AND l.parametres->>'source' = 'ig-fiscal'";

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
            $page = min($page, max(1, (int) ceil($total / $parPage)));
            $sql .= sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage);
        }

        return [
            'items' => array_map(
                fn (array $l): array => $this->formater($ressource, $l),
                $this->connexion->fetchAllAssociative($sql, $requete['params']),
            ),
            'total' => $total,
            'page' => $page,
        ];
    }

    /**
     * Une ligne. Clés : code du groupe, numéro du compte, code RF, « table-nature » (52-81), code du mode.
     *
     * @return array<string, mixed>|null
     */
    public function trouver(string $ressource, string $cle): ?array
    {
        return $this->paginer($ressource, ['cle' => $cle, 'statut' => 'tous', 'par_page' => 1])['items'][0] ?? null;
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
            'groupes' => array_map(static fn (array $l): array => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'role' => self::role($l['role']),
                'table_nature' => $l['table_nature'] !== null ? (string) $l['table_nature'] : null,
                'actif' => (bool) $l['actif'],
            ], $this->connexion->fetchAllAssociative('SELECT code, libelle, role, table_nature, actif FROM sof_fiscal_groupe ORDER BY ordre, code')),
            'codes_rf' => array_map(static fn (array $l): array => [
                'code' => (string) $l['code_rf'],
                'libelle' => (string) $l['libelle'],
                'niveau' => (string) $l['niveau'],
                'ligne_srot' => self::ligneSrot($l['ligne_resolue'], $l['ligne_srot_libelle']),
                'petroliere' => (bool) $l['petroliere'],
                'actif' => (bool) $l['actif'],
            ], $this->connexion->fetchAllAssociative(
                'SELECT m.*, s.libelle AS ligne_srot_libelle FROM '.self::MATRICE.' m
                 LEFT JOIN sof_rubrique_recette s ON s.code = m.ligne_resolue
                 ORDER BY '.implode(', ', self::TRIS_DEFAUT['matrice']),
            )),
            'lignes_srot' => $this->lignesSrot(),
            'roles' => $paires(GroupeCompteFiscal::ROLES),
            'tables' => $paires(GroupeCompteFiscal::TABLES),
            'exercices' => $paires(CompteFiscal::EXERCICES),
            'niveaux' => $paires(LigneMatriceFiscale::NIVEAUX),
            'modes_recouvrement' => array_map(
                static fn (ModeRecouvrement $m): array => ['code' => $m->value, 'libelle' => $m->libelle()],
                ModeRecouvrement::cases(),
            ),
            'sources_a_repartir' => $paires(ParametreFiscal::SOURCES_A_REPARTIR),
        ];
    }

    /**
     * Feuilles actives de la Nomenclature SROT recettes, source IMPOTS.
     *
     * @return list<array{code: string, libelle: string}>
     */
    public function lignesSrot(): array
    {
        $codes = array_column(ImpotsNomenclature::lignes(), 'code');
        if ($codes === []) {
            return [];
        }

        return array_map(
            static fn (array $l): array => ['code' => (string) $l['code'], 'libelle' => self::libelleRubrique($l['libelle'])],
            $this->connexion->fetchAllAssociative(
                'SELECT r.code, r.libelle FROM sof_rubrique_recette r
                 WHERE r.actif = true AND r.code IN (:codes)
                   AND NOT EXISTS (SELECT 1 FROM sof_rubrique_recette e WHERE e.parent_code = r.code)
                 ORDER BY r.ordre, r.code',
                ['codes' => $codes],
                ['codes' => ArrayParameterType::STRING],
            ),
        );
    }

    /**
     * @return array<string, string> clé → valeur
     */
    public function parametres(): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT cle, valeur FROM sof_fiscal_parametre ORDER BY cle') as $l) {
            $out[(string) $l['cle']] = (string) $l['valeur'];
        }

        return $out;
    }

    /**
     * Tout le référentiel, actif ou non, indexé : comptes par numéro, codes RF, natures par
     * « table|nature », modes par code, paramètres.
     *
     * @return ReferentielFiscal
     */
    public function referentielComplet(): array
    {
        $texte = static fn (mixed $v): ?string => $v !== null && $v !== '' ? (string) $v : null;
        $referentiel = ['comptes' => [], 'codes_rf' => [], 'natures' => [], 'modes' => [], 'parametres' => $this->parametres()];

        foreach ($this->connexion->fetchAllAssociative(
            'SELECT c.*, g.role, g.table_nature, (c.actif AND g.actif) AS en_service
             FROM sof_fiscal_compte c JOIN sof_fiscal_groupe g ON g.code = c.groupe_code
             ORDER BY g.ordre, c.ordre, c.compte',
        ) as $l) {
            $referentiel['comptes'][(string) $l['compte']] = [
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'groupe' => (string) $l['groupe_code'],
                'role' => (string) $l['role'],
                'table_nature' => $texte($l['table_nature']),
                'exercice' => (string) $l['exercice'],
                'controle_contentieux' => (bool) $l['controle_contentieux'],
                'disponibilite_ordre' => (bool) $l['disponibilite_ordre'],
                'petroliere_probable' => (bool) $l['petroliere_probable'],
                'actif' => (bool) $l['en_service'],
            ];
        }
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT m.* FROM '.self::MATRICE.' m ORDER BY '.implode(', ', self::TRIS_DEFAUT['matrice']),
        ) as $l) {
            $referentiel['codes_rf'][(string) $l['code_rf']] = [
                'code' => (string) $l['code_rf'],
                'libelle' => (string) $l['libelle'],
                'niveau' => (string) $l['niveau'],
                'parent' => $texte($l['parent_code']),
                'ligne_srot' => $texte($l['ligne_resolue']),
                'petroliere' => (bool) $l['petroliere'],
                'validee' => (bool) $l['validee'],
                'actif' => (bool) $l['actif'],
            ];
        }
        foreach ($this->connexion->fetchAllAssociative('SELECT * FROM sof_fiscal_nature ORDER BY table_nature, CAST(nature AS INT)') as $l) {
            $codeRf = $texte($l['code_rf']);
            $referentiel['natures'][$l['table_nature'].'|'.$l['nature']] = [
                'table_nature' => (string) $l['table_nature'],
                'nature' => (string) $l['nature'],
                'libelle' => (string) $l['libelle'],
                'code_rf' => $codeRf,
                'ligne_srot' => $codeRf !== null ? ($referentiel['codes_rf'][$codeRf]['ligne_srot'] ?? null) : $texte($l['ligne_srot_directe_code']),
                'petroliere' => (bool) $l['petroliere'],
                'validee' => (bool) $l['validee'],
                'actif' => (bool) $l['actif'],
            ];
        }
        foreach ($this->connexion->fetchAllAssociative('SELECT * FROM sof_fiscal_mode_reglement ORDER BY code') as $l) {
            $referentiel['modes'][(string) $l['code']] = [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'mode_recouvrement' => (string) $l['mode_recouvrement'],
                'prise_en_charge_transfert' => (bool) $l['prise_en_charge_transfert'],
                'actif' => (bool) $l['actif'],
            ];
        }

        return $referentiel;
    }

    /**
     * Comptes à extraire : actifs, d'un groupe actif. Ceux « disponibilité d'ordre » sont pris
     * quelle que soit la disponibilité ; les autres en N et B seulement.
     *
     * @return array{comptes: list<string>, disponibilite_ordre: list<string>}
     */
    public function comptesAExtraire(): array
    {
        $comptes = [];
        $ordre = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT c.compte, c.disponibilite_ordre FROM sof_fiscal_compte c
             JOIN sof_fiscal_groupe g ON g.code = c.groupe_code
             WHERE c.actif = true AND g.actif = true ORDER BY g.ordre, c.ordre, c.compte',
        ) as $l) {
            $comptes[] = (string) $l['compte'];
            if ((bool) $l['disponibilite_ordre']) {
                $ordre[] = (string) $l['compte'];
            }
        }

        return ['comptes' => $comptes, 'disponibilite_ordre' => $ordre];
    }

    /** Opérations fiscales déjà enregistrées (extraction IG et chaîne du mois) sur un élément du référentiel. */
    public function nbOperations(string $ressource, string $cle): int
    {
        $params = $ressource === 'natures'
            ? ['table' => explode('-', $cle)[0], 'nature' => explode('-', $cle)[1] ?? '']
            : ['cle' => $cle];
        $tableDuCompte = static fn (string $compte): string => 'EXISTS (
            SELECT 1 FROM sof_fiscal_compte c JOIN sof_fiscal_groupe g ON g.code = c.groupe_code
            WHERE c.compte = '.$compte.' AND g.table_nature = :table)';
        [$import, $chaine] = match ($ressource) {
            'comptes' => ['o.c_it = :cle', 'f.compte = :cle'],
            'modes' => ['o.c_mdr = :cle', 'f.mode_reglement = :cle'],
            'natures' => ['o.c_nat = :nature AND '.$tableDuCompte('o.c_it'), 'f.nature = :nature AND '.$tableDuCompte('f.compte')],
            'matrice' => ['1 = 0', 'f.code_rf = :cle'],
            default => throw new \InvalidArgumentException(sprintf('Ressource sans opération : %s', $ressource)),
        };

        return (int) $this->connexion->fetchOne(
            'SELECT (SELECT count(*) FROM '.self::OPERATIONS.' WHERE '.$import.') + (SELECT count(*) FROM sof_fiscal_operation f WHERE '.$chaine.')',
            $params,
        );
    }

    /** Comptes d'un groupe, tous statuts confondus. */
    public function nbComptesDuGroupe(string $code): int
    {
        return (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_compte WHERE groupe_code = :code', ['code' => $code]);
    }

    /**
     * Ce qui dépend d'un code RF : lignes enfants, natures, paramètres de la chaîne.
     *
     * @return array{enfants: int, natures: int, parametres: int}
     */
    public function usagesCodeRf(string $codeRf, bool $actifsSeulement = false): array
    {
        $actif = $actifsSeulement ? ' AND actif = true' : '';

        return [
            'enfants' => (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_matrice WHERE parent_code = :c'.$actif, ['c' => $codeRf]),
            'natures' => (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_fiscal_nature WHERE code_rf = :c'.$actif, ['c' => $codeRf]),
            'parametres' => (int) $this->connexion->fetchOne(
                'SELECT count(*) FROM sof_fiscal_parametre WHERE valeur = :c AND cle IN (:cles)',
                ['c' => $codeRf, 'cles' => [ParametreFiscal::CODE_RF_A_REPARTIR, ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE]],
                ['cles' => ArrayParameterType::STRING],
            ),
        ];
    }

    public function ordreSuivant(string $ressource, ?string $groupe = null): int
    {
        return 1 + (int) match ($ressource) {
            'groupes' => $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_fiscal_groupe'),
            'comptes' => $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_fiscal_compte WHERE groupe_code = :g', ['g' => $groupe]),
            default => $this->connexion->fetchOne('SELECT coalesce(max(ordre), 0) FROM sof_fiscal_matrice'),
        };
    }

    /**
     * @param array<string, mixed> $criteres
     *
     * @return array{select: string, from: string, where: list<string>, params: array<string, mixed>}
     */
    private function requete(string $ressource, array $criteres): array
    {
        $params = [];
        $where = ['1 = 1'];
        $alias = ['groupes' => 'g', 'comptes' => 'c', 'matrice' => 'm', 'natures' => 'n', 'modes' => 'r'][$ressource]
            ?? throw new \InvalidArgumentException(sprintf('Ressource inconnue : %s', $ressource));

        [$select, $from, $recherche, $cle] = match ($ressource) {
            'groupes' => [
                'g.*, (SELECT count(*) FROM sof_fiscal_compte c WHERE c.groupe_code = g.code AND c.actif = true) AS nb_comptes',
                'sof_fiscal_groupe g',
                ['g.code', 'g.libelle'],
                'g.code',
            ],
            'comptes' => [
                'c.*, g.libelle AS groupe_libelle, g.role, g.table_nature, g.actif AS groupe_actif',
                'sof_fiscal_compte c JOIN sof_fiscal_groupe g ON g.code = c.groupe_code',
                ['c.compte', 'c.libelle', 'g.libelle'],
                'c.compte',
            ],
            'matrice' => [
                'm.*, s.libelle AS ligne_srot_libelle, (SELECT count(*) FROM sof_fiscal_nature n WHERE n.code_rf = m.code_rf AND n.actif = true) AS nb_natures',
                self::MATRICE.' m LEFT JOIN sof_rubrique_recette s ON s.code = m.ligne_resolue',
                ['m.code_rf', 'm.libelle', 'm.ligne_resolue', 's.libelle'],
                'm.code_rf',
            ],
            'natures' => [
                'n.*, m.libelle AS rf_libelle, coalesce(m.ligne_resolue, n.ligne_srot_directe_code) AS ligne_resolue, s.libelle AS ligne_srot_libelle',
                'sof_fiscal_nature n LEFT JOIN '.self::MATRICE.' m ON m.code_rf = n.code_rf
                 LEFT JOIN sof_rubrique_recette s ON s.code = coalesce(m.ligne_resolue, n.ligne_srot_directe_code)',
                ["n.table_nature || '/' || n.nature", 'n.libelle', 'n.code_rf', 'm.libelle', 's.libelle'],
                "n.table_nature || '-' || n.nature",
            ],
            'modes' => ['r.*', 'sof_fiscal_mode_reglement r', ['r.code', 'r.libelle'], 'r.code'],
        };

        $statut = $criteres['statut'] ?? 'actifs';
        if ($statut !== 'tous') {
            $where[] = $alias.'.actif = '.($statut === 'inactifs' ? 'false' : 'true');
        }
        $egalites = [
            'comptes' => ['groupe' => 'c.groupe_code', 'role' => 'g.role', 'exercice' => 'c.exercice'],
            'matrice' => ['niveau' => 'm.niveau', 'ligne_srot' => 'm.ligne_resolue'],
            'natures' => [
                'table' => 'n.table_nature', 'code_rf' => 'n.code_rf',
                'ligne_srot' => 'coalesce(m.ligne_resolue, n.ligne_srot_directe_code)',
            ],
        ][$ressource] ?? [];
        foreach ($egalites as $critere => $colonne) {
            if (($criteres[$critere] ?? null) !== null) {
                $where[] = $colonne.' = :'.$critere;
                $params[$critere] = $criteres[$critere];
            }
        }
        $booleens = [
            'comptes' => ['controle' => 'c.controle_contentieux'],
            'matrice' => ['validee' => 'm.validee'],
            'natures' => ['petroliere' => 'n.petroliere', 'validee' => 'n.validee'],
        ][$ressource] ?? [];
        foreach ($booleens as $critere => $colonne) {
            if (($criteres[$critere] ?? null) !== null) {
                $where[] = $colonne.' = '.($criteres[$critere] ? 'true' : 'false');
            }
        }

        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q !== '') {
            $where[] = sprintf(
                "unaccent(lower(concat_ws(' ', %s))) LIKE unaccent(lower(:q)) ESCAPE '\\'",
                implode(', ', $recherche),
            );
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        if (($criteres['cle'] ?? null) !== null) {
            $where[] = $cle.' = :cle';
            $params['cle'] = $criteres['cle'];
        }

        return ['select' => $select, 'from' => $from, 'where' => $where, 'params' => $params];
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
        return match ($ressource) {
            'groupes' => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'role' => self::role($l['role']),
                'table_nature' => $l['table_nature'] !== null ? (string) $l['table_nature'] : null,
                'nb_comptes' => (int) $l['nb_comptes'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            'comptes' => [
                'compte' => (string) $l['compte'],
                'libelle' => (string) $l['libelle'],
                'groupe' => ['code' => (string) $l['groupe_code'], 'libelle' => (string) $l['groupe_libelle'], 'actif' => (bool) $l['groupe_actif']],
                'role' => self::role($l['role']),
                'table_nature' => $l['table_nature'] !== null ? (string) $l['table_nature'] : null,
                'exercice' => ['code' => (string) $l['exercice'], 'libelle' => CompteFiscal::EXERCICES[(string) $l['exercice']] ?? (string) $l['exercice']],
                'controle_contentieux' => (bool) $l['controle_contentieux'],
                'disponibilite_ordre' => (bool) $l['disponibilite_ordre'],
                'petroliere_probable' => (bool) $l['petroliere_probable'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            'matrice' => [
                'code_rf' => (string) $l['code_rf'],
                'libelle' => (string) $l['libelle'],
                'niveau' => ['code' => (string) $l['niveau'], 'libelle' => LigneMatriceFiscale::NIVEAUX[(string) $l['niveau']] ?? (string) $l['niveau']],
                'parent' => $l['parent_code'] !== null ? ['code' => (string) $l['parent_code'], 'libelle' => (string) $l['parent_libelle']] : null,
                'ligne_srot' => self::ligneSrot($l['ligne_resolue'], $l['ligne_srot_libelle']),
                'ligne_srot_heritee' => (bool) $l['heritee'],
                'petroliere' => (bool) $l['petroliere'],
                'validee' => (bool) $l['validee'],
                'nb_natures' => (int) $l['nb_natures'],
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ],
            'natures' => [
                'cle' => $l['table_nature'].'-'.$l['nature'],
                'table_nature' => (string) $l['table_nature'],
                'nature' => (string) $l['nature'],
                'libelle' => (string) $l['libelle'],
                'code_rf' => $l['code_rf'] !== null ? ['code' => (string) $l['code_rf'], 'libelle' => (string) $l['rf_libelle']] : null,
                'ligne_srot' => self::ligneSrot($l['ligne_resolue'], $l['ligne_srot_libelle']),
                'ligne_srot_directe' => $l['code_rf'] === null && $l['ligne_srot_directe_code'] !== null ? (string) $l['ligne_srot_directe_code'] : null,
                'petroliere' => (bool) $l['petroliere'],
                'validee' => (bool) $l['validee'],
                'actif' => (bool) $l['actif'],
            ],
            default => [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'mode_recouvrement' => [
                    'code' => (string) $l['mode_recouvrement'],
                    'libelle' => ModeRecouvrement::tryFrom((string) $l['mode_recouvrement'])?->libelle() ?? (string) $l['mode_recouvrement'],
                ],
                'prise_en_charge_transfert' => (bool) $l['prise_en_charge_transfert'],
                'actif' => (bool) $l['actif'],
            ],
        };
    }

    /**
     * @return array{code: string, libelle: string}
     */
    private static function role(mixed $role): array
    {
        return ['code' => (string) $role, 'libelle' => GroupeCompteFiscal::ROLES[(string) $role] ?? (string) $role];
    }

    /**
     * @return array{code: string, libelle: string}|null
     */
    private static function ligneSrot(mixed $code, mixed $libelle): ?array
    {
        return $code !== null && $code !== '' ? ['code' => (string) $code, 'libelle' => self::libelleRubrique($libelle)] : null;
    }

    /** Libellé de rubrique sans le point de niveau de la nomenclature (« . RECETTES BRUTES »). */
    private static function libelleRubrique(mixed $libelle): string
    {
        return ltrim(trim((string) $libelle), '. ');
    }
}
