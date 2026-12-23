<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Repository;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\ImputationsModele;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotNomenclature;
use Doctrine\DBAL\Connection;

/**
 * Référentiel « Appuis, avances et emprunts » (tables sof_appui_ligne et sof_appui_bailleur) : listes
 * paginées de l'écran (recherche sans accents, filtre de statut, tri en liste blanche), lecture pour la
 * chaîne du mois, et listes fermées des formulaires (nomenclature SROT, modèle Imputations).
 */
final class ReferentielAppuisEmpruntsRepository
{
    /** Source des lignes SROT du bloc Emprunts (83 à 89) dans la Nomenclature SROT recettes. */
    public const SOURCE_NOMENCLATURE = 'AAE';

    /** @var array<string, array{table: string, tris: array<string, string>, defaut: list<string>, recherche: string, cle: string}> */
    private const RESSOURCES = [
        'lignes' => [
            'table' => 'sof_appui_ligne',
            'tris' => [
                'ligne_srot' => 'l.ligne_rd', 'libelle_agent' => 'l.libelle_agent', 'alimentation' => 'l.alimentation',
                'code_m' => 'l.code_m', 'service' => 'l.service', 'ordre' => 'l.ordre', 'statut' => 'l.actif',
            ],
            'defaut' => ['l.actif DESC', 'l.ordre ASC', 'l.ligne_rd ASC NULLS LAST', 'l.id ASC'],
            'recherche' => "concat_ws(' ', l.code_srot, l.ligne_rd::text, l.libelle_agent, l.code_m, l.service)",
            'cle' => 'l.id',
        ],
        'bailleurs' => [
            'table' => 'sof_appui_bailleur',
            'tris' => ['code' => 'l.code', 'libelle' => 'l.libelle', 'ligne_imputations' => 'l.ligne_imputations', 'ordre' => 'l.ordre', 'statut' => 'l.actif'],
            'defaut' => ['l.actif DESC', 'l.ordre ASC', 'l.code ASC'],
            'recherche' => "concat_ws(' ', l.code, l.libelle)",
            'cle' => 'l.code',
        ],
    ];

    /** Tables de la chaîne du mois qui citent une ligne ou un bailleur : un élément cité ne se supprime pas. */
    private const UTILISATIONS = [
        'lignes' => [['sof_appui_operation', 'ligne_id'], ['sof_appui_confirmation', 'ligne_id']],
        'bailleurs' => [['sof_appui_operation', 'bailleur_id']],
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
        return array_keys(self::RESSOURCES[$ressource]['tris'] ?? []);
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
        $def = self::RESSOURCES[$ressource];
        $where = ['1 = 1'];
        $params = [];
        $statut = $criteres['statut'] ?? 'tous';
        if ($statut !== 'tous') {
            $where[] = 'l.actif = '.($statut === 'inactifs' ? 'false' : 'true');
        }
        if (($criteres['cle'] ?? null) !== null) {
            $where[] = $def['cle'].' = :cle';
            $params['cle'] = $ressource === 'lignes' ? (int) $criteres['cle'] : (string) $criteres['cle'];
        }
        $q = trim((string) ($criteres['q'] ?? ''));
        if ($q !== '') {
            $where[] = 'unaccent(lower('.$def['recherche'].")) LIKE unaccent(lower(:q)) ESCAPE '\\'";
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $filtre = implode(' AND ', $where);
        $total = (int) $this->connexion->fetchOne(sprintf('SELECT count(*) FROM %s l WHERE %s', $def['table'], $filtre), $params);

        $ordre = $def['defaut'];
        $tri = $criteres['tri'] ?? null;
        if ($tri !== null && isset($def['tris'][$tri])) {
            array_unshift($ordre, $def['tris'][$tri].(($criteres['ordre'] ?? 'asc') === 'desc' ? ' DESC' : ' ASC'));
        }
        $sql = sprintf('SELECT l.* FROM %s l WHERE %s ORDER BY %s', $def['table'], $filtre, implode(', ', $ordre));
        $parPage = $criteres['par_page'] ?? null;
        $page = max(1, (int) ($criteres['page'] ?? 1));
        if ($parPage !== null) {
            $page = min($page, max(1, (int) ceil($total / $parPage)));
            $sql .= sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage);
        }
        $formater = $ressource === 'lignes' ? $this->formaterLigne(...) : $this->formaterBailleur(...);

        return [
            'items' => array_map($formater, $this->connexion->fetchAllAssociative($sql, $params)),
            'total' => $total,
            'page' => $page,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function trouver(string $ressource, string $cle): ?array
    {
        return $this->paginer($ressource, ['cle' => $cle, 'statut' => 'tous', 'par_page' => 1])['items'][0] ?? null;
    }

    /** Lignes actives sur cette ligne SROT, hors la ligne donnée. */
    public function nbActivesSurLigneSrot(int $ligneRd, ?int $saufId): int
    {
        return (int) $this->connexion->fetchOne(
            'SELECT count(*) FROM sof_appui_ligne WHERE actif = true AND ligne_rd = :l AND id <> :id',
            ['l' => $ligneRd, 'id' => $saufId ?? 0],
        );
    }

    /** Opérations ou confirmations de la chaîne du mois qui citent cet élément (tables absentes : 0). */
    public function nbUtilisations(string $ressource, int $id): int
    {
        $total = 0;
        foreach (self::UTILISATIONS[$ressource] as [$table, $colonne]) {
            if ($this->connexion->fetchOne('SELECT to_regclass(:t)', ['t' => $table]) !== null) {
                $total += (int) $this->connexion->fetchOne("SELECT count(*) FROM $table WHERE $colonne = :id", ['id' => $id]);
            }
        }

        return $total;
    }

    /**
     * Toutes les lignes, pour la chaîne du mois et la comparaison avec l'ancienne correspondance.
     *
     * @return list<array<string, mixed>>
     */
    public function toutesLesLignes(): array
    {
        return array_map($this->formaterLigne(...), $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_appui_ligne l ORDER BY l.ordre, l.ligne_rd NULLS LAST, l.id',
        ));
    }

    /**
     * Lignes SROT du bloc Emprunts (83 à 89), par numéro de ligne.
     *
     * @return array<int, array{ligne_rd: int, code: string, libelle: string}>
     */
    public static function lignesSrot(): array
    {
        $out = [];
        foreach (LignesSrotNomenclature::lignes(LignesSrotNomenclature::RECETTES, self::SOURCE_NOMENCLATURE) as $l) {
            $out[$l['ligne_rd']] = $l;
        }

        return $out;
    }

    /**
     * Lignes du modèle Imputations (CSV 42) qui portent un CodeM, par code.
     *
     * @return array<string, array{ligne: int, libelle: string, role: string}>
     */
    public static function lignesCodeM(): array
    {
        $out = [];
        foreach (ImputationsModele::lignes() as $m) {
            if ($m['code_srot'] !== null && !isset($out[$m['code_srot']])) {
                $out[$m['code_srot']] = ['ligne' => $m['ligne'], 'libelle' => $m['libelle'], 'role' => $m['role']];
            }
        }

        return $out;
    }

    /**
     * Lignes du modèle Imputations saisies ou copiées d'une chaîne (celles d'un bailleur), par numéro.
     *
     * @return array<int, string> ligne → libellé
     */
    public static function lignesSaisies(): array
    {
        $out = [];
        foreach (ImputationsModele::lignes() as $m) {
            if (ImputationsModele::estValeurFournie($m['role']) && $m['code_srot'] === null) {
                $out[$m['ligne']] = $m['libelle'];
            }
        }

        return $out;
    }

    /**
     * Listes des formulaires : lignes SROT, alimentations, lignes CodeM (calculées et toutes), lignes des
     * bailleurs. Les imports sont ajoutés par le service.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $codes = self::lignesCodeM();
        $codeM = static fn (string $code, array $l): array => ['code' => $code, 'libelle' => sprintf('Ligne %d · %s', $l['ligne'], $l['libelle'])];

        return [
            'lignes_srot' => array_values(self::lignesSrot()),
            'alimentations' => array_map(
                static fn (string $code, string $libelle): array => ['code' => $code, 'libelle' => $libelle],
                array_keys(LigneAppuiEmprunt::ALIMENTATIONS),
                array_values(LigneAppuiEmprunt::ALIMENTATIONS),
            ),
            'lignes_calcul' => array_values(array_filter(
                array_map($codeM, array_keys($codes), $codes),
                static fn (array $o): bool => $codes[$o['code']]['role'] === 'CALCULEE',
            )),
            'lignes_imputations' => array_values(array_map($codeM, array_keys($codes), $codes)),
            'lignes_bailleur' => array_map(
                static fn (int $ligne, string $libelle): array => ['ligne' => $ligne, 'libelle' => sprintf('Ligne %d · %s', $ligne, $libelle)],
                array_keys(self::lignesSaisies()),
                array_values(self::lignesSaisies()),
            ),
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private function formaterLigne(array $l): array
    {
        $ligneRd = $l['ligne_rd'] !== null ? (int) $l['ligne_rd'] : null;
        $codeM = $l['code_m'] !== null ? (string) $l['code_m'] : null;
        $remboursement = $l['code_m_remboursement'] !== null ? (string) $l['code_m_remboursement'] : null;
        $imputations = self::lignesCodeM();
        $detailCodeM = static fn (?string $code): ?array => $code === null ? null : [
            'code' => $code,
            'ligne' => $imputations[$code]['ligne'] ?? null,
            'libelle' => $imputations[$code]['libelle'] ?? '',
        ];

        return [
            'id' => (int) $l['id'],
            'ligne_srot' => $ligneRd === null ? null : [
                'ligne_rd' => $ligneRd,
                'code' => (string) $l['code_srot'],
                'libelle' => self::lignesSrot()[$ligneRd]['libelle'] ?? '',
            ],
            'libelle_agent' => (string) $l['libelle_agent'],
            'alimentation' => ['code' => (string) $l['alimentation'], 'libelle' => LigneAppuiEmprunt::ALIMENTATIONS[$l['alimentation']] ?? (string) $l['alimentation']],
            'code_m' => $detailCodeM($codeM),
            'code_m_remboursement' => $detailCodeM($remboursement),
            'detail_bailleur' => (bool) $l['detail_bailleur'],
            'service' => (string) $l['service'],
            'preset_import' => $l['preset_import'] !== null ? (string) $l['preset_import'] : null,
            'ordre' => (int) $l['ordre'],
            'actif' => (bool) $l['actif'],
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private function formaterBailleur(array $l): array
    {
        $ligne = $l['ligne_imputations'] !== null ? (int) $l['ligne_imputations'] : null;

        return [
            'id' => (int) $l['id'],
            'code' => (string) $l['code'],
            'libelle' => (string) $l['libelle'],
            'ligne_imputations' => $ligne === null ? null : ['ligne' => $ligne, 'libelle' => self::lignesSaisies()[$ligne] ?? ''],
            'ordre' => (int) $l['ordre'],
            'actif' => (bool) $l['actif'],
        ];
    }
}
