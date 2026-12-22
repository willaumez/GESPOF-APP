<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionDouane;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationDouane;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Lecture et écriture de la chaîne des recettes douanières : exécutions, lignes extraites
 * (écriture en masse, DBAL), agrégats par compte et par mois, report dans les lignes fléchées.
 *
 * Le mois d'une ligne est celui de sa date d'encaissement retenue, sinon de sa date comptable.
 */
final class TraitementDouaneRepository
{
    /** Taille des lots d'écriture en masse (paramètres par requête < 65 535). */
    private const LOT = 500;

    /** Colonnes Oracle d'une ligne, rafraîchies à chaque relance. */
    private const COLONNES_ORACLE = [
        'nature', 'compte', 'd_cpta', 'poste', 'n_regl', 'n_op', 'c_nat', 'matricule', 'libelle',
        'disponibilite', 'nb_lignes', 'montant',
    ];

    /** Date qui donne le mois d'une ligne. */
    private const DATE_EFFECTIVE = 'coalesce(o.date_encaissement, o.d_cpta)';

    public function __construct(
        private readonly Connection $connexion,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function trouverExecution(\DateTimeImmutable $debut, \DateTimeImmutable $fin): ?ExecutionDouane
    {
        return $this->em->getRepository(ExecutionDouane::class)->findOneBy([
            'dateDebut' => $debut,
            'dateFin' => $fin,
        ]);
    }

    /**
     * Autres exécutions dont la période recoupe [début, fin] (les mêmes opérations ne doivent
     * pas être comptées deux fois).
     *
     * @return list<ExecutionDouane>
     */
    public function executionsChevauchantes(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        /** @var list<ExecutionDouane> $executions */
        $executions = $this->em->createQueryBuilder()
            ->select('e')
            ->from(ExecutionDouane::class, 'e')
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

    /**
     * Exécutions dont la période touche l'exercice.
     *
     * @return list<ExecutionDouane>
     */
    public function executionsDeLExercice(int $annee): array
    {
        /** @var list<ExecutionDouane> $executions */
        $executions = $this->em->createQueryBuilder()
            ->select('e')
            ->from(ExecutionDouane::class, 'e')
            ->andWhere('e.dateDebut <= :fin')
            ->andWhere('e.dateFin >= :debut')
            ->setParameter('debut', new \DateTimeImmutable(sprintf('%04d-01-01', $annee)), 'date_immutable')
            ->setParameter('fin', new \DateTimeImmutable(sprintf('%04d-12-31', $annee)), 'date_immutable')
            ->orderBy('e.dateDebut', 'ASC')
            ->getQuery()
            ->getResult();

        return $executions;
    }

    public function enregistrer(ExecutionDouane $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    /**
     * Remplace les lignes de l'exécution par l'extraction : insère les nouvelles, rafraîchit les
     * données Oracle des autres (corrections conservées), retire celles qu'Oracle ne renvoie plus.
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
                    $valeurs[] = '(?, ?, ?, ?, CAST(? AS DATE), ?, ?, ?, ?, ?, ?, ?, CAST(? AS INT), CAST(? AS NUMERIC(20, 2)), ?)';
                    array_push(
                        $params,
                        $executionId,
                        $l['cle'],
                        $l['nature'],
                        $l['compte'],
                        $l['d_cpta'],
                        $l['poste'],
                        $l['n_regl'],
                        $l['n_op'],
                        $l['c_nat'],
                        $l['matricule'],
                        $l['libelle'],
                        $l['disponibilite'],
                        $l['nb_lignes'],
                        $l['montant'],
                        OperationDouane::RETENUE,
                    );
                }
                $resultat = $this->connexion->fetchFirstColumn(
                    sprintf(
                        'INSERT INTO sof_douane_operation (%s) VALUES %s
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
                'DELETE FROM sof_douane_operation WHERE execution_id = :id AND NOT (cle = ANY(CAST(:cles AS TEXT[])))',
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
     * Page de lignes filtrée.
     *
     * @param array{nature?: ?string, comptes?: ?list<string>, statut?: ?string, disponibilite?: ?string, corrigees?: bool, recherche?: ?string} $filtres
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerOperations(int $executionId, array $filtres, int $page, int $parPage): array
    {
        ['depuis' => $depuis, 'params' => $params, 'types' => $types] = $this->conditionsOperations($executionId, $filtres);
        $resume = $this->connexion->fetchAssociative('SELECT count(*) AS total, coalesce(sum(o.montant), 0) AS montant '.$depuis, $params, $types);
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT o.id, o.cle, o.nature, o.compte, o.d_cpta, o.poste, o.n_regl, o.n_op, o.c_nat, o.matricule,
                    o.libelle, o.disponibilite, o.nb_lignes, o.montant, o.statut, o.date_encaissement, o.motif,
                    o.decide_par, o.decide_le '.$depuis.'
             ORDER BY o.d_cpta, o.compte, o.poste, o.n_regl, o.cle
             LIMIT '.max(1, $parPage).' OFFSET '.max(0, ($page - 1) * $parPage),
            $params,
            $types,
        );

        return [
            'lignes' => $lignes,
            'total' => (int) ($resume['total'] ?? 0),
            'montant' => (string) ($resume['montant'] ?? '0'),
        ];
    }

    /**
     * Totaux par compte (même filtres que la pagination) — pour la vue synthèse Hors RUSID.
     *
     * @param array<string, mixed> $filtres
     *
     * @return array{lignes: list<array{compte: string, nombre: int, montant: string}>, total_operations: int, montant: string}
     */
    public function agregerParCompte(int $executionId, array $filtres): array
    {
        ['depuis' => $depuis, 'params' => $params, 'types' => $types] = $this->conditionsOperations($executionId, $filtres);
        $resume = $this->connexion->fetchAssociative('SELECT count(*) AS total, coalesce(sum(o.montant), 0) AS montant '.$depuis, $params, $types);
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT o.compte, count(*) AS nombre, coalesce(sum(o.montant), 0) AS montant '.$depuis.'
             GROUP BY o.compte
             ORDER BY o.compte',
            $params,
            $types,
        );

        return [
            'lignes' => array_map(static fn (array $l): array => [
                'compte' => (string) $l['compte'],
                'nombre' => (int) $l['nombre'],
                'montant' => (string) $l['montant'],
            ], $lignes),
            'total_operations' => (int) ($resume['total'] ?? 0),
            'montant' => (string) ($resume['montant'] ?? '0'),
        ];
    }

    /**
     * @param array<string, mixed> $filtres
     *
     * @return array{depuis: string, params: array<string, mixed>, types: array<string, mixed>}
     */
    private function conditionsOperations(int $executionId, array $filtres): array
    {
        $conditions = ['o.execution_id = :id'];
        $params = ['id' => $executionId];
        $types = [];

        foreach (['nature' => 'o.nature', 'statut' => 'o.statut', 'disponibilite' => 'o.disponibilite'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null && $filtres[$cle] !== '') {
                $conditions[] = $colonne.' = :'.$cle;
                $params[$cle] = $filtres[$cle];
            }
        }
        if (($filtres['comptes'] ?? null) !== null) {
            $conditions[] = $filtres['comptes'] === [] ? '1 = 0' : 'o.compte IN (:comptes)';
            $params['comptes'] = $filtres['comptes'];
            $types['comptes'] = ArrayParameterType::STRING;
        }
        if (($filtres['corrigees'] ?? false) === true) {
            $conditions[] = "(o.date_encaissement IS NOT NULL OR o.statut <> 'RETENUE')";
        }
        $recherche = trim((string) ($filtres['recherche'] ?? ''));
        if ($recherche !== '') {
            $conditions[] = "(o.n_regl ILIKE :motif OR o.n_op ILIKE :motif OR o.libelle ILIKE :motif OR o.matricule ILIKE :motif
                OR o.compte ILIKE :motif OR o.poste ILIKE :motif OR CAST(o.montant AS TEXT) LIKE :montant)";
            $params['motif'] = '%'.addcslashes($recherche, '%_\\').'%';
            $params['montant'] = '%'.preg_replace('/[\s\x{00A0}\x{202F}]/u', '', str_replace(',', '.', $recherche)).'%';
        }

        return [
            'depuis' => 'FROM sof_douane_operation o WHERE '.implode(' AND ', $conditions),
            'params' => $params,
            'types' => $types,
        ];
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
             FROM sof_douane_operation WHERE execution_id = :id GROUP BY statut',
            ['id' => $executionId],
        ));
    }

    /**
     * Lignes retenues dont le mois tombe dans [début, fin], toutes exécutions, par compte.
     *
     * @return array<string, array{nombre: int, montant: string}>
     */
    public function retenuesParCompte(\DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT o.compte, sum(o.nb_lignes) AS nombre, sum(o.montant) AS montant
             FROM sof_douane_operation o
             WHERE o.statut = :retenue AND '.self::DATE_EFFECTIVE.' BETWEEN :debut AND :fin
             GROUP BY o.compte',
            ['retenue' => OperationDouane::RETENUE, 'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')],
        ) as $l) {
            $out[(string) $l['compte']] = ['nombre' => (int) $l['nombre'], 'montant' => (string) $l['montant']];
        }

        return $out;
    }

    /**
     * Corrections de date : lignes de l'exécution reportées hors de sa période, et lignes
     * d'autres exécutions rattachées à cette période.
     *
     * @return array{sorties: array{nombre: int, montant: string}, entrees: array{nombre: int, montant: string}}
     */
    public function correctionsDeDate(int $executionId, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        $params = ['id' => $executionId, 'retenue' => OperationDouane::RETENUE, 'debut' => $debut->format('Y-m-d'), 'fin' => $fin->format('Y-m-d')];
        $sorties = $this->connexion->fetchAssociative(
            'SELECT count(*) AS nombre, coalesce(sum(montant), 0) AS montant FROM sof_douane_operation
             WHERE execution_id = :id AND statut = :retenue AND date_encaissement IS NOT NULL
               AND date_encaissement NOT BETWEEN :debut AND :fin',
            $params,
        );
        $entrees = $this->connexion->fetchAssociative(
            'SELECT count(*) AS nombre, coalesce(sum(montant), 0) AS montant FROM sof_douane_operation
             WHERE execution_id <> :id AND statut = :retenue AND date_encaissement BETWEEN :debut AND :fin',
            $params,
        );

        return [
            'sorties' => ['nombre' => (int) ($sorties['nombre'] ?? 0), 'montant' => (string) ($sorties['montant'] ?? '0')],
            'entrees' => ['nombre' => (int) ($entrees['nombre'] ?? 0), 'montant' => (string) ($entrees['montant'] ?? '0')],
        ];
    }

    /**
     * Lignes visées par une décision (état avant décision, pour le journal).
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
            'SELECT id, cle, nature, compte, d_cpta, montant, statut, date_encaissement, motif
             FROM sof_douane_operation WHERE execution_id = :execution AND id IN (:ids) ORDER BY id',
            ['execution' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * Écrit une correction de l'agent sur une ligne.
     *
     * @param array{statut?: string, date_encaissement?: ?string, motif?: ?string} $valeurs
     */
    public function ecrireDecision(int $id, array $valeurs, ?string $par, \DateTimeImmutable $le): void
    {
        $valeurs = array_intersect_key($valeurs, array_flip(['statut', 'date_encaissement', 'motif']));
        $valeurs['decide_par'] = $par;
        $valeurs['decide_le'] = $le->format('Y-m-d H:i:s');
        $this->connexion->update('sof_douane_operation', $valeurs, ['id' => $id]);
    }

    /**
     * Montants retenus par compte et par mois d'un exercice, toutes exécutions confondues.
     *
     * @return list<array{compte: string, mois: int, montant: string}>
     */
    public function agregatsRetenus(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT o.compte, CAST(EXTRACT(MONTH FROM '.self::DATE_EFFECTIVE.') AS INT) AS mois, sum(o.montant) AS montant
             FROM sof_douane_operation o
             WHERE o.statut = :retenue AND '.self::DATE_EFFECTIVE.' >= :debut AND '.self::DATE_EFFECTIVE.' < :fin
             GROUP BY 1, 2 ORDER BY 1, 2',
            ['retenue' => OperationDouane::RETENUE, 'debut' => sprintf('%04d-01-01', $annee), 'fin' => sprintf('%04d-01-01', $annee + 1)],
        ));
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
     * Remplace les lignes fléchées douanes de l'exercice (report SROT de la chaîne).
     * Les sources de l'ancienne alimentation sont retirées en même temps.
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
}
