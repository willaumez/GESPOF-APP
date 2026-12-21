<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationFiscale as Op;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationPetrole;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lecture et écriture de la chaîne des recettes fiscales : exécutions, opérations (écriture en
 * masse, DBAL), appariements, agrégats par ligne SROT, saisies, report dans les lignes fléchées.
 * Lit aussi l'état de la chaîne pétrole, dont les opérations retenues sont écartées ici.
 */
final class TraitementFiscalRepository
{
    /** Taille des lots d'écriture en masse (paramètres par requête < 65 535). */
    private const LOT = 500;

    /** Colonnes Oracle d'une opération, rafraîchies à chaque relance. */
    private const COLONNES_ORACLE = [
        'c_pca', 'd_cpta', 'n_regl', 'n_lig_r', 'matricule', 'tiers', 'compte', 'c_typnat', 'nature',
        'montant', 'disponibilite', 'mode_reglement',
    ];

    /** Colonnes du calcul → type SQL. */
    public const COLONNES_CALCUL = [
        'statut' => 'VARCHAR(32)', 'pec_id' => 'INT', 'table_retenue' => 'VARCHAR(2)', 'nature_retenue' => 'VARCHAR(4)',
        'code_rf' => 'VARCHAR(8)', 'ligne_srot' => 'VARCHAR(10)', 'correspondance_validee' => 'BOOLEAN',
        'controle_contentieux' => 'BOOLEAN', 'mode_recouvrement' => 'VARCHAR(16)', 'anomalie' => 'VARCHAR(24)',
    ];

    /** Une prise en charge du mois suivant peut correspondre à un transfert de fin de mois. */
    private const JOURS_MOIS_SUIVANT = 31;

    public function __construct(
        private readonly Connection $connexion,
        private readonly EntityManagerInterface $em,
    ) {
    }

    // ------------------------------------------------------------------ exécutions

    public function trouverExecution(\DateTimeImmutable $debut, \DateTimeImmutable $fin): ?ExecutionFiscale
    {
        return $this->em->getRepository(ExecutionFiscale::class)->findOneBy(['dateDebut' => $debut, 'dateFin' => $fin]);
    }

    /**
     * Exécutions dont la période recoupe [début, fin], dans l'ordre des dates.
     *
     * @return list<ExecutionFiscale>
     */
    public function executionsEntre(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        /** @var list<ExecutionFiscale> $executions */
        $executions = $this->em->createQueryBuilder()
            ->select('e')
            ->from(ExecutionFiscale::class, 'e')
            ->andWhere('e.dateDebut <= :fin')
            ->andWhere('e.dateFin >= :debut')
            ->setParameter('debut', $debut, 'date_immutable')
            ->setParameter('fin', $fin, 'date_immutable')
            ->orderBy('e.dateDebut', 'ASC')
            ->getQuery()
            ->getResult();

        return $executions;
    }

    public function enregistrer(ExecutionFiscale $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    // ------------------------------------------------------------------ opérations : écriture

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
        $colonnes = ['execution_id', 'cle', ...self::COLONNES_ORACLE];
        $valeursLigne = '('.implode(', ', array_map(static fn (string $c): string => match ($c) {
            'd_cpta' => 'CAST(? AS DATE)',
            'montant' => 'CAST(? AS NUMERIC(20, 2))',
            default => '?',
        }, $colonnes)).')';
        $miseAJour = implode(', ', array_map(static fn (string $c): string => $c.' = EXCLUDED.'.$c, self::COLONNES_ORACLE));

        $this->connexion->beginTransaction();
        try {
            foreach (array_chunk($lignes, self::LOT) as $lot) {
                $params = [];
                foreach ($lot as $l) {
                    array_push($params, $executionId, $l['cle'], ...array_map(static fn (string $c): mixed => $l[$c], self::COLONNES_ORACLE));
                }
                $inserees = $this->connexion->fetchFirstColumn(
                    sprintf(
                        'INSERT INTO sof_fiscal_operation (%s) VALUES %s
                         ON CONFLICT (execution_id, cle) DO UPDATE SET %s RETURNING (xmax = 0)',
                        implode(', ', $colonnes),
                        implode(', ', array_fill(0, count($lot), $valeursLigne)),
                        $miseAJour,
                    ),
                    $params,
                );
                $nouvelles = count(array_filter($inserees, static fn (mixed $v): bool => in_array($v, [true, 't', 1, '1'], true)));
                $creees += $nouvelles;
                $misesAJour += count($inserees) - $nouvelles;
            }
            $retirees = (int) $this->connexion->executeStatement(
                'DELETE FROM sof_fiscal_operation WHERE execution_id = :id AND NOT (cle = ANY(CAST(:cles AS TEXT[])))',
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
     * Opérations de l'exécution telles que le calcul les lit (données, décisions, dernier résultat).
     *
     * @return list<array<string, mixed>>
     */
    public function listerPourCalcul(int $executionId): array
    {
        return array_map(self::typer(...), $this->connexion->fetchAllAssociative(
            'SELECT id, cle, c_pca, d_cpta, n_regl, compte, nature, matricule, montant, disponibilite, mode_reglement,
                    decision, pec_choisie, '.implode(', ', array_keys(self::COLONNES_CALCUL)).'
             FROM sof_fiscal_operation WHERE execution_id = :id ORDER BY d_cpta, id',
            ['id' => $executionId],
        ));
    }

    /**
     * Prises en charge d'autres exécutions choisies par l'agent pour un transfert de celle-ci.
     *
     * @return list<array<string, mixed>>
     */
    public function pecChoisiesAilleurs(int $executionId): array
    {
        return array_map(self::typer(...), $this->connexion->fetchAllAssociative(
            'SELECT p.id, p.cle, p.c_pca, p.d_cpta, p.n_regl, p.compte, p.nature, p.matricule, p.montant, p.disponibilite, p.mode_reglement
             FROM sof_fiscal_operation t
             JOIN sof_fiscal_operation p ON p.cle = t.pec_choisie AND p.execution_id <> t.execution_id
             WHERE t.execution_id = :id AND p.statut = :pec',
            ['id' => $executionId, 'pec' => Op::ECARTEE_PEC_TRANSFERT],
        ));
    }

    /**
     * Clés des prises en charge de cette exécution déjà prises par un transfert d'une autre.
     *
     * @return list<string>
     */
    public function pecPrisesParUneAutre(int $executionId): array
    {
        return array_map('strval', $this->connexion->fetchFirstColumn(
            'SELECT p.cle FROM sof_fiscal_operation p
             JOIN sof_fiscal_operation t ON t.pec_choisie = p.cle AND t.execution_id <> p.execution_id
             WHERE p.execution_id = :id',
            ['id' => $executionId],
        ));
    }

    /**
     * Écrit le résultat du calcul (jamais les décisions de l'agent).
     *
     * @param list<array<string, mixed>> $changements clés : id + COLONNES_CALCUL
     */
    public function mettreAJourCalcul(array $changements): void
    {
        $colonnes = array_keys(self::COLONNES_CALCUL);
        $ligne = '(CAST(? AS INT), '.implode(', ', array_map(static fn (string $t): string => 'CAST(? AS '.$t.')', self::COLONNES_CALCUL)).')';
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = v.'.$c, $colonnes));

        foreach (array_chunk($changements, self::LOT) as $lot) {
            $params = [];
            foreach ($lot as $c) {
                $params[] = $c['id'];
                foreach ($colonnes as $colonne) {
                    $params[] = is_bool($c[$colonne]) ? ($c[$colonne] ? 'true' : 'false') : $c[$colonne];
                }
            }
            $this->connexion->executeStatement(
                sprintf(
                    'UPDATE sof_fiscal_operation o SET %s FROM (VALUES %s) AS v(id, %s) WHERE o.id = v.id',
                    $affectations,
                    implode(', ', array_fill(0, count($lot), $ligne)),
                    implode(', ', $colonnes),
                ),
                $params,
            );
        }
    }

    /**
     * @param array{decision?: ?string, pec_choisie?: ?string, motif?: ?string} $valeurs
     */
    public function ecrireDecision(int $id, array $valeurs, ?string $par, \DateTimeImmutable $le): void
    {
        $valeurs = array_intersect_key($valeurs, array_flip(['decision', 'pec_choisie', 'motif']));
        $this->connexion->update(
            'sof_fiscal_operation',
            $valeurs + ['decide_par' => $par, 'decide_le' => $le->format('Y-m-d H:i:s')],
            ['id' => $id],
        );
    }

    // ------------------------------------------------------------------ opérations : lecture

    /**
     * Page d'opérations filtrée.
     *
     * @param array<string, mixed> $filtres statuts, comptes, ligne_srot, code_rf, validee, anomalie, table, nature, decidees, recherche
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerOperations(int $executionId, array $filtres, string $ordre, int $page, int $parPage): array
    {
        $conditions = ['o.execution_id = :id'];
        $params = ['id' => $executionId];
        $types = [];
        foreach (['statuts' => 'o.statut', 'comptes' => 'o.compte'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null) {
                $conditions[] = $filtres[$cle] === [] ? '1 = 0' : $colonne.' IN (:'.$cle.')';
                $params[$cle] = $filtres[$cle];
                $types[$cle] = ArrayParameterType::STRING;
            }
        }
        foreach (['ligne_srot' => 'o.ligne_srot', 'code_rf' => 'o.code_rf', 'anomalie' => 'o.anomalie', 'table' => 'o.table_retenue', 'nature' => 'o.nature_retenue'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null) {
                $conditions[] = $colonne.' = :'.$cle;
                $params[$cle] = $filtres[$cle];
            }
        }
        if (($filtres['validee'] ?? null) !== null) {
            $conditions[] = 'o.statut = \''.Op::RETENUE.'\' AND o.correspondance_validee = '.($filtres['validee'] ? 'true' : 'false');
        }
        if (($filtres['controle'] ?? false) === true) {
            $conditions[] = 'o.controle_contentieux = true';
        }
        if (($filtres['decidees'] ?? false) === true) {
            $conditions[] = '(o.decision IS NOT NULL OR o.pec_choisie IS NOT NULL)';
        }
        $this->filtreRecherche($conditions, $params, (string) ($filtres['recherche'] ?? ''));

        return $this->page($conditions, $params, $types, $ordre, $page, $parPage);
    }

    /**
     * Transferts retenus, appariés ou sans prise en charge.
     *
     * @param list<string> $comptesTransfert
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerTransferts(int $executionId, array $comptesTransfert, bool $apparies, string $recherche, int $page, int $parPage): array
    {
        $conditions = [
            'o.execution_id = :id',
            'o.statut = :retenue',
            $comptesTransfert === [] ? '1 = 0' : 'o.compte IN (:comptes)',
            $apparies ? 'o.pec_id IS NOT NULL' : 'o.pec_id IS NULL',
        ];
        $params = ['id' => $executionId, 'retenue' => Op::RETENUE, 'comptes' => $comptesTransfert];
        $this->filtreRecherche($conditions, $params, $recherche);

        return $this->page($conditions, $params, ['comptes' => ArrayParameterType::STRING], 'o.montant DESC, o.d_cpta, o.id', $page, $parPage);
    }

    /**
     * Prises en charge libres de même matricule et même montant que des transferts : celles de
     * l'exécution, et celles du mois suivant s'il est extrait.
     *
     * @param list<array{id: int, matricule: ?string, montant: string}> $transferts
     *
     * @return array<int, list<array<string, mixed>>> par identifiant de transfert
     */
    public function candidats(ExecutionFiscale $execution, array $transferts): array
    {
        $ids = array_column(array_filter($transferts, static fn (array $t): bool => ($t['matricule'] ?? '') !== ''), 'id');
        if ($ids === []) {
            return [];
        }
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT t.id AS transfert_id, p.id, p.cle, p.c_pca, p.d_cpta, p.n_regl, p.compte, p.nature, p.matricule, p.tiers,
                    p.montant, p.mode_reglement, (p.execution_id <> t.execution_id) AS mois_suivant
             FROM sof_fiscal_operation t
             JOIN sof_fiscal_operation p ON p.matricule = t.matricule AND p.montant = t.montant AND p.statut = :pec
             JOIN sof_fiscal_execution e ON e.id = p.execution_id
             WHERE t.id IN (:ids)
               AND (e.id = :execution OR (e.date_debut > CAST(:fin AS DATE) AND e.date_debut <= CAST(:fin AS DATE) + '.self::JOURS_MOIS_SUIVANT.'))
               AND NOT EXISTS (SELECT 1 FROM sof_fiscal_operation x WHERE x.pec_id = p.id)
             ORDER BY p.d_cpta, p.id',
            [
                'pec' => Op::ECARTEE_PEC_TRANSFERT,
                'ids' => $ids,
                'execution' => $execution->getId(),
                'fin' => $execution->getDateFin()->format('Y-m-d'),
            ],
            ['ids' => ArrayParameterType::INTEGER],
        ) as $l) {
            $transfert = (int) $l['transfert_id'];
            unset($l['transfert_id']);
            $l['id'] = (int) $l['id'];
            $l['mois_suivant'] = (bool) $l['mois_suivant'];
            $out[$transfert][] = $l;
        }

        return $out;
    }

    /**
     * Opérations visées par une décision (état avant décision, pour le journal).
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

        return array_map(self::typer(...), $this->connexion->fetchAllAssociative(
            'SELECT id, cle, compte, d_cpta, matricule, montant, statut, pec_id, decision, pec_choisie, motif
             FROM sof_fiscal_operation WHERE execution_id = :execution AND id IN (:ids) ORDER BY id',
            ['execution' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        ));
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
            'SELECT statut, count(*) AS nombre, sum(montant) AS montant FROM sof_fiscal_operation WHERE execution_id = :id GROUP BY statut',
            ['id' => $executionId],
        ));
    }

    /**
     * Opérations retenues à vérifier, par anomalie, nature et validation de la correspondance.
     *
     * @return list<array{anomalie: ?string, table: ?string, nature: ?string, code_rf: ?string, ligne_srot: ?string, validee: bool, nombre: int, montant: string}>
     */
    public function retenuesParNature(int $executionId): array
    {
        return array_map(static fn (array $l): array => [
            'anomalie' => $l['anomalie'] !== null ? (string) $l['anomalie'] : null,
            'table' => $l['table_retenue'] !== null ? (string) $l['table_retenue'] : null,
            'nature' => $l['nature_retenue'] !== null ? (string) $l['nature_retenue'] : null,
            'code_rf' => $l['code_rf'] !== null ? (string) $l['code_rf'] : null,
            'ligne_srot' => $l['ligne_srot'] !== null ? (string) $l['ligne_srot'] : null,
            'validee' => (bool) $l['correspondance_validee'],
            'nombre' => (int) $l['nombre'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT anomalie, table_retenue, nature_retenue, code_rf, ligne_srot, correspondance_validee, count(*) AS nombre, sum(montant) AS montant
             FROM sof_fiscal_operation WHERE execution_id = :id AND statut = :retenue
             GROUP BY 1, 2, 3, 4, 5, 6 ORDER BY sum(montant) DESC',
            ['id' => $executionId, 'retenue' => Op::RETENUE],
        ));
    }

    /**
     * Retenues de certains comptes, et retenues marquées « contrôle ou contentieux ».
     *
     * @param list<string> $comptes
     *
     * @return array{comptes: array{nombre: int, montant: string}, controles: array{nombre: int, montant: string}}
     */
    public function retenuesMarquees(int $executionId, array $comptes): array
    {
        $l = $this->connexion->fetchAssociative(
            'SELECT count(*) FILTER (WHERE compte IN (:comptes)) AS n1, coalesce(sum(montant) FILTER (WHERE compte IN (:comptes)), 0) AS m1,
                    count(*) FILTER (WHERE controle_contentieux) AS n2, coalesce(sum(montant) FILTER (WHERE controle_contentieux), 0) AS m2
             FROM sof_fiscal_operation WHERE execution_id = :id AND statut = :retenue',
            ['id' => $executionId, 'retenue' => Op::RETENUE, 'comptes' => $comptes === [] ? ['-'] : $comptes],
            ['comptes' => ArrayParameterType::STRING],
        ) ?: [];

        return [
            'comptes' => ['nombre' => (int) ($l['n1'] ?? 0), 'montant' => (string) ($l['m1'] ?? '0')],
            'controles' => ['nombre' => (int) ($l['n2'] ?? 0), 'montant' => (string) ($l['m2'] ?? '0')],
        ];
    }

    // ------------------------------------------------------------------ chaîne pétrole

    /**
     * État de la chaîne pétrole sur la période : numéros de règlement retenus (à écarter des
     * impôts), opérations encore à qualifier, et période entièrement extraite ou non.
     *
     * @return array{n_regl: list<string>, couverte: bool, a_qualifier: array{nombre: int, montant: string}}
     */
    public function etatPetrole(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $params = ['debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')];
        $nRegl = array_map('strval', $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT n_regl FROM sof_petrole_operation
             WHERE statut IN (:statuts) AND d_cpta BETWEEN :debut AND :fin AND n_regl IS NOT NULL AND n_regl <> '' ORDER BY n_regl",
            $params + ['statuts' => [OperationPetrole::RETENUE, OperationPetrole::QUALIFIEE]],
            ['statuts' => ArrayParameterType::STRING],
        ));
        $aQualifier = $this->connexion->fetchAssociative(
            'SELECT count(*) AS nombre, coalesce(sum(montant), 0) AS montant FROM sof_petrole_operation
             WHERE statut = :statut AND d_cpta BETWEEN :debut AND :fin',
            $params + ['statut' => OperationPetrole::A_QUALIFIER],
        ) ?: [];

        // Jours de la période sans exécution pétrole.
        $couvertJusquA = $debut->modify('-1 day');
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT date_debut, date_fin FROM sof_petrole_execution
             WHERE date_debut <= :fin AND date_fin >= :debut AND extrait_le IS NOT NULL ORDER BY date_debut',
            $params,
        ) as $e) {
            if (new \DateTimeImmutable((string) $e['date_debut']) <= $couvertJusquA->modify('+1 day')) {
                $couvertJusquA = max($couvertJusquA, new \DateTimeImmutable((string) $e['date_fin']));
            }
        }

        return [
            'n_regl' => $nRegl,
            'couverte' => $couvertJusquA >= $fin,
            'a_qualifier' => ['nombre' => (int) ($aQualifier['nombre'] ?? 0), 'montant' => (string) ($aQualifier['montant'] ?? '0')],
        ];
    }

    // ------------------------------------------------------------------ état Impôts et report SROT

    /**
     * Montants retenus d'un exercice, toutes exécutions confondues.
     *
     * @return list<array{ligne_srot: ?string, code_rf: ?string, table: ?string, nature: ?string, mois: int, montant: string}>
     */
    public function agregatsRetenus(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'ligne_srot' => $l['ligne_srot'] !== null ? (string) $l['ligne_srot'] : null,
            'code_rf' => $l['code_rf'] !== null ? (string) $l['code_rf'] : null,
            'table' => $l['table_retenue'] !== null ? (string) $l['table_retenue'] : null,
            'nature' => $l['nature_retenue'] !== null ? (string) $l['nature_retenue'] : null,
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT ligne_srot, code_rf, table_retenue, nature_retenue, CAST(EXTRACT(MONTH FROM d_cpta) AS INT) AS mois, sum(montant) AS montant
             FROM sof_fiscal_operation WHERE statut = :retenue AND d_cpta >= :debut AND d_cpta < :fin
             GROUP BY 1, 2, 3, 4, 5 ORDER BY 1, 2, 3, 4, 5',
            ['retenue' => Op::RETENUE] + self::bornes($annee),
        ));
    }

    /**
     * Retenues par mode de recouvrement et par mois.
     *
     * @return list<array{mode: ?string, mois: int, montant: string}>
     */
    public function retenuesParMode(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'mode' => $l['mode'] !== null ? (string) $l['mode'] : null,
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT mode_recouvrement AS mode, CAST(EXTRACT(MONTH FROM d_cpta) AS INT) AS mois, sum(montant) AS montant
             FROM sof_fiscal_operation WHERE statut = :retenue AND d_cpta >= :debut AND d_cpta < :fin GROUP BY 1, 2',
            ['retenue' => Op::RETENUE] + self::bornes($annee),
        ));
    }

    /**
     * Fichier DGI importé, par mode et par mois.
     *
     * @return list<array{mode: string, mois: int, montant: string}>
     */
    public function dgiParMode(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'mode' => (string) $l['mode'],
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT r.mode, p.mois, sum(r.montant) AS montant FROM sof_recette_fiscale_mode r
             JOIN sof_periode p ON p.id = r.periode_id WHERE p.exercice_annee = :annee GROUP BY 1, 2',
            ['annee' => $annee],
        ));
    }

    /**
     * Fichier DGI importé, par ligne SROT et par mois.
     *
     * @return list<array{ligne_srot: string, mois: int, montant: string}>
     */
    public function dgiParLigne(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'ligne_srot' => (string) $l['rubrique_code'],
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT r.rubrique_code, p.mois, sum(r.montant) AS montant FROM sof_recette_fiscale_mode r
             JOIN sof_periode p ON p.id = r.periode_id WHERE p.exercice_annee = :annee GROUP BY 1, 2 ORDER BY 1, 2',
            ['annee' => $annee],
        ));
    }

    /**
     * Remplace le contenu du fichier DGI pour les mois donnés.
     *
     * @param list<int>                                                                                  $mois
     * @param list<array{periode_id: int, mois: int, ligne_srot: string, mode: string, montant: string}> $lignes
     */
    public function remplacerFichierDgi(int $annee, array $mois, array $lignes): void
    {
        $this->connexion->transactional(static function (Connection $connexion) use ($annee, $mois, $lignes): void {
            $connexion->executeStatement(
                'DELETE FROM sof_recette_fiscale_mode WHERE periode_id IN (SELECT id FROM sof_periode WHERE exercice_annee = :annee AND mois IN (:mois))',
                ['annee' => $annee, 'mois' => $mois],
                ['mois' => ArrayParameterType::INTEGER],
            );
            foreach ($lignes as $l) {
                $connexion->insert('sof_recette_fiscale_mode', [
                    'periode_id' => $l['periode_id'], 'rubrique_code' => $l['ligne_srot'], 'mode' => $l['mode'], 'montant' => $l['montant'],
                ]);
            }
        });
    }

    /**
     * Montants du RD Model (AUTO + MANUEL), par code et par mois.
     *
     * @return array<string, array<int, string>>
     */
    public function montantsRdModel(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            "SELECT rubrique_code, mois, sum(montant) AS montant FROM sof_montant_mensuel
             WHERE exercice_annee = :annee AND origine IN ('AUTO', 'MANUEL') GROUP BY 1, 2",
            ['annee' => $annee],
        ) as $l) {
            $out[(string) $l['rubrique_code']][(int) $l['mois']] = (string) $l['montant'];
        }

        return $out;
    }

    /**
     * Mois où une saisie manuelle subsiste sur une ligne des impôts (non reprise par la migration).
     *
     * @param list<string> $codes
     *
     * @return list<int>
     */
    public function moisAvecSaisieManuelle(int $annee, array $codes): array
    {
        return $codes === [] ? [] : array_map('intval', $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT mois FROM sof_montant_mensuel
             WHERE exercice_annee = :annee AND origine = 'MANUEL' AND montant <> 0 AND rubrique_code IN (:codes) ORDER BY mois",
            ['annee' => $annee, 'codes' => $codes],
            ['codes' => ArrayParameterType::STRING],
        ));
    }

    /**
     * @return list<array{mois: int, ligne_srot: string, genre: string, montant: string, motif: ?string, saisi_par: ?string, saisi_le: string}>
     */
    public function saisies(int $annee, ?string $genre = null): array
    {
        return array_map(static fn (array $l): array => [
            'mois' => (int) $l['mois'],
            'ligne_srot' => (string) $l['ligne_srot'],
            'genre' => (string) $l['genre'],
            'montant' => (string) $l['montant'],
            'motif' => $l['motif'] !== null ? (string) $l['motif'] : null,
            'saisi_par' => $l['saisi_par'] !== null ? (string) $l['saisi_par'] : null,
            'saisi_le' => (string) $l['saisi_le'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_fiscal_saisie WHERE exercice_annee = :annee'.($genre !== null ? ' AND genre = :genre' : '').' ORDER BY mois, ligne_srot, genre',
            ['annee' => $annee] + ($genre !== null ? ['genre' => $genre] : []),
        ));
    }

    /** Écrit une saisie ; montant null : la supprime. */
    public function ecrireSaisie(int $annee, int $mois, string $ligne, string $genre, ?string $montant, ?string $motif, ?string $par, \DateTimeImmutable $le): void
    {
        $cle = ['exercice_annee' => $annee, 'mois' => $mois, 'ligne_srot' => $ligne, 'genre' => $genre];
        if ($montant === null) {
            $this->connexion->delete('sof_fiscal_saisie', $cle);

            return;
        }
        $this->connexion->executeStatement(
            'INSERT INTO sof_fiscal_saisie (exercice_annee, mois, ligne_srot, genre, montant, motif, saisi_par, saisi_le)
             VALUES (:exercice_annee, :mois, :ligne_srot, :genre, :montant, :motif, :par, :le)
             ON CONFLICT (exercice_annee, mois, ligne_srot, genre)
             DO UPDATE SET montant = EXCLUDED.montant, motif = EXCLUDED.motif, saisi_par = EXCLUDED.saisi_par, saisi_le = EXCLUDED.saisi_le',
            $cle + ['montant' => $montant, 'motif' => $motif, 'par' => $par, 'le' => $le->format('Y-m-d H:i:s')],
        );
    }

    /**
     * Identifiants des périodes SROT de l'exercice, par mois.
     *
     * @return array<int, int>
     */
    public function periodesParMois(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT id, mois FROM sof_periode WHERE exercice_annee = :annee', ['annee' => $annee]) as $l) {
            $out[(int) $l['mois']] = (int) $l['id'];
        }

        return $out;
    }

    /**
     * Remplace les lignes fléchées des impôts de l'exercice (report SROT de la chaîne).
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
                $this->connexion->insert('sof_ligne_flechee', ['source_table' => $source, 'sens' => 'RECETTE'] + $l);
            }
            $this->connexion->commit();
        } catch (\Throwable $e) {
            $this->connexion->rollBack();
            throw $e;
        }
    }

    // ------------------------------------------------------------------ outils

    /**
     * @param list<string>         $conditions
     * @param array<string, mixed> $params
     * @param array<string, mixed> $types
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    private function page(array $conditions, array $params, array $types, string $ordre, int $page, int $parPage): array
    {
        $where = implode(' AND ', $conditions);
        $resume = $this->connexion->fetchAssociative(
            'SELECT count(*) AS total, coalesce(sum(o.montant), 0) AS montant FROM sof_fiscal_operation o WHERE '.$where,
            $params,
            $types,
        ) ?: [];
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT o.*, p.cle AS pec_cle, p.compte AS pec_compte, p.d_cpta AS pec_d_cpta, p.n_regl AS pec_n_regl, p.c_pca AS pec_c_pca,
                    p.table_retenue AS pec_table, p.nature AS pec_nature, p.execution_id AS pec_execution_id
             FROM sof_fiscal_operation o LEFT JOIN sof_fiscal_operation p ON p.id = o.pec_id
             WHERE '.$where.' ORDER BY '.$ordre.sprintf(' LIMIT %d OFFSET %d', max(1, $parPage), max(0, ($page - 1) * $parPage)),
            $params,
            $types,
        );

        return [
            'lignes' => array_map(self::typer(...), $lignes),
            'total' => (int) ($resume['total'] ?? 0),
            'montant' => (string) ($resume['montant'] ?? '0'),
        ];
    }

    /**
     * Matricule, nom, n° de règlement, compte ou montant.
     *
     * @param list<string>         $conditions
     * @param array<string, mixed> $params
     */
    private function filtreRecherche(array &$conditions, array &$params, string $recherche): void
    {
        $recherche = trim($recherche);
        if ($recherche === '') {
            return;
        }
        $conditions[] = '(o.matricule ILIKE :motif OR o.tiers ILIKE :motif OR o.n_regl ILIKE :motif OR o.compte ILIKE :motif OR CAST(o.montant AS TEXT) LIKE :montant)';
        $params['motif'] = '%'.addcslashes($recherche, '%_\\').'%';
        $params['montant'] = '%'.preg_replace('/[\s\x{00A0}\x{202F}]/u', '', str_replace(',', '.', $recherche)).'%';
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array<string, mixed>
     */
    private static function typer(array $l): array
    {
        $l['id'] = (int) $l['id'];
        if (array_key_exists('pec_id', $l)) {
            $l['pec_id'] = $l['pec_id'] !== null ? (int) $l['pec_id'] : null;
        }
        foreach (['correspondance_validee', 'controle_contentieux'] as $booleen) {
            if (array_key_exists($booleen, $l)) {
                $l[$booleen] = (bool) $l[$booleen];
            }
        }

        return $l;
    }

    /**
     * @return array{debut: string, fin: string}
     */
    private static function bornes(int $annee): array
    {
        return ['debut' => sprintf('%04d-01-01', $annee), 'fin' => sprintf('%04d-01-01', $annee + 1)];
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
}
