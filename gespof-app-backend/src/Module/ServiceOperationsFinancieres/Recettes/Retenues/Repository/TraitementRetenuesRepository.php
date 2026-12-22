<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\AjustementRetenue as Ajustement;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionRetenue;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MouvementRetenue as Mouvement;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tables de la chaîne des retenues pension et CNAMGS : exécution (ORM), mouvements et ajustements
 * (SQL), report dans les lignes fléchées.
 */
final class TraitementRetenuesRepository
{
    /** Clés de tri des mouvements → expression SQL (jamais la valeur reçue). */
    public const TRIS = [
        'd_cpta' => 'm.d_cpta', 'compte' => 'm.compte', 'piece' => 'm.piece', 'montant' => 'm.montant',
        'statut' => 'm.statut', 'mois' => 'm.mois',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connexion,
    ) {
    }

    public function trouverExecution(int $annee): ?ExecutionRetenue
    {
        return $this->em->getRepository(ExecutionRetenue::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(ExecutionRetenue $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    // ------------------------------------------------------------------ mouvements

    /**
     * Décisions de l'agent, par clé de mouvement : gardées quand la source est relue.
     *
     * @return array<string, array{motif_ecart: string, decide_par: ?string, decide_le: ?string}>
     */
    public function decisions(int $executionId): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT cle, motif_ecart, decide_par, decide_le FROM sof_retenue_mouvement WHERE execution_id = :id AND motif_ecart IS NOT NULL',
            ['id' => $executionId],
        ) as $l) {
            $out[(string) $l['cle']] = ['motif_ecart' => (string) $l['motif_ecart'], 'decide_par' => $l['decide_par'], 'decide_le' => $l['decide_le']];
        }

        return $out;
    }

    /**
     * Remplace les mouvements des mois non clôturés ; ceux des mois clôturés ne bougent pas.
     *
     * @param list<array<string, mixed>> $mouvements
     */
    public function remplacerMouvements(int $executionId, int $moisCloture, array $mouvements): void
    {
        $this->connexion->transactional(function () use ($executionId, $moisCloture, $mouvements): void {
            $this->connexion->executeStatement(
                'DELETE FROM sof_retenue_mouvement WHERE execution_id = :id AND mois > :cloture',
                ['id' => $executionId, 'cloture' => $moisCloture],
            );
            foreach ($mouvements as $m) {
                if ((int) $m['mois'] <= $moisCloture) {
                    continue;
                }
                $this->connexion->insert('sof_retenue_mouvement', ['execution_id' => $executionId] + $m);
            }
        });
    }

    /**
     * @return list<array{id: int, compte: string, sens: string, montant: string, statut: string, montant_retenu: string, explication: ?string, motif_ecart: ?string}>
     */
    public function pourCalcul(int $executionId, int $moisCloture): array
    {
        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'compte' => (string) $l['compte'],
            'sens' => (string) $l['sens'],
            'montant' => (string) $l['montant'],
            'statut' => (string) $l['statut'],
            'montant_retenu' => bcadd((string) $l['montant_retenu'], '0', 2),
            'explication' => $l['explication'] !== null ? (string) $l['explication'] : null,
            'motif_ecart' => $l['motif_ecart'] !== null ? (string) $l['motif_ecart'] : null,
        ], $this->connexion->fetchAllAssociative(
            'SELECT id, compte, sens, montant, statut, montant_retenu, explication, motif_ecart FROM sof_retenue_mouvement
             WHERE execution_id = :id AND mois > :cloture',
            ['id' => $executionId, 'cloture' => $moisCloture],
        ));
    }

    /**
     * @param array<int, array{statut: string, montant_retenu: string, explication: ?string}> $resultats id → calcul
     */
    public function ecrireCalcul(array $resultats): void
    {
        $this->connexion->transactional(function () use ($resultats): void {
            foreach ($resultats as $id => $r) {
                $this->connexion->update('sof_retenue_mouvement', $r, ['id' => $id]);
            }
        });
    }

    /**
     * @param list<int> $ids
     */
    public function ecrireDecision(int $executionId, array $ids, ?string $motif, ?string $par, \DateTimeImmutable $le): void
    {
        $this->connexion->executeStatement(
            'UPDATE sof_retenue_mouvement SET motif_ecart = :motif, decide_par = :par, decide_le = :le WHERE execution_id = :execution AND id IN (:ids)',
            ['motif' => $motif, 'par' => $motif !== null ? $par : null, 'le' => $motif !== null ? $le->format('Y-m-d H:i:s') : null, 'execution' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function lire(int $executionId, array $ids): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_retenue_mouvement WHERE execution_id = :id AND id IN (:ids)',
            ['id' => $executionId, 'ids' => $ids],
            ['ids' => ArrayParameterType::INTEGER],
        );
    }

    /**
     * Montant lu et nombre de mouvements par statut, jusqu'au mois donné.
     *
     * @return array<string, array{nombre: int, montant: string, retenu: string}>
     */
    public function parStatut(int $executionId, int $jusquau): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT statut, count(*) AS nombre, sum(montant) AS montant, sum(montant_retenu) AS retenu FROM sof_retenue_mouvement
             WHERE execution_id = :id AND mois <= :mois GROUP BY statut',
            ['id' => $executionId, 'mois' => $jusquau],
        ) as $l) {
            $out[(string) $l['statut']] = ['nombre' => (int) $l['nombre'], 'montant' => bcadd((string) $l['montant'], '0', 2), 'retenu' => bcadd((string) $l['retenu'], '0', 2)];
        }

        return $out;
    }

    public function totalLu(int $executionId, int $jusquau): string
    {
        return bcadd((string) $this->connexion->fetchOne(
            'SELECT coalesce(sum(montant), 0) FROM sof_retenue_mouvement WHERE execution_id = :id AND mois <= :mois',
            ['id' => $executionId, 'mois' => $jusquau],
        ), '0', 2);
    }

    /**
     * Crédits, débits et part retenue par compte et par mois.
     *
     * @return list<array{compte: string, mois: int, credits: string, debits: string, retenu: string, nombre: int}>
     */
    public function parCompteMois(int $executionId, int $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'mois' => (int) $l['mois'],
            'credits' => bcadd((string) $l['credits'], '0', 2),
            'debits' => bcadd((string) $l['debits'], '0', 2),
            'retenu' => bcadd((string) $l['retenu'], '0', 2),
            'nombre' => (int) $l['nombre'],
        ], $this->connexion->fetchAllAssociative(
            "SELECT compte, mois,
                    coalesce(sum(montant) FILTER (WHERE sens = 'C'), 0) AS credits,
                    coalesce(sum(montant) FILTER (WHERE sens = 'D'), 0) AS debits,
                    coalesce(sum(montant_retenu) FILTER (WHERE statut = :retenu), 0) AS retenu,
                    count(*) AS nombre
             FROM sof_retenue_mouvement WHERE execution_id = :id AND mois <= :mois GROUP BY compte, mois ORDER BY compte, mois",
            ['id' => $executionId, 'mois' => $jusquau, 'retenu' => Mouvement::RETENU],
        ));
    }

    /**
     * Comptes lus mais hors du référentiel (inconnus ou inactifs), signalés.
     *
     * @return list<array{compte: string, nombre: int, montant: string, explication: string}>
     */
    public function horsReferentiel(int $executionId, int $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'compte' => (string) $l['compte'],
            'nombre' => (int) $l['nombre'],
            'montant' => bcadd((string) $l['montant'], '0', 2),
            'explication' => (string) $l['explication'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT compte, count(*) AS nombre, sum(montant) AS montant, max(explication) AS explication FROM sof_retenue_mouvement
             WHERE execution_id = :id AND mois <= :mois AND statut = :statut GROUP BY compte ORDER BY compte',
            ['id' => $executionId, 'mois' => $jusquau, 'statut' => Mouvement::HORS_REFERENTIEL],
        ));
    }

    /**
     * @param array<string, string|int|null> $filtres compte, statut, mois, q
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginer(int $executionId, int $jusquau, array $filtres, string $ordre, int $page, int $parPage): array
    {
        $where = ['m.execution_id = :id', 'm.mois <= :jusquau'];
        $params = ['id' => $executionId, 'jusquau' => $jusquau];
        foreach (['compte', 'statut', 'mois', 'sens'] as $champ) {
            if (($filtres[$champ] ?? null) !== null) {
                $where[] = "m.$champ = :$champ";
                $params[$champ] = $filtres[$champ];
            }
        }
        $q = trim((string) ($filtres['q'] ?? ''));
        if ($q !== '') {
            $where[] = "unaccent(lower(concat_ws(' ', m.compte, m.piece, m.libelle, m.montant::text))) LIKE unaccent(lower(:q)) ESCAPE '\\'";
            $params['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $depuis = 'FROM sof_retenue_mouvement m WHERE '.implode(' AND ', $where);
        $resume = $this->connexion->fetchAssociative("SELECT count(*) AS total, coalesce(sum(m.montant_retenu), 0) AS montant $depuis", $params) ?: [];

        return [
            'lignes' => $this->connexion->fetchAllAssociative(
                "SELECT m.* $depuis ORDER BY $ordre, m.d_cpta, m.compte, m.id".sprintf(' LIMIT %d OFFSET %d', $parPage, ($page - 1) * $parPage),
                $params,
            ),
            'total' => (int) ($resume['total'] ?? 0),
            'montant' => bcadd((string) ($resume['montant'] ?? '0'), '0', 2),
        ];
    }

    // ------------------------------------------------------------------ ajustements

    /**
     * @return list<array<string, mixed>>
     */
    public function ajustements(int $annee, ?int $jusquau = null): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT * FROM sof_retenue_ajustement WHERE exercice_annee = :a AND mois <= :m ORDER BY mois, compte',
            ['a' => $annee, 'm' => $jusquau ?? 12],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function ajustement(int $id): ?array
    {
        return $this->connexion->fetchAssociative('SELECT * FROM sof_retenue_ajustement WHERE id = :id', ['id' => $id]) ?: null;
    }

    public function ajustementExiste(int $annee, string $compte, int $mois): bool
    {
        return $this->connexion->fetchOne(
            'SELECT 1 FROM sof_retenue_ajustement WHERE exercice_annee = :a AND compte = :c AND mois = :m',
            ['a' => $annee, 'c' => $compte, 'm' => $mois],
        ) !== false;
    }

    public function ajouterAjustement(int $annee, string $compte, int $mois, string $montant, string $motif, string $origine, ?string $auteur, \DateTimeImmutable $le): int
    {
        return (int) $this->connexion->fetchOne(
            'INSERT INTO sof_retenue_ajustement (exercice_annee, compte, mois, montant, motif, origine, auteur, modifie_le)
             VALUES (:a, :c, :m, :montant, :motif, :origine, :auteur, :le) RETURNING id',
            ['a' => $annee, 'c' => $compte, 'm' => $mois, 'montant' => $montant, 'motif' => $motif, 'origine' => $origine, 'auteur' => $auteur, 'le' => $le->format('Y-m-d H:i:s')],
        );
    }

    /** Une modification fait de l'ajustement une saisie, même s'il venait de la reprise. */
    public function modifierAjustement(int $id, string $montant, string $motif, ?string $auteur, \DateTimeImmutable $le): void
    {
        $this->connexion->update('sof_retenue_ajustement', [
            'montant' => $montant, 'motif' => $motif, 'origine' => Ajustement::SAISIE, 'auteur' => $auteur, 'modifie_le' => $le->format('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    public function supprimerAjustement(int $id): void
    {
        $this->connexion->delete('sof_retenue_ajustement', ['id' => $id]);
    }

    // ------------------------------------------------------------------ report SROT

    /**
     * @return array<int, int> mois → id de la période GESPOF
     */
    public function periodesParMois(int $annee): array
    {
        return array_map('intval', $this->connexion->fetchAllKeyValue('SELECT mois, id FROM sof_periode WHERE exercice_annee = :a', ['a' => $annee]));
    }

    /**
     * Montants mensuels SROT de ces lignes, toutes origines, par « code|mois ».
     *
     * @param list<string> $codes
     *
     * @return array<string, string>
     */
    public function montantsSrot(int $annee, array $codes): array
    {
        if ($codes === []) {
            return [];
        }

        return array_map(static fn (mixed $m): string => bcadd((string) $m, '0', 2), $this->connexion->fetchAllKeyValue(
            "SELECT rubrique_code || '|' || mois, sum(montant) FROM sof_montant_mensuel WHERE exercice_annee = :a AND rubrique_code IN (:codes) GROUP BY 1 ORDER BY 1",
            ['a' => $annee, 'codes' => $codes],
            ['codes' => ArrayParameterType::STRING],
        ));
    }

    /**
     * Remplace la part des retenues dans les lignes fléchées de l'exercice.
     *
     * @param list<array{sens: string, rubrique_code: string, mois: int, periode_id: int, montant: string}> $lignes
     */
    public function remplacerFlechage(int $annee, string $source, array $lignes): void
    {
        $this->connexion->transactional(function () use ($annee, $source, $lignes): void {
            $this->connexion->executeStatement(
                'DELETE FROM sof_ligne_flechee lf USING sof_periode p WHERE lf.periode_id = p.id AND p.exercice_annee = :annee AND lf.source_table = :source',
                ['annee' => $annee, 'source' => $source],
            );
            foreach ($lignes as $l) {
                $this->connexion->insert('sof_ligne_flechee', [
                    'source_table' => $source,
                    'source_id' => sprintf('%s:%04d-%02d', $l['rubrique_code'], $annee, $l['mois']),
                ] + $l);
            }
        });
    }

    /**
     * Retire les montants saisis à la main (origine MANUEL) de ces lignes : la chaîne les remplace.
     *
     * @param list<string> $codes
     */
    public function supprimerMontantsManuels(int $annee, array $codes): int
    {
        return $codes === [] ? 0 : (int) $this->connexion->executeStatement(
            'DELETE FROM sof_montant_mensuel WHERE exercice_annee = :a AND origine = :o AND rubrique_code IN (:codes)',
            ['a' => $annee, 'o' => OrigineMontantMensuel::MANUEL->value, 'codes' => $codes],
            ['codes' => ArrayParameterType::STRING],
        );
    }
}
