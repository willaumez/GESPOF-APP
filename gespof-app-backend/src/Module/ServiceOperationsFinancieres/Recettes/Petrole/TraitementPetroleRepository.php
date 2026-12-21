<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Petrole;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionPetrole;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationPetrole;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lecture et écriture de la chaîne des recettes pétrolières : exécutions, opérations
 * extraites (écriture en masse, DBAL), référentiel pétrole et report dans les lignes fléchées.
 */
final class TraitementPetroleRepository
{
    /** Taille des lots d'écriture en masse (paramètres par requête < 65 535). */
    private const LOT = 500;

    /** Colonnes Oracle d'une opération, rafraîchies à chaque relance. */
    private const COLONNES_ORACLE = [
        'd_cpta', 'n_regl', 'n_op', 'compte', 'nature', 'matricule', 'tiers', 'montant', 'disponibilite',
    ];

    public function __construct(
        private readonly Connection $connexion,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function trouverExecution(\DateTimeImmutable $debut, \DateTimeImmutable $fin): ?ExecutionPetrole
    {
        return $this->em->getRepository(ExecutionPetrole::class)->findOneBy([
            'dateDebut' => $debut,
            'dateFin' => $fin,
        ]);
    }

    /**
     * Autres exécutions dont la période recoupe [début, fin] (deux exécutions ne doivent pas
     * compter deux fois les mêmes opérations).
     *
     * @return list<ExecutionPetrole>
     */
    public function executionsChevauchantes(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        /** @var list<ExecutionPetrole> $executions */
        $executions = $this->em->createQueryBuilder()
            ->select('e')
            ->from(ExecutionPetrole::class, 'e')
            ->andWhere('e.dateDebut <= :fin')
            ->andWhere('e.dateFin >= :debut')
            ->andWhere('NOT (e.dateDebut = :debut AND e.dateFin = :fin)')
            ->setParameter('debut', $debut, 'date_immutable')
            ->setParameter('fin', $fin, 'date_immutable')
            ->orderBy('e.dateDebut', 'ASC')
            ->getQuery()
            ->getResult();

        return $executions;
    }

    public function enregistrer(ExecutionPetrole $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    /**
     * Référentiel pétrole utile à la chaîne, lu en une fois.
     *
     * @return array{
     *   types: array<string, array{code: string, libelle: string, ligne_srot: ?string, ligne_srot_libelle: ?string, ordre: int, actif: bool}>,
     *   couples: list<array{compte: string, nature: ?string, type: string, libelle: string}>,
     *   societes: array<string, array{matricule: string, nom: string, nif: ?string, actif: bool, principale: ?string}>,
     *   codes_beac: array<string, string>,
     *   societes_types: list<array{type: string, matricule: string, ordre: int, valide_du: ?string, valide_au: ?string}>,
     * }
     */
    public function chargerReferentiel(): array
    {
        $types = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT t.code, t.libelle, t.ligne_srot_code, r.libelle AS ligne_srot_libelle, t.ordre, t.actif
             FROM sof_type_recette_petroliere t
             LEFT JOIN sof_rubrique_recette r ON r.code = t.ligne_srot_code
             ORDER BY t.ordre, t.code',
        ) as $l) {
            $types[(string) $l['code']] = [
                'code' => (string) $l['code'],
                'libelle' => (string) $l['libelle'],
                'ligne_srot' => self::texte($l['ligne_srot_code']),
                'ligne_srot_libelle' => self::texte($l['ligne_srot_libelle']),
                'ordre' => (int) $l['ordre'],
                'actif' => (bool) $l['actif'],
            ];
        }

        $couples = array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'nature' => self::texte($l['nature']),
            'type' => (string) $l['type_recette_code'],
            'libelle' => (string) $l['libelle'],
        ], $this->connexion->fetchAllAssociative(
            "SELECT compte, nature, type_recette_code, libelle FROM sof_compte_extraction
             WHERE famille = 'PETROLE' AND actif AND type_recette_code IS NOT NULL
             ORDER BY ordre, compte, nature",
        ));

        $societes = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT matricule, nom, champ_nif, actif, societe_principale_matricule FROM sof_societe_petroliere',
        ) as $l) {
            $societes[(string) $l['matricule']] = [
                'matricule' => (string) $l['matricule'],
                'nom' => (string) $l['nom'],
                'nif' => self::texte($l['champ_nif']),
                'actif' => (bool) $l['actif'],
                'principale' => self::texte($l['societe_principale_matricule']),
            ];
        }

        $codesBeac = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT code, type_recette_code FROM sof_code_beac WHERE type_recette_code IS NOT NULL',
        ) as $l) {
            $codesBeac[trim((string) $l['code'])] = (string) $l['type_recette_code'];
        }

        $societesTypes = array_map(static fn (array $l): array => [
            'type' => (string) $l['type_code'],
            'matricule' => (string) $l['societe_matricule'],
            'ordre' => (int) $l['ordre'],
            'valide_du' => self::texte($l['valide_du']),
            'valide_au' => self::texte($l['valide_au']),
        ], $this->connexion->fetchAllAssociative(
            'SELECT type_code, societe_matricule, ordre, valide_du, valide_au FROM sof_societe_type_petrole
             ORDER BY type_code, ordre, id',
        ));

        return [
            'types' => $types,
            'couples' => $couples,
            'societes' => $societes,
            'codes_beac' => $codesBeac,
            'societes_types' => $societesTypes,
        ];
    }

    /**
     * Remplace les opérations de l'exécution par l'extraction : insère les nouvelles, rafraîchit
     * les données Oracle des autres (décisions conservées), retire celles qu'Oracle ne renvoie plus.
     *
     * @param list<array<string, mixed>> $lignes clés : cle + COLONNES_ORACLE
     *
     * @return array{creees: int, mises_a_jour: int, retirees: int}
     */
    public function synchroniserOperations(int $executionId, array $lignes): array
    {
        $creees = 0;
        $misesAJour = 0;
        $colonnes = ['execution_id', 'cle', ...self::COLONNES_ORACLE, 'statut'];
        $miseAJour = implode(', ', array_map(
            static fn (string $c): string => $c.' = EXCLUDED.'.$c,
            self::COLONNES_ORACLE,
        ));

        $this->connexion->beginTransaction();
        try {
            foreach (array_chunk($lignes, self::LOT) as $lot) {
                $valeurs = [];
                $params = [];
                foreach ($lot as $l) {
                    $valeurs[] = '(?, ?, CAST(? AS DATE), ?, ?, ?, ?, ?, ?, CAST(? AS NUMERIC(20, 2)), ?, ?)';
                    array_push(
                        $params,
                        $executionId,
                        $l['cle'],
                        $l['d_cpta'],
                        $l['n_regl'],
                        $l['n_op'],
                        $l['compte'],
                        $l['nature'],
                        $l['matricule'],
                        $l['tiers'],
                        $l['montant'],
                        $l['disponibilite'],
                        OperationPetrole::RETENUE,
                    );
                }
                $resultat = $this->connexion->fetchFirstColumn(
                    sprintf(
                        'INSERT INTO sof_petrole_operation (%s) VALUES %s
                         ON CONFLICT (execution_id, cle) DO UPDATE SET %s
                         RETURNING (xmax = 0)',
                        implode(', ', $colonnes),
                        implode(', ', $valeurs),
                        $miseAJour,
                    ),
                    $params,
                );
                foreach ($resultat as $inseree) {
                    if ($inseree === true || $inseree === 't' || $inseree === 1 || $inseree === '1') {
                        ++$creees;
                    } else {
                        ++$misesAJour;
                    }
                }
            }

            $retirees = (int) $this->connexion->executeStatement(
                'DELETE FROM sof_petrole_operation WHERE execution_id = :id AND NOT (cle = ANY(CAST(:cles AS TEXT[])))',
                ['id' => $executionId, 'cles' => self::tableauPg(array_column($lignes, 'cle'))],
            );
            $this->connexion->commit();
        } catch (\Throwable $e) {
            $this->connexion->rollBack();
            throw $e;
        }

        return ['creees' => $creees, 'mises_a_jour' => $misesAJour, 'retirees' => $retirees];
    }

    /**
     * Opérations de l'exécution telles que le codage les lit.
     *
     * @return list<array<string, mixed>>
     */
    public function listerPourCodage(int $executionId): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT id, cle, d_cpta, n_regl, compte, nature, matricule, montant,
                    type_code, societe_matricule, statut, type_propose, beac_cle, score, doublon_de_id,
                    decision, type_decide, preuve, preuve_type, motif, doublon_annule, exceptionnelle
             FROM sof_petrole_operation WHERE execution_id = :id ORDER BY d_cpta, cle',
            ['id' => $executionId],
        );

        return array_map(static function (array $l): array {
            $l['id'] = (int) $l['id'];
            $l['score'] = $l['score'] !== null ? (int) $l['score'] : null;
            $l['doublon_de_id'] = $l['doublon_de_id'] !== null ? (int) $l['doublon_de_id'] : null;
            $l['doublon_annule'] = (bool) $l['doublon_annule'];
            $l['exceptionnelle'] = (bool) $l['exceptionnelle'];

            return $l;
        }, $lignes);
    }

    /**
     * Écrit le codage automatique (jamais les décisions de l'agent).
     *
     * @param list<array{id: int, type_code: ?string, societe_matricule: ?string, statut: string, type_propose: ?string, beac_cle: ?string, score: ?int, doublon_de_id: ?int}> $changements
     */
    public function mettreAJourCodage(array $changements): void
    {
        foreach (array_chunk($changements, self::LOT) as $lot) {
            $valeurs = [];
            $params = [];
            foreach ($lot as $c) {
                $valeurs[] = '(CAST(? AS INT), CAST(? AS VARCHAR(32)), CAST(? AS VARCHAR(32)), CAST(? AS VARCHAR(32)),'
                    .' CAST(? AS VARCHAR(32)), CAST(? AS VARCHAR(64)), CAST(? AS SMALLINT), CAST(? AS INT))';
                array_push(
                    $params,
                    $c['id'],
                    $c['type_code'],
                    $c['societe_matricule'],
                    $c['statut'],
                    $c['type_propose'],
                    $c['beac_cle'],
                    $c['score'],
                    $c['doublon_de_id'],
                );
            }
            $this->connexion->executeStatement(
                sprintf(
                    'UPDATE sof_petrole_operation o SET type_code = v.type_code, societe_matricule = v.societe_matricule,
                         statut = v.statut, type_propose = v.type_propose, beac_cle = v.beac_cle, score = v.score,
                         doublon_de_id = v.doublon_de_id
                     FROM (VALUES %s) AS v(id, type_code, societe_matricule, statut, type_propose, beac_cle, score, doublon_de_id)
                     WHERE o.id = v.id',
                    implode(', ', $valeurs),
                ),
                $params,
            );
        }
    }

    /**
     * Page d'opérations filtrée.
     *
     * @param array{statuts?: list<string>, type?: ?string, societe?: ?string, compte?: ?string, nature?: ?string, comptes?: list<string>, recherche?: ?string, doublons?: bool} $filtres
     *
     * @return array{lignes: list<array<string, mixed>>, total: int}
     */
    public function paginerOperations(int $executionId, array $filtres, int $page, int $parPage): array
    {
        $conditions = ['o.execution_id = :id'];
        $params = ['id' => $executionId];
        $types = [];

        if (($filtres['statuts'] ?? []) !== []) {
            $conditions[] = 'o.statut IN (:statuts)';
            $params['statuts'] = $filtres['statuts'];
            $types['statuts'] = ArrayParameterType::STRING;
        }
        if (($filtres['comptes'] ?? []) !== []) {
            $conditions[] = 'o.compte IN (:comptes)';
            $params['comptes'] = $filtres['comptes'];
            $types['comptes'] = ArrayParameterType::STRING;
        }
        foreach (['type' => 'o.type_code', 'societe' => 'o.societe_matricule', 'compte' => 'o.compte'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null && $filtres[$cle] !== '') {
                $conditions[] = $colonne.' = :'.$cle;
                $params[$cle] = $filtres[$cle];
            }
        }
        if (array_key_exists('nature', $filtres) && $filtres['nature'] !== null) {
            $conditions[] = $filtres['nature'] === '' ? 'o.nature IS NULL' : "ltrim(o.nature, '0') = ltrim(:nature, '0')";
            if ($filtres['nature'] !== '') {
                $params['nature'] = $filtres['nature'];
            }
        }
        if (($filtres['doublons'] ?? false) === true) {
            $conditions[] = 'o.doublon_de_id IS NOT NULL';
        }
        $recherche = trim((string) ($filtres['recherche'] ?? ''));
        if ($recherche !== '') {
            $conditions[] = "(o.n_regl ILIKE :motif OR o.tiers ILIKE :motif OR o.matricule ILIKE :motif
                OR s.nom ILIKE :motif OR o.compte ILIKE :motif OR CAST(o.montant AS TEXT) LIKE :montant)";
            $params['motif'] = '%'.addcslashes($recherche, '%_\\').'%';
            $params['montant'] = '%'.preg_replace('/[\s\x{00A0}\x{202F}]/u', '', str_replace(',', '.', $recherche)).'%';
        }

        $depuis = 'FROM sof_petrole_operation o
            LEFT JOIN sof_societe_petroliere s ON s.matricule = o.societe_matricule
            LEFT JOIN sof_petrole_operation d ON d.id = o.doublon_de_id
            WHERE '.implode(' AND ', $conditions);

        $total = (int) $this->connexion->fetchOne('SELECT count(*) '.$depuis, $params, $types);
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT o.id, o.cle, o.d_cpta, o.n_regl, o.n_op, o.compte, o.nature, o.matricule, o.tiers, o.montant,
                    o.disponibilite, o.type_code, o.societe_matricule, s.nom AS societe_nom, o.statut,
                    o.type_propose, o.beac_cle, o.score, o.decision, o.type_decide, o.preuve, o.preuve_type,
                    o.motif, o.doublon_annule, o.exceptionnelle, o.decide_par, o.decide_le,
                    d.id AS doublon_id, d.compte AS doublon_compte, d.nature AS doublon_nature,
                    d.n_regl AS doublon_n_regl, d.d_cpta AS doublon_d_cpta, d.montant AS doublon_montant,
                    d.type_code AS doublon_type '.$depuis.'
             ORDER BY o.d_cpta, o.compte, o.n_regl, o.cle
             LIMIT '.max(1, $parPage).' OFFSET '.max(0, ($page - 1) * $parPage),
            $params,
            $types,
        );

        return ['lignes' => $lignes, 'total' => $total];
    }

    /**
     * @return list<array{statut: string, nombre: int, montant: string}>
     */
    public function totauxParStatut(int $executionId): array
    {
        return array_map(static fn (array $l): array => [
            'statut' => (string) $l['statut'],
            'nombre' => (int) $l['nombre'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT statut, count(*) AS nombre, coalesce(sum(montant), 0) AS montant
             FROM sof_petrole_operation WHERE execution_id = :id GROUP BY statut',
            ['id' => $executionId],
        ));
    }

    /**
     * Lignes hors couple regroupées par compte × nature (alerte de la synthèse).
     *
     * @return list<array{compte: string, nature: ?string, nombre: int, montant: string}>
     */
    public function groupesHorsCouple(int $executionId): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'nature' => self::texte($l['nature']),
            'nombre' => (int) $l['nombre'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT compte, nature, count(*) AS nombre, sum(montant) AS montant
             FROM sof_petrole_operation WHERE execution_id = :id AND statut = :statut
             GROUP BY compte, nature ORDER BY sum(montant) DESC, compte, nature',
            ['id' => $executionId, 'statut' => OperationPetrole::HORS_COUPLE],
        ));
    }

    /**
     * Opérations visées par une décision (avec leur état avant décision, pour le journal).
     *
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function lireOperations(int $executionId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->connexion->fetchAllAssociative(
            'SELECT id, cle, compte, nature, montant, statut, type_code, type_propose, beac_cle, score,
                    decision, type_decide, preuve, preuve_type, motif, doublon_annule, exceptionnelle
             FROM sof_petrole_operation WHERE execution_id = :execution AND id IN (:ids) ORDER BY id',
            ['execution' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * @return list<int>
     */
    public function idsParStatut(int $executionId, string $statut, ?string $compte = null, ?string $nature = null, ?int $score = null): array
    {
        $sql = 'SELECT id FROM sof_petrole_operation WHERE execution_id = :execution AND statut = :statut';
        $params = ['execution' => $executionId, 'statut' => $statut];
        if ($compte !== null) {
            $sql .= ' AND compte = :compte';
            $params['compte'] = $compte;
            if ($nature === null || $nature === '') {
                $sql .= ' AND nature IS NULL';
            } else {
                $sql .= " AND ltrim(nature, '0') = ltrim(:nature, '0')";
                $params['nature'] = $nature;
            }
        }
        if ($score !== null) {
            $sql .= ' AND score = :score AND type_propose IS NOT NULL AND beac_cle IS NOT NULL';
            $params['score'] = $score;
        }

        return array_map('intval', $this->connexion->fetchFirstColumn($sql.' ORDER BY id', $params));
    }

    /**
     * Écrit une décision de l'agent sur une opération.
     *
     * @param array<string, mixed> $valeurs colonnes de décision (decision, type_decide, preuve, preuve_type, motif, doublon_annule, exceptionnelle)
     */
    public function ecrireDecision(int $id, array $valeurs, ?string $par, \DateTimeImmutable $le): void
    {
        $autorisees = ['decision', 'type_decide', 'preuve', 'preuve_type', 'motif', 'doublon_annule', 'exceptionnelle'];
        $valeurs = array_intersect_key($valeurs, array_flip($autorisees));
        $valeurs['decide_par'] = $par;
        $valeurs['decide_le'] = $le->format('Y-m-d H:i:s');
        $types = [];
        foreach (['doublon_annule', 'exceptionnelle'] as $booleen) {
            if (array_key_exists($booleen, $valeurs)) {
                $types[$booleen] = \Doctrine\DBAL\ParameterType::BOOLEAN;
            }
        }
        $this->connexion->update('sof_petrole_operation', $valeurs, ['id' => $id], $types);
    }

    /**
     * Clés OP BEAC rapprochées d'une opération non écartée.
     *
     * @return list<string>
     */
    public function beacRapproches(int $executionId): array
    {
        return $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT beac_cle FROM sof_petrole_operation
             WHERE execution_id = :id AND beac_cle IS NOT NULL AND statut NOT LIKE 'ECARTEE%'",
            ['id' => $executionId],
        );
    }

    /**
     * Montants retenus (retenues et transferts qualifiés) par type × société × mois × exceptionnelle,
     * pour une exécution ou pour toutes les exécutions d'un exercice (mois de la date comptable).
     *
     * @return list<array{type: string, societe: ?string, exceptionnelle: bool, annee: int, mois: int, montant: string}>
     */
    public function agregatsRetenus(?int $executionId, ?int $annee): array
    {
        $sql = 'SELECT o.type_code, o.societe_matricule, o.exceptionnelle,
                       CAST(EXTRACT(YEAR FROM o.d_cpta) AS INT) AS annee, CAST(EXTRACT(MONTH FROM o.d_cpta) AS INT) AS mois,
                       sum(o.montant) AS montant
                FROM sof_petrole_operation o
                WHERE o.statut IN (:statuts) AND o.type_code IS NOT NULL AND o.d_cpta IS NOT NULL';
        $params = ['statuts' => [OperationPetrole::RETENUE, OperationPetrole::QUALIFIEE]];
        $types = ['statuts' => ArrayParameterType::STRING];
        if ($executionId !== null) {
            $sql .= ' AND o.execution_id = :execution';
            $params['execution'] = $executionId;
        }
        if ($annee !== null) {
            $sql .= ' AND o.d_cpta >= :debut AND o.d_cpta < :fin';
            $params['debut'] = sprintf('%04d-01-01', $annee);
            $params['fin'] = sprintf('%04d-01-01', $annee + 1);
        }
        $sql .= ' GROUP BY 1, 2, 3, 4, 5 ORDER BY 1, 2, 4, 5';

        return array_map(static fn (array $l): array => [
            'type' => (string) $l['type_code'],
            'societe' => self::texte($l['societe_matricule']),
            'exceptionnelle' => (bool) $l['exceptionnelle'],
            'annee' => (int) $l['annee'],
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative($sql, $params, $types));
    }

    /**
     * Exécutions dont la période touche l'exercice.
     *
     * @return list<ExecutionPetrole>
     */
    public function executionsDeLExercice(int $annee): array
    {
        /** @var list<ExecutionPetrole> $executions */
        $executions = $this->em->createQueryBuilder()
            ->select('e')
            ->from(ExecutionPetrole::class, 'e')
            ->andWhere('e.dateDebut <= :fin')
            ->andWhere('e.dateFin >= :debut')
            ->setParameter('debut', new \DateTimeImmutable(sprintf('%04d-01-01', $annee)), 'date_immutable')
            ->setParameter('fin', new \DateTimeImmutable(sprintf('%04d-12-31', $annee)), 'date_immutable')
            ->orderBy('e.dateDebut', 'ASC')
            ->getQuery()
            ->getResult();

        return $executions;
    }

    /**
     * Identifiants des périodes SROT de l'exercice, par mois.
     *
     * @return array<int, int>
     */
    public function periodesParMois(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT id, mois FROM sof_periode WHERE exercice_annee = :annee',
            ['annee' => $annee],
        ) as $l) {
            $out[(int) $l['mois']] = (int) $l['id'];
        }

        return $out;
    }

    /**
     * Remplace les lignes fléchées pétrole de l'exercice (report SROT de la chaîne).
     * Les sources de l'ancienne alimentation pétrole sont retirées en même temps.
     *
     * @param list<string>                                                                                   $sources
     * @param list<array{source_id: string, periode_id: int, rubrique_code: string, mois: int, montant: string}> $lignes
     */
    public function remplacerFlechage(int $annee, string $source, array $sources, array $lignes): void
    {
        $this->connexion->beginTransaction();
        try {
            $this->connexion->executeStatement(
                'DELETE FROM sof_ligne_flechee lf USING sof_periode p
                 WHERE lf.periode_id = p.id AND p.exercice_annee = :annee AND lf.source_table IN (:sources)',
                ['annee' => $annee, 'sources' => $sources],
                ['sources' => ArrayParameterType::STRING],
            );
            foreach ($lignes as $l) {
                $this->connexion->insert('sof_ligne_flechee', [
                    'source_table' => $source,
                    'source_id' => $l['source_id'],
                    'periode_id' => $l['periode_id'],
                    'sens' => 'RECETTE',
                    'rubrique_code' => $l['rubrique_code'],
                    'mois' => $l['mois'],
                    'montant' => $l['montant'],
                ]);
            }
            $this->connexion->commit();
        } catch (\Throwable $e) {
            $this->connexion->rollBack();
            throw $e;
        }
    }

    /**
     * @param list<string> $cles
     */
    private static function tableauPg(array $cles): string
    {
        return '{'.implode(',', array_map(
            static fn (string $c): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $c).'"',
            $cles,
        )).'}';
    }

    private static function texte(mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }
}
