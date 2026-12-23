<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Reglements\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Depenses\ExecutionReglement;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\LigneReglement as Ligne;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lectures et écritures de la chaîne « Règlements sur ordonnances » : lot dc-regl (sof_lot_import,
 * sof_dc_reglement), règlements traités (sof_reglement_ligne), décisions et report SROT
 * (sof_ligne_flechee). En SQL : un mois compte plusieurs milliers de règlements.
 */
final class TraitementReglementsRepository
{
    /** Source des lots de règlements sur ordonnances (import F2, DcReglementsOrdonnancesService). */
    public const SOURCE_LOT = 'dc-regl';

    private const PAQUET = 500;

    private const COLONNES_LIGNE = [
        'exercice_annee', 'mois', 'lot_id', 'dc_reglement_id', 'cle', 'statut', 'code_srot', 'motif', 'raison',
        'regle_ordre', 'decision_id', 'date_reglement', 'ordonnance', 'numero_reglement', 'exercice', 'titre',
        'nature', 'libelle_nature', 'mode', 'categorie', 'beneficiaire', 'montant',
    ];

    private readonly Connection $connexion;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
        $this->connexion = $em->getConnection();
    }

    // ------------------------------------------------------------------
    // Exécution
    // ------------------------------------------------------------------

    public function trouverExecution(int $annee): ?ExecutionReglement
    {
        return $this->em->getRepository(ExecutionReglement::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(object $entite): void
    {
        $this->em->persist($entite);
        $this->em->flush();
    }

    // ------------------------------------------------------------------
    // Lot dc-regl
    // ------------------------------------------------------------------

    /**
     * Lots actifs de règlements sur ordonnances de l'exercice, le plus récent d'abord.
     *
     * @return list<array{id: int, fichier_nom: ?string, mode: ?string, date_debut: ?string, date_fin: ?string, nb_lignes: int, montant_total: string, importe_le: string}>
     */
    public function lotsActifs(int $annee): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT l.id, l.fichier_nom, l.parametres->>'mode' AS mode, l.parametres->>'date_debut' AS date_debut,
                    l.parametres->>'date_fin' AS date_fin, l.nb_lignes, l.montant_total, l.importe_le
             FROM sof_lot_import l JOIN sof_periode p ON p.id = l.periode_id
             WHERE p.exercice_annee = :a AND l.format = 'F2' AND l.statut = 'ACTIF'
               AND COALESCE(l.parametres->>'source', :source) = :source
             ORDER BY l.importe_le DESC, l.id DESC",
            ['a' => $annee, 'source' => self::SOURCE_LOT],
        );

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'fichier_nom' => $l['fichier_nom'] !== null ? (string) $l['fichier_nom'] : null,
            'mode' => $l['mode'] !== null ? (string) $l['mode'] : null,
            'date_debut' => $l['date_debut'] !== null ? (string) $l['date_debut'] : null,
            'date_fin' => $l['date_fin'] !== null ? (string) $l['date_fin'] : null,
            'nb_lignes' => (int) $l['nb_lignes'],
            'montant_total' => (string) $l['montant_total'],
            'importe_le' => (string) $l['importe_le'],
        ], $lignes);
    }

    /**
     * Règlements du lot dont la date de règlement tombe dans le mois.
     *
     * @return list<array<string, mixed>>
     */
    public function lignesLotDuMois(int $lotId, int $annee, int $mois): array
    {
        [$debut, $fin] = self::bornes($annee, $mois);

        return $this->connexion->fetchAllAssociative(
            'SELECT id, type, categ, dat_regl, ordonnance, n_regl, titre, nat, nature, mdr, nom, m_regl, est_doublon
             FROM sof_dc_reglement WHERE lot_id = :lot AND dat_regl >= :debut AND dat_regl < :fin ORDER BY id',
            ['lot' => $lotId, 'debut' => $debut, 'fin' => $fin],
        );
    }

    /** Total du mois dans le lot, hors doublons. */
    public function totalLotDuMois(int $lotId, int $annee, int $mois): string
    {
        [$debut, $fin] = self::bornes($annee, $mois);

        return bcadd((string) ($this->connexion->fetchOne(
            'SELECT COALESCE(sum(m_regl), 0) FROM sof_dc_reglement
             WHERE lot_id = :lot AND dat_regl >= :debut AND dat_regl < :fin AND NOT est_doublon',
            ['lot' => $lotId, 'debut' => $debut, 'fin' => $fin],
        ) ?: '0'), '0', 2);
    }

    /** Règlements du lot sans date de règlement : ils ne tombent dans aucun mois. */
    public function nbSansDate(int $lotId): int
    {
        return (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_dc_reglement WHERE lot_id = :lot AND dat_regl IS NULL', ['lot' => $lotId]);
    }

    /**
     * Règlements du lot des mois donnés, avec les champs du périmètre de l'exécution budgétaire.
     *
     * @param list<int> $mois
     *
     * @return list<array<string, mixed>>
     */
    public function lignesLotPourRapprochement(int $lotId, int $annee, array $mois): array
    {
        if ($mois === []) {
            return [];
        }

        return $this->connexion->fetchAllAssociative(
            'SELECT id, type, type_1, categ, ex, titre, nat, m_regl, est_doublon, EXTRACT(MONTH FROM dat_regl)::int AS mois
             FROM sof_dc_reglement
             WHERE lot_id = :lot AND EXTRACT(YEAR FROM dat_regl) = :a AND EXTRACT(MONTH FROM dat_regl) IN (:mois)',
            ['lot' => $lotId, 'a' => $annee, 'mois' => $mois],
            ['mois' => ArrayParameterType::INTEGER],
        );
    }

    // ------------------------------------------------------------------
    // Décisions
    // ------------------------------------------------------------------

    /**
     * @return array<string, array{id: int, code_srot: ?string, motif_hors: ?string}> clé → décision
     */
    public function decisions(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT id, cle, code_srot, motif_hors FROM sof_reglement_decision WHERE exercice_annee = :a', ['a' => $annee]) as $d) {
            $out[(string) $d['cle']] = [
                'id' => (int) $d['id'],
                'code_srot' => $d['code_srot'] !== null ? (string) $d['code_srot'] : null,
                'motif_hors' => $d['motif_hors'] !== null ? (string) $d['motif_hors'] : null,
            ];
        }

        return $out;
    }

    /**
     * Décisions dont le règlement est maintenant classé par une règle (le mois étant calculé).
     *
     * @return list<array{cle: string, mois: int}>
     */
    public function decisionsSansObjet(int $annee): array
    {
        return array_map(static fn (array $l): array => ['cle' => (string) $l['cle'], 'mois' => (int) $l['mois']], $this->connexion->fetchAllAssociative(
            'SELECT d.cle, min(l.mois) AS mois FROM sof_reglement_decision d
             JOIN sof_reglement_ligne l ON l.exercice_annee = d.exercice_annee AND l.cle = d.cle
             WHERE d.exercice_annee = :a
             GROUP BY d.id, d.cle HAVING bool_and(l.decision_id IS DISTINCT FROM d.id)
             ORDER BY d.cle',
            ['a' => $annee],
        ));
    }

    // ------------------------------------------------------------------
    // Règlements traités
    // ------------------------------------------------------------------

    /**
     * Remplace les règlements traités d'un mois.
     *
     * @param list<array<string, mixed>> $lignes valeurs de COLONNES_LIGNE
     */
    public function remplacerLignes(int $annee, int $mois, array $lignes): void
    {
        $this->connexion->executeStatement('DELETE FROM sof_reglement_ligne WHERE exercice_annee = :a AND mois = :m', ['a' => $annee, 'm' => $mois]);
        foreach (array_chunk($lignes, self::PAQUET) as $paquet) {
            $valeurs = [];
            $params = [];
            foreach ($paquet as $i => $l) {
                $marques = [];
                foreach (self::COLONNES_LIGNE as $col) {
                    $marques[] = ':'.$col.$i;
                    $params[$col.$i] = $l[$col] ?? null;
                }
                $valeurs[] = '('.implode(', ', $marques).')';
            }
            $this->connexion->executeStatement(
                'INSERT INTO sof_reglement_ligne ('.implode(', ', self::COLONNES_LIGNE).') VALUES '.implode(', ', $valeurs),
                $params,
            );
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function ligne(int $id): ?array
    {
        $l = $this->connexion->fetchAssociative('SELECT * FROM sof_reglement_ligne WHERE id = :id', ['id' => $id]);

        return $l === false ? null : $l;
    }

    public function classerLigne(int $id, string $statut, ?string $code, ?string $motif, ?int $decisionId): void
    {
        $this->connexion->update('sof_reglement_ligne', [
            'statut' => $statut,
            'code_srot' => $code,
            'motif' => $motif,
            'decision_id' => $decisionId,
        ], ['id' => $id]);
    }

    /**
     * @return array<string, array{nb: int, montant: string}> statut → nombre et montant
     */
    public function totauxDuMois(int $annee, int $mois): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT statut, count(*) AS nb, COALESCE(sum(montant), 0) AS montant FROM sof_reglement_ligne
             WHERE exercice_annee = :a AND mois = :m GROUP BY statut',
            ['a' => $annee, 'm' => $mois],
        ) as $l) {
            $out[(string) $l['statut']] = ['nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)];
        }

        return $out;
    }

    /**
     * @return array<string, string> code → montant retenu du mois
     */
    public function reportDuMois(int $annee, int $mois): array
    {
        return $this->sommes(
            'SELECT code_srot, sum(montant) FROM sof_reglement_ligne
             WHERE exercice_annee = :a AND mois = :m AND statut = :s AND code_srot IS NOT NULL GROUP BY code_srot ORDER BY code_srot',
            ['a' => $annee, 'm' => $mois, 's' => Ligne::RETENU],
        );
    }

    /**
     * @param array{statut?: ?string, code?: ?string, titre?: ?string, q?: ?string, motif?: ?string} $filtres
     *
     * @return array{items: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerLignes(int $annee, ?int $mois, array $filtres, int $page, int $parPage): array
    {
        $where = ['exercice_annee = :a'];
        $params = ['a' => $annee];
        if ($mois !== null) {
            $where[] = 'mois = :m';
            $params['m'] = $mois;
        }
        foreach (['statut' => 'statut', 'code' => 'code_srot', 'titre' => 'titre', 'motif' => 'motif'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null && $filtres[$cle] !== '') {
                $where[] = "$colonne = :$cle";
                $params[$cle] = (string) $filtres[$cle];
            }
        }
        if (($filtres['q'] ?? null) !== null && $filtres['q'] !== '') {
            $where[] = '(ordonnance ILIKE :q OR beneficiaire ILIKE :q OR nature ILIKE :q OR libelle_nature ILIKE :q OR numero_reglement ILIKE :q)';
            $params['q'] = '%'.addcslashes((string) $filtres['q'], '%_\\').'%';
        }
        $sqlWhere = implode(' AND ', $where);
        $resume = $this->connexion->fetchAssociative("SELECT count(*) AS nb, COALESCE(sum(montant), 0) AS montant FROM sof_reglement_ligne WHERE $sqlWhere", $params) ?: ['nb' => 0, 'montant' => 0];
        $items = $this->connexion->fetchAllAssociative(
            "SELECT * FROM sof_reglement_ligne WHERE $sqlWhere ORDER BY montant DESC, id LIMIT :limite OFFSET :decalage",
            $params + ['limite' => $parPage, 'decalage' => ($page - 1) * $parPage],
            ['limite' => ParameterType::INTEGER, 'decalage' => ParameterType::INTEGER],
        );

        return ['items' => $items, 'total' => (int) $resume['nb'], 'montant' => bcadd((string) $resume['montant'], '0', 2)];
    }

    /**
     * Montant retenu par ligne SROT et par mois de l'exercice.
     *
     * @return array<string, array<int, string>> code → mois → montant
     */
    public function retenuParCodeEtMois(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT code_srot, mois, sum(montant) AS montant FROM sof_reglement_ligne
             WHERE exercice_annee = :a AND statut = :s AND code_srot IS NOT NULL GROUP BY code_srot, mois',
            ['a' => $annee, 's' => Ligne::RETENU],
        ) as $l) {
            $out[(string) $l['code_srot']][(int) $l['mois']] = bcadd((string) $l['montant'], '0', 2);
        }

        return $out;
    }

    /**
     * Hors SROT par motif et par mois de l'exercice (mois null : tous).
     *
     * @return array<string, array<int, array{nb: int, montant: string}>> motif → mois → nombre et montant
     */
    public function horsParMotifEtMois(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT COALESCE(motif, \'\') AS motif, mois, count(*) AS nb, sum(montant) AS montant FROM sof_reglement_ligne
             WHERE exercice_annee = :a AND statut = :s GROUP BY motif, mois',
            ['a' => $annee, 's' => Ligne::HORS_SROT],
        ) as $l) {
            $out[(string) $l['motif']][(int) $l['mois']] = ['nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)];
        }

        return $out;
    }

    /**
     * Doublons de l'exercice (mois null) ou d'un mois.
     *
     * @return list<array<string, mixed>>
     */
    public function doublons(int $annee, ?int $mois): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_reglement_ligne WHERE exercice_annee = :a AND statut = :s'.($mois !== null ? ' AND mois = :m' : '').' ORDER BY date_reglement, ordonnance, numero_reglement',
            ['a' => $annee, 's' => Ligne::DOUBLON] + ($mois !== null ? ['m' => $mois] : []),
        );
    }

    /**
     * Clés présentes plusieurs fois parmi les règlements comptés du mois.
     *
     * @return list<array{cle: string, nb: int, montant: string}>
     */
    public function clesEnDouble(int $annee, int $mois): array
    {
        return array_map(static fn (array $l): array => ['cle' => (string) $l['cle'], 'nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)], $this->connexion->fetchAllAssociative(
            'SELECT cle, count(*) AS nb, sum(montant) AS montant FROM sof_reglement_ligne
             WHERE exercice_annee = :a AND mois = :m AND statut <> :d GROUP BY cle HAVING count(*) > 1 ORDER BY cle',
            ['a' => $annee, 'm' => $mois, 'd' => Ligne::DOUBLON],
        ));
    }

    /**
     * Règlements retenus par titre pour les mois donnés, avec l'identifiant de la ligne du lot.
     *
     * @param list<int> $mois
     *
     * @return array<int, array{titre: ?string, statut: string, motif: ?string, montant: string}> dc_reglement_id → ligne
     */
    public function lignesPourRapprochement(int $annee, array $mois): array
    {
        if ($mois === []) {
            return [];
        }
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT dc_reglement_id, titre, statut, motif, montant FROM sof_reglement_ligne WHERE exercice_annee = :a AND mois IN (:mois)',
            ['a' => $annee, 'mois' => $mois],
            ['mois' => ArrayParameterType::INTEGER],
        ) as $l) {
            $out[(int) $l['dc_reglement_id']] = [
                'titre' => $l['titre'] !== null ? (string) $l['titre'] : null,
                'statut' => (string) $l['statut'],
                'motif' => $l['motif'] !== null ? (string) $l['motif'] : null,
                'montant' => bcadd((string) $l['montant'], '0', 2),
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------
    // Report SROT (sof_ligne_flechee)
    // ------------------------------------------------------------------

    public function periodeId(int $annee, int $mois): ?int
    {
        $id = $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = :a AND mois = :m', ['a' => $annee, 'm' => $mois]);

        return $id === false || $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, string> code → montant fléché de la source pour le mois
     */
    public function flecheDuMois(int $annee, int $mois, string $source): array
    {
        return $this->sommes(
            'SELECT lf.rubrique_code, sum(lf.montant) FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :a AND lf.mois = :m AND lf.source_table = :s GROUP BY lf.rubrique_code ORDER BY lf.rubrique_code',
            ['a' => $annee, 'm' => $mois, 's' => $source],
        );
    }

    /**
     * Remplace le report d'un mois pour cette source seulement, sur toutes les périodes de l'exercice
     * (l'ancienne page rattachait ses lignes à la période choisie, pas à celle du mois).
     *
     * @param array<string, string> $report code → montant
     */
    public function remplacerFlechageMois(int $annee, int $mois, string $source, int $periodeId, string $sens, array $report): void
    {
        $this->connexion->executeStatement(
            'DELETE FROM sof_ligne_flechee lf USING sof_periode p WHERE lf.periode_id = p.id AND p.exercice_annee = :a AND lf.mois = :m AND lf.source_table = :s',
            ['a' => $annee, 'm' => $mois, 's' => $source],
        );
        foreach ($report as $code => $montant) {
            if (bccomp($montant, '0', 2) === 0) {
                continue;
            }
            $this->connexion->insert('sof_ligne_flechee', [
                'source_table' => $source,
                'source_id' => self::sourceId((string) $code, $annee, $mois),
                'periode_id' => $periodeId,
                'sens' => $sens,
                'rubrique_code' => (string) $code,
                'mois' => $mois,
                'montant' => $montant,
            ]);
        }
    }

    /** Identifiant d'une ligne fléchée écrite par la chaîne. */
    public static function sourceId(string $code, int $annee, int $mois): string
    {
        return sprintf('reglements:%s:%04d-%02d', $code, $annee, $mois);
    }

    /**
     * Lignes fléchées de la source qui ne viennent pas de la chaîne (ancienne page, autre traitement).
     *
     * @return array{nb: int, montant: string}
     */
    public function flecheEtranger(int $annee, string $source): array
    {
        $l = $this->connexion->fetchAssociative(
            "SELECT count(*) AS nb, COALESCE(sum(lf.montant), 0) AS montant FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :a AND lf.source_table = :s AND lf.source_id NOT LIKE 'reglements:%'",
            ['a' => $annee, 's' => $source],
        ) ?: ['nb' => 0, 'montant' => 0];

        return ['nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)];
    }

    public function transaction(callable $traitement): mixed
    {
        return $this->connexion->transactional($traitement);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<string, string>
     */
    private function sommes(string $sql, array $params): array
    {
        return array_map(static fn (mixed $m): string => bcadd((string) $m, '0', 2), $this->connexion->fetchAllKeyValue($sql, $params));
    }

    /**
     * @return array{0: string, 1: string} premier jour du mois, premier jour du mois suivant
     */
    private static function bornes(int $annee, int $mois): array
    {
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));

        return [$debut->format('Y-m-d'), $debut->modify('+1 month')->format('Y-m-d')];
    }
}
