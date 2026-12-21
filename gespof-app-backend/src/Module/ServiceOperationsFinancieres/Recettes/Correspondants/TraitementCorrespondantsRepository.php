<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Correspondants;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionCorrespondant;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MontantCorrespondant as Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreCorrespondant;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chaîne des correspondants en base : exécution, montants (compte × mois × sens), fichier DSI importé,
 * lignes fléchées et réglages.
 *
 * @phpstan-type MontantLu array{sens: string, compte: string, montant: string, nb_lignes: int, libelle: ?string}
 */
final class TraitementCorrespondantsRepository
{
    /** Tris acceptés → expression SQL (jamais la valeur reçue). */
    public const TRIS = [
        'sens' => 'm.sens', 'compte' => 'm.compte', 'categorie' => 'm.categorie', 'mois' => 'm.mois',
        'montant' => 'm.montant', 'ligne_srot' => 'm.ligne_srot', 'statut' => 'm.statut',
    ];

    /** Lots actifs du fichier DSI (F10) d'un exercice. */
    private const LOTS_DSI = "FROM sof_lot_import l JOIN sof_periode p ON p.id = l.periode_id
        WHERE l.format = 'F10' AND l.statut = 'ACTIF' AND l.parametres->>'source' = 'srv-correspondants' AND p.exercice_annee = :annee";

    public function __construct(
        private readonly Connection $connexion,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function trouverExecution(int $annee): ?ExecutionCorrespondant
    {
        return $this->em->getRepository(ExecutionCorrespondant::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(ExecutionCorrespondant $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    public function parametre(string $cle, string $defaut): string
    {
        return $this->em->find(ParametreCorrespondant::class, $cle)?->getValeur() ?? $defaut;
    }

    public function enregistrerParametre(string $cle, string $valeur): void
    {
        $parametre = $this->em->find(ParametreCorrespondant::class, $cle);
        if ($parametre === null) {
            $this->em->persist(new ParametreCorrespondant($cle, $valeur));
        } else {
            $parametre->setValeur($valeur);
        }
        $this->em->flush();
    }

    /**
     * Remplace les montants d'un mois. Un montant relu garde la décision de l'agent ; un montant qui
     * n'existe plus est retiré.
     *
     * @param list<MontantLu> $montants
     */
    public function remplacerMois(int $executionId, int $mois, array $montants): void
    {
        $this->connexion->transactional(function () use ($executionId, $mois, $montants): void {
            $cles = [];
            foreach ($montants as $m) {
                $cles[] = $m['sens'].'|'.$m['compte'];
                $this->connexion->executeStatement(
                    'INSERT INTO sof_correspondant_montant (execution_id, sens, compte, mois, montant, nb_lignes, libelle)
                     VALUES (:execution, :sens, :compte, :mois, :montant, :nb, :libelle)
                     ON CONFLICT (execution_id, sens, compte, mois)
                     DO UPDATE SET montant = EXCLUDED.montant, nb_lignes = EXCLUDED.nb_lignes, libelle = coalesce(EXCLUDED.libelle, sof_correspondant_montant.libelle)',
                    [
                        'execution' => $executionId, 'sens' => $m['sens'], 'compte' => $m['compte'], 'mois' => $mois,
                        'montant' => $m['montant'], 'nb' => $m['nb_lignes'], 'libelle' => $m['libelle'],
                    ],
                );
            }
            $this->connexion->executeStatement(
                "DELETE FROM sof_correspondant_montant WHERE execution_id = :execution AND mois = :mois AND NOT (sens || '|' || compte = ANY(CAST(:cles AS TEXT[])))",
                ['execution' => $executionId, 'mois' => $mois, 'cles' => self::tableau($cles)],
            );
        });
    }

    /**
     * Montants des mois non clôturés, pour le calcul des statuts.
     *
     * @return list<array<string, mixed>>
     */
    public function pourCalcul(int $executionId, int $moisCloture): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT id, sens, compte, mois, motif_ecart, statut, ligne_srot, categorie, explication
             FROM sof_correspondant_montant WHERE execution_id = :id AND mois > :cloture',
            ['id' => $executionId, 'cloture' => $moisCloture],
        );
    }

    /**
     * @param array<int, array{statut: string, ligne_srot: ?string, categorie: ?string, explication: ?string}> $resultats
     */
    public function ecrireCalcul(array $resultats): void
    {
        $this->connexion->transactional(function () use ($resultats): void {
            foreach ($resultats as $id => $r) {
                $this->connexion->update('sof_correspondant_montant', $r, ['id' => $id]);
            }
        });
    }

    /**
     * Libellés manquants des comptes inconnus du référentiel.
     *
     * @return list<string>
     */
    public function comptesSansLibelle(int $executionId): array
    {
        return array_map('strval', $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT compte FROM sof_correspondant_montant WHERE execution_id = :id AND statut = :statut AND coalesce(libelle, '') = '' ORDER BY 1",
            ['id' => $executionId, 'statut' => Montant::A_CLASSER],
        ));
    }

    /**
     * @param array<string, string> $libelles compte → libellé
     */
    public function ecrireLibelles(int $executionId, array $libelles): void
    {
        foreach ($libelles as $compte => $libelle) {
            $this->connexion->update('sof_correspondant_montant', ['libelle' => $libelle], ['execution_id' => $executionId, 'compte' => (string) $compte]);
        }
    }

    /**
     * @param list<int> $ids
     */
    public function ecrireDecision(int $executionId, array $ids, ?string $motif, ?string $par, \DateTimeImmutable $le): void
    {
        $this->connexion->executeStatement(
            'UPDATE sof_correspondant_montant SET motif_ecart = :motif, decide_par = :par, decide_le = :le WHERE execution_id = :execution AND id IN (:ids)',
            ['motif' => $motif, 'par' => $par, 'le' => $le->format('Y-m-d H:i:s'), 'execution' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    // ------------------------------------------------------------------ lecture

    /**
     * Totaux par sens et statut, jusqu'à un mois.
     *
     * @return list<array{sens: string, statut: string, comptes: int, nombre: int, montant: string}>
     */
    public function totaux(int $executionId, int $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'sens' => (string) $l['sens'],
            'statut' => (string) $l['statut'],
            'comptes' => (int) $l['comptes'],
            'nombre' => (int) $l['nombre'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT sens, statut, count(DISTINCT compte) AS comptes, count(*) AS nombre, sum(montant) AS montant
             FROM sof_correspondant_montant WHERE execution_id = :id AND mois <= :mois GROUP BY 1, 2',
            ['id' => $executionId, 'mois' => $jusquau],
        ));
    }

    /**
     * @return array<string, string> sens → total extrait
     */
    public function totalExtrait(int $executionId, int $jusquau): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue(
            'SELECT sens, sum(montant) FROM sof_correspondant_montant WHERE execution_id = :id AND mois <= :mois GROUP BY 1',
            ['id' => $executionId, 'mois' => $jusquau],
        ));
    }

    /**
     * Montants d'un exercice par sens, statut, ligne ou catégorie, et mois.
     *
     * @return list<array{sens: string, statut: string, ligne_srot: ?string, categorie: ?string, explication: ?string, mois: int, montant: string}>
     */
    public function parMois(int $executionId, int $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'sens' => (string) $l['sens'],
            'statut' => (string) $l['statut'],
            'ligne_srot' => $l['ligne_srot'] !== null ? (string) $l['ligne_srot'] : null,
            'categorie' => $l['categorie'] !== null ? (string) $l['categorie'] : null,
            'explication' => $l['explication'] !== null ? (string) $l['explication'] : null,
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT sens, statut, ligne_srot, categorie, explication, mois, sum(montant) AS montant FROM sof_correspondant_montant
             WHERE execution_id = :id AND mois <= :mois GROUP BY 1, 2, 3, 4, 5, 6 ORDER BY 1, 4, 6',
            ['id' => $executionId, 'mois' => $jusquau],
        ));
    }

    /**
     * Montants filtrés et paginés.
     *
     * @param array<string, string|int|null> $filtres sens, statut, ligne_srot, categorie, mois, compte, q
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginer(int $executionId, int $jusquau, array $filtres, string $ordre, int $page, int $parPage): array
    {
        $where = ['m.execution_id = :id', 'm.mois <= :jusquau'];
        $params = ['id' => $executionId, 'jusquau' => $jusquau];
        foreach (['sens', 'statut', 'ligne_srot', 'categorie', 'mois', 'compte'] as $champ) {
            if (($filtres[$champ] ?? null) !== null) {
                $where[] = "m.$champ = :$champ";
                $params[$champ] = $filtres[$champ];
            }
        }
        $q = trim((string) ($filtres['q'] ?? ''));
        if ($q !== '') {
            $where[] = "unaccent(lower(concat_ws(' ', m.compte, c.libelle, m.libelle, m.categorie))) LIKE unaccent(lower(:q)) ESCAPE '\\'";
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $depuis = 'FROM sof_correspondant_montant m LEFT JOIN sof_correspondant_compte c ON c.compte = m.compte WHERE '.implode(' AND ', $where);
        $resume = $this->connexion->fetchAssociative("SELECT count(*) AS total, coalesce(sum(m.montant), 0) AS montant $depuis", $params) ?: [];

        return [
            'lignes' => $this->connexion->fetchAllAssociative(
                "SELECT m.*, coalesce(nullif(c.libelle, ''), m.libelle) AS libelle_affiche $depuis ORDER BY $ordre, m.compte, m.sens, m.mois"
                .sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage),
                $params,
            ),
            'total' => (int) ($resume['total'] ?? 0),
            'montant' => (string) ($resume['montant'] ?? '0'),
        ];
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function lire(int $executionId, array $ids): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_correspondant_montant WHERE execution_id = :id AND id IN (:ids)',
            ['id' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * Comptes à classer, une ligne par compte.
     *
     * @return list<array<string, mixed>>
     */
    public function aClasser(int $executionId, int $jusquau): array
    {
        return $this->connexion->fetchAllAssociative(
            "SELECT compte, max(libelle) AS libelle, max(categorie) AS categorie,
                    coalesce(sum(montant) FILTER (WHERE sens = 'RECETTE'), 0) AS recettes,
                    coalesce(sum(montant) FILTER (WHERE sens = 'DEPENSE'), 0) AS depenses
             FROM sof_correspondant_montant WHERE execution_id = :id AND mois <= :mois AND statut = :statut
             GROUP BY compte ORDER BY sum(abs(montant)) DESC, compte",
            ['id' => $executionId, 'mois' => $jusquau, 'statut' => Montant::A_CLASSER],
        );
    }

    /**
     * Comptes retenus, avec leur montant.
     *
     * @return array<string, string> compte → montant
     */
    public function comptesRetenus(int $executionId, int $jusquau): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue(
            'SELECT compte, sum(montant) FROM sof_correspondant_montant WHERE execution_id = :id AND mois <= :mois AND statut = :statut GROUP BY 1 HAVING sum(abs(montant)) <> 0 ORDER BY 1',
            ['id' => $executionId, 'mois' => $jusquau, 'statut' => Montant::RETENU],
        ));
    }

    // ------------------------------------------------------------------ fichier DSI (F10)

    /**
     * Montants du fichier DSI d'un exercice, en FCFA (l'import a déjà converti les millions) : le dernier
     * fichier importé de chaque sens.
     *
     * @return list<array{sens: string, compte: string, mois: int, montant: string, categorie: ?string, libelle: ?string}>
     */
    public function montantsDsi(int $annee, int $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'sens' => (string) $l['sens'],
            'compte' => (string) $l['compte'],
            'mois' => (int) $l['mois'],
            'montant' => (string) $l['montant'],
            'categorie' => $l['categorie'] !== null ? (string) $l['categorie'] : null,
            'libelle' => $l['libelle'] !== null ? (string) $l['libelle'] : null,
        ], $this->connexion->fetchAllAssociative(
            "SELECT m.sens, coalesce(m.compte, '') AS compte, m.mois, max(m.categorie) AS categorie, max(m.libelle) AS libelle, sum(m.montant) AS montant
             FROM sof_correspondant_mouvement m
             WHERE m.lot_id IN (SELECT DISTINCT ON (l.parametres->>'sens') l.id ".self::LOTS_DSI." ORDER BY l.parametres->>'sens', l.importe_le DESC, l.id DESC)
               AND m.mois <= :mois
             GROUP BY 1, 2, 3 ORDER BY 1, 2, 3",
            ['annee' => $annee, 'mois' => $jusquau],
        ));
    }

    /**
     * Dernier fichier DSI importé de chaque sens.
     *
     * @return list<array{sens: string, fichier: ?string, importe_le: string}>
     */
    public function fichiersDsi(int $annee): array
    {
        return array_map(static fn (array $l): array => [
            'sens' => (string) $l['sens'],
            'fichier' => $l['fichier'] !== null ? (string) $l['fichier'] : null,
            'importe_le' => (new \DateTimeImmutable((string) $l['importe_le']))->format('c'),
        ], $this->connexion->fetchAllAssociative(
            "SELECT DISTINCT ON (l.parametres->>'sens') l.parametres->>'sens' AS sens, l.fichier_nom AS fichier, l.importe_le ".self::LOTS_DSI
            ." ORDER BY l.parametres->>'sens', l.importe_le DESC, l.id DESC",
            ['annee' => $annee],
        ));
    }

    // ------------------------------------------------------------------ report SROT

    /**
     * @return array<int, int> mois → période
     */
    public function periodesParMois(int $annee): array
    {
        return array_map('intval', $this->connexion->fetchAllKeyValue('SELECT mois, id FROM sof_periode WHERE exercice_annee = :a', ['a' => $annee]));
    }

    /**
     * Part des correspondants dans les lignes fléchées, par « sens|code|mois ».
     *
     * @param list<string> $sources
     *
     * @return array<string, string>
     */
    public function montantsFleches(int $annee, array $sources): array
    {
        return array_map('strval', $this->connexion->fetchAllKeyValue(
            "SELECT lf.sens || '|' || lf.rubrique_code || '|' || lf.mois, sum(lf.montant) FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :annee AND lf.source_table IN (:sources) AND lf.rubrique_code <> 'NONE' GROUP BY 1 ORDER BY 1",
            ['annee' => $annee, 'sources' => $sources],
            ['sources' => ArrayParameterType::STRING],
        ));
    }

    /**
     * Remplace la part des correspondants ; les autres sources des mêmes lignes ne bougent pas.
     *
     * @param list<string>                                                                               $sources sources retirées
     * @param list<array{sens: string, rubrique_code: string, mois: int, periode_id: int, montant: string}> $lignes
     */
    public function remplacerFlechage(int $annee, string $source, array $sources, array $lignes): void
    {
        $this->connexion->transactional(function () use ($annee, $source, $sources, $lignes): void {
            $this->connexion->executeStatement(
                'DELETE FROM sof_ligne_flechee lf USING sof_periode p
                 WHERE lf.periode_id = p.id AND p.exercice_annee = :annee AND lf.source_table IN (:sources)',
                ['annee' => $annee, 'sources' => $sources],
                ['sources' => ArrayParameterType::STRING],
            );
            foreach ($lignes as $l) {
                $this->connexion->insert('sof_ligne_flechee', [
                    'source_table' => $source,
                    'source_id' => sprintf('%s:%s:%04d-%02d', $l['sens'], $l['rubrique_code'], $annee, $l['mois']),
                ] + $l);
            }
        });
    }

    /**
     * @param list<string> $valeurs
     */
    private static function tableau(array $valeurs): string
    {
        return '{'.implode(',', array_map(static fn (string $v): string => '"'.addcslashes($v, '"\\').'"', $valeurs)).'}';
    }
}
