<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\CreditsDelegues\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Depenses\ExecutionCreditDelegue;
use App\Module\ServiceOperationsFinancieres\Entite\Depenses\OperationCreditDelegue as Operation;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleLigneCreditDelegue as Ligne;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lectures et écritures de la chaîne « Crédits délégués » : lot ig-cdel (sof_lot_import,
 * sof_ig_operation), règlements traités (sof_cdel_operation), décisions et report SROT
 * (sof_ligne_flechee). En SQL.
 */
final class TraitementCreditsDeleguesRepository
{
    /** Source des lots de crédits délégués (import F1, IgCreditsDeleguesService). */
    public const SOURCE_LOT = 'ig-cdel';

    /** Préfixe des lignes fléchées écrites par la chaîne. */
    public const PREFIXE_SOURCE_ID = 'cdel:';

    private const PAQUET = 500;

    private const COLONNES = [
        'exercice_annee', 'mois', 'lot_id', 'ig_operation_id', 'cle', 'statut', 'exercice', 'source_exercice', 'code_srot',
        'motif', 'decision_id', 'date_comptable', 'poste', 'numero_reglement', 'numero_ligne', 'numero_ad', 'reference',
        'nature', 'titre', 'disponibilite', 'beneficiaire', 'montant',
    ];

    private readonly Connection $connexion;

    public function __construct(
        private readonly EntityManagerInterface $em,
    ) {
        $this->connexion = $em->getConnection();
    }

    // ------------------------------------------------------------------ Exécution

    public function trouverExecution(int $annee): ?ExecutionCreditDelegue
    {
        return $this->em->getRepository(ExecutionCreditDelegue::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(object $entite): void
    {
        $this->em->persist($entite);
        $this->em->flush();
    }

    // ------------------------------------------------------------------ Lots

    /**
     * Lots actifs d'une source de l'exercice, le plus récent d'abord.
     *
     * @return list<array{id: int, fichier_nom: ?string, mode: ?string, date_debut: ?string, date_fin: ?string, nb_lignes: int, montant_total: string, importe_le: string}>
     */
    public function lotsActifs(int $annee, string $source = self::SOURCE_LOT): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT l.id, l.fichier_nom, l.parametres->>'mode' AS mode, l.parametres->>'date_debut' AS date_debut,
                    l.parametres->>'date_fin' AS date_fin, l.nb_lignes, l.montant_total, l.importe_le
             FROM sof_lot_import l JOIN sof_periode p ON p.id = l.periode_id
             WHERE p.exercice_annee = :a AND l.statut = 'ACTIF' AND l.parametres->>'source' = :source
             ORDER BY l.importe_le DESC, l.id DESC",
            ['a' => $annee, 'source' => $source],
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
     * Règlements du lot dont la date comptable tombe dans le mois.
     *
     * @return list<array<string, mixed>>
     */
    public function lignesLotDuMois(int $lotId, int $annee, int $mois): array
    {
        [$debut, $fin] = self::bornes($annee, $mois);

        return $this->connexion->fetchAllAssociative(
            'SELECT id, c_pca, d_cpta, n_regl, n_lig_r, l_np, c_ref1, c_ref2, m_regl, c_nop
             FROM sof_ig_operation WHERE lot_id = :lot AND d_cpta >= :debut AND d_cpta < :fin ORDER BY id',
            ['lot' => $lotId, 'debut' => $debut, 'fin' => $fin],
        );
    }

    public function totalLotDuMois(int $lotId, int $annee, int $mois): string
    {
        [$debut, $fin] = self::bornes($annee, $mois);

        return bcadd((string) ($this->connexion->fetchOne(
            'SELECT COALESCE(sum(m_regl), 0) FROM sof_ig_operation WHERE lot_id = :lot AND d_cpta >= :debut AND d_cpta < :fin',
            ['lot' => $lotId, 'debut' => $debut, 'fin' => $fin],
        ) ?: '0'), '0', 2);
    }

    public function nbSansDate(int $lotId): int
    {
        return (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_ig_operation WHERE lot_id = :lot AND d_cpta IS NULL', ['lot' => $lotId]);
    }

    // ------------------------------------------------------------------ Décisions

    /**
     * @return array<string, array{id: int, exercice: string}> clé → décision
     */
    public function decisions(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT id, cle, exercice FROM sof_cdel_decision WHERE exercice_annee = :a', ['a' => $annee]) as $d) {
            $out[(string) $d['cle']] = ['id' => (int) $d['id'], 'exercice' => (string) $d['exercice']];
        }

        return $out;
    }

    /**
     * Décisions dont le règlement n'en a plus besoin (n° d'AD maintenant conforme ou exception).
     *
     * @return list<array{cle: string, mois: int}>
     */
    public function decisionsSansObjet(int $annee): array
    {
        return array_map(static fn (array $l): array => ['cle' => (string) $l['cle'], 'mois' => (int) $l['mois']], $this->connexion->fetchAllAssociative(
            'SELECT d.cle, min(o.mois) AS mois FROM sof_cdel_decision d
             JOIN sof_cdel_operation o ON o.exercice_annee = d.exercice_annee AND o.cle = d.cle
             WHERE d.exercice_annee = :a
             GROUP BY d.id, d.cle HAVING bool_and(o.decision_id IS DISTINCT FROM d.id)
             ORDER BY d.cle',
            ['a' => $annee],
        ));
    }

    // ------------------------------------------------------------------ Règlements traités

    /**
     * @param list<array<string, mixed>> $lignes valeurs de COLONNES
     */
    public function remplacerLignes(int $annee, int $mois, array $lignes): void
    {
        $this->connexion->executeStatement('DELETE FROM sof_cdel_operation WHERE exercice_annee = :a AND mois = :m', ['a' => $annee, 'm' => $mois]);
        foreach (array_chunk($lignes, self::PAQUET) as $paquet) {
            $valeurs = [];
            $params = [];
            foreach ($paquet as $i => $l) {
                $marques = [];
                foreach (self::COLONNES as $col) {
                    $marques[] = ':'.$col.$i;
                    $params[$col.$i] = $l[$col] ?? null;
                }
                $valeurs[] = '('.implode(', ', $marques).')';
            }
            $this->connexion->executeStatement('INSERT INTO sof_cdel_operation ('.implode(', ', self::COLONNES).') VALUES '.implode(', ', $valeurs), $params);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function ligne(int $id): ?array
    {
        $l = $this->connexion->fetchAssociative('SELECT * FROM sof_cdel_operation WHERE id = :id', ['id' => $id]);

        return $l === false ? null : $l;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function lignesParIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->connexion->fetchAllAssociative('SELECT * FROM sof_cdel_operation WHERE id IN (:ids) ORDER BY id', ['ids' => $ids], ['ids' => ArrayParameterType::INTEGER]);
    }

    public function classerLigne(int $id, string $statut, string $exercice, string $source, ?string $code, ?string $motif, ?int $decisionId): void
    {
        $this->connexion->update('sof_cdel_operation', [
            'statut' => $statut,
            'exercice' => $exercice,
            'source_exercice' => $source,
            'code_srot' => $code,
            'motif' => $motif,
            'decision_id' => $decisionId,
        ], ['id' => $id]);
    }

    /**
     * @return array<string, array{nb: int, montant: string}>
     */
    public function totauxDuMois(int $annee, int $mois): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT statut, count(*) AS nb, COALESCE(sum(montant), 0) AS montant FROM sof_cdel_operation WHERE exercice_annee = :a AND mois = :m GROUP BY statut',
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
            'SELECT code_srot, sum(montant) FROM sof_cdel_operation
             WHERE exercice_annee = :a AND mois = :m AND statut = :s AND code_srot IS NOT NULL GROUP BY code_srot ORDER BY code_srot',
            ['a' => $annee, 'm' => $mois, 's' => Operation::RETENU],
        );
    }

    /**
     * @param array<string, ?string> $filtres statut, exercice, disponibilite, titre, code, motif, q
     *
     * @return array{items: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerLignes(int $annee, int $mois, array $filtres, int $page, int $parPage): array
    {
        $where = ['exercice_annee = :a', 'mois = :m'];
        $params = ['a' => $annee, 'm' => $mois];
        foreach (['statut' => 'statut', 'exercice' => 'exercice', 'disponibilite' => 'disponibilite', 'code' => 'code_srot', 'motif' => 'motif'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null && $filtres[$cle] !== '') {
                $where[] = "$colonne = :$cle";
                $params[$cle] = (string) $filtres[$cle];
            }
        }
        if (($filtres['titre'] ?? null) !== null && $filtres['titre'] !== '') {
            $where[] = 'titre = :titre';
            $params['titre'] = (int) $filtres['titre'];
        }
        if (($filtres['q'] ?? null) !== null && $filtres['q'] !== '') {
            $where[] = '(numero_ad ILIKE :q OR beneficiaire ILIKE :q OR reference ILIKE :q OR numero_reglement ILIKE :q OR poste ILIKE :q)';
            $params['q'] = '%'.addcslashes((string) $filtres['q'], '%_\\').'%';
        }
        $sqlWhere = implode(' AND ', $where);
        $resume = $this->connexion->fetchAssociative("SELECT count(*) AS nb, COALESCE(sum(montant), 0) AS montant FROM sof_cdel_operation WHERE $sqlWhere", $params) ?: ['nb' => 0, 'montant' => 0];
        $items = $this->connexion->fetchAllAssociative(
            "SELECT * FROM sof_cdel_operation WHERE $sqlWhere ORDER BY montant DESC, id LIMIT :limite OFFSET :decalage",
            $params + ['limite' => $parPage, 'decalage' => ($page - 1) * $parPage],
            ['limite' => ParameterType::INTEGER, 'decalage' => ParameterType::INTEGER],
        );

        return ['items' => $items, 'total' => (int) $resume['nb'], 'montant' => bcadd((string) $resume['montant'], '0', 2)];
    }

    /**
     * Retenu par ligne SROT, disponibilité et mois de l'exercice.
     *
     * @return array<string, array<string, array<int, string>>> code → disponibilité → mois → montant
     */
    public function retenuParCodeDisponibiliteEtMois(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            "SELECT code_srot, COALESCE(disponibilite, '') AS disponibilite, mois, sum(montant) AS montant FROM sof_cdel_operation
             WHERE exercice_annee = :a AND statut = :s AND code_srot IS NOT NULL GROUP BY code_srot, disponibilite, mois",
            ['a' => $annee, 's' => Operation::RETENU],
        ) as $l) {
            $out[(string) $l['code_srot']][(string) $l['disponibilite']][(int) $l['mois']] = bcadd((string) $l['montant'], '0', 2);
        }

        return $out;
    }

    /**
     * @return array<string, array<int, array{nb: int, montant: string}>> motif → mois → nombre et montant
     */
    public function parStatutMotifEtMois(int $annee, string $statut): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            "SELECT COALESCE(motif, '') AS motif, mois, count(*) AS nb, sum(montant) AS montant FROM sof_cdel_operation
             WHERE exercice_annee = :a AND statut = :s GROUP BY motif, mois",
            ['a' => $annee, 's' => $statut],
        ) as $l) {
            $out[(string) $l['motif']][(int) $l['mois']] = ['nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)];
        }

        return $out;
    }

    /**
     * Montants par statut, exercice et titre, mois 1 à $moisMax (bloc de l'exécution, contrôle par titre).
     *
     * @return list<array{statut: string, exercice: string, titre: int, nb: int, montant: string}>
     */
    public function parStatutExerciceTitre(int $annee, int $moisMin, int $moisMax): array
    {
        return array_map(static fn (array $l): array => [
            'statut' => (string) $l['statut'],
            'exercice' => (string) $l['exercice'],
            'titre' => (int) $l['titre'],
            'nb' => (int) $l['nb'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
        ], $this->connexion->fetchAllAssociative(
            'SELECT statut, exercice, titre, count(*) AS nb, sum(montant) AS montant FROM sof_cdel_operation
             WHERE exercice_annee = :a AND mois BETWEEN :min AND :max GROUP BY statut, exercice, titre ORDER BY exercice, titre',
            ['a' => $annee, 'min' => $moisMin, 'max' => $moisMax],
        ));
    }

    /**
     * Préfixes des n° d'AD rencontrés, mois 1 à $moisMax : préfixe (null : n° non conforme), exercice donné.
     *
     * @return list<array{prefixe: ?string, exercice: string, nb: int, montant: string}>
     */
    public function prefixes(int $annee, int $moisMax): array
    {
        return array_map(static fn (array $l): array => [
            'prefixe' => $l['prefixe'] !== null ? (string) $l['prefixe'] : null,
            'exercice' => (string) $l['exercice'],
            'nb' => (int) $l['nb'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
        ], $this->connexion->fetchAllAssociative(
            "SELECT CASE WHEN numero_ad ~ '^[0-9]{10}$' THEN substr(numero_ad, 1, 2) END AS prefixe, exercice, count(*) AS nb, sum(montant) AS montant
             FROM sof_cdel_operation WHERE exercice_annee = :a AND mois <= :max
             GROUP BY 1, exercice ORDER BY 1 DESC NULLS LAST, exercice",
            ['a' => $annee, 'max' => $moisMax],
        ));
    }

    /**
     * @return list<array{cle: string, nb: int, montant: string}>
     */
    public function clesEnDouble(int $annee, int $mois): array
    {
        return array_map(static fn (array $l): array => ['cle' => (string) $l['cle'], 'nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)], $this->connexion->fetchAllAssociative(
            'SELECT cle, count(*) AS nb, sum(montant) AS montant FROM sof_cdel_operation WHERE exercice_annee = :a AND mois = :m GROUP BY cle HAVING count(*) > 1 ORDER BY cle',
            ['a' => $annee, 'm' => $mois],
        ));
    }

    /**
     * @return array{nb: int, montant: string}
     */
    public function naturesIllisibles(int $annee, int $mois): array
    {
        $l = $this->connexion->fetchAssociative(
            'SELECT count(*) AS nb, COALESCE(sum(montant), 0) AS montant FROM sof_cdel_operation WHERE exercice_annee = :a AND mois = :m AND nature IS NULL',
            ['a' => $annee, 'm' => $mois],
        ) ?: ['nb' => 0, 'montant' => 0];

        return ['nb' => (int) $l['nb'], 'montant' => bcadd((string) $l['montant'], '0', 2)];
    }

    // ------------------------------------------------------------------ Rapprochement DC

    /**
     * Règlements retenus des crédits courants, par n° d'AD, mois 1 à $moisMax.
     *
     * @return array<string, string> n° d'AD → montant
     */
    public function courantParAd(int $annee, int $moisMax): array
    {
        return $this->sommes(
            'SELECT numero_ad, sum(montant) FROM sof_cdel_operation
             WHERE exercice_annee = :a AND mois <= :max AND statut = :s AND exercice = :e AND numero_ad IS NOT NULL GROUP BY numero_ad',
            ['a' => $annee, 'max' => $moisMax, 's' => Operation::RETENU, 'e' => Ligne::COURANT],
        );
    }

    // ------------------------------------------------------------------ Report SROT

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
     * Remplace le report d'un mois pour cette source seulement, sur toutes les périodes de l'exercice.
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
                'source_id' => sprintf('%s%s:%04d-%02d', self::PREFIXE_SOURCE_ID, $code, $annee, $mois),
                'periode_id' => $periodeId,
                'sens' => $sens,
                'rubrique_code' => (string) $code,
                'mois' => $mois,
                'montant' => $montant,
            ]);
        }
    }

    /**
     * @return array{nb: int, montant: string}
     */
    public function flecheEtranger(int $annee, string $source): array
    {
        $l = $this->connexion->fetchAssociative(
            'SELECT count(*) AS nb, COALESCE(sum(lf.montant), 0) AS montant FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :a AND lf.source_table = :s AND lf.source_id NOT LIKE :prefixe',
            ['a' => $annee, 's' => $source, 'prefixe' => self::PREFIXE_SOURCE_ID.'%'],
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
     * @return array{0: string, 1: string}
     */
    private static function bornes(int $annee, int $mois): array
    {
        $debut = new \DateTimeImmutable(sprintf('%04d-%02d-01', $annee, $mois));

        return [$debut->format('Y-m-d'), $debut->modify('+1 month')->format('Y-m-d')];
    }
}
