<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Repository;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Chaîne Appuis, avances et emprunts : exécution (ORM), opérations et confirmations (SQL), lignes
 * fléchées de la SROT.
 */
final class TraitementAppuisEmpruntsRepository
{
    /** Clés de tri des opérations → expression SQL (jamais la valeur reçue). */
    public const TRIS = [
        'date' => 'o.date_operation', 'ligne' => 'l.ordre', 'bailleur' => 'b.code', 'reference' => 'o.reference',
        'montant' => 'o.montant', 'origine' => 'o.origine',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connexion,
    ) {
    }

    // ------------------------------------------------------------------ exécution

    public function trouverExecution(int $annee): ?ExecutionAppuiEmprunt
    {
        return $this->em->getRepository(ExecutionAppuiEmprunt::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(ExecutionAppuiEmprunt $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    // ------------------------------------------------------------------ opérations

    /**
     * Opérations de l'exercice (d'un mois, d'une ligne), paginées.
     *
     * @param array{mois?: ?int, ligne?: ?int} $filtres
     *
     * @return array{items: list<array<string, mixed>>, total: int, montant: string, page: int}
     */
    public function operations(int $annee, array $filtres, string $ordre, int $page, int $parPage): array
    {
        [$where, $params] = $this->filtreOperations($annee, $filtres);
        $agregat = $this->connexion->fetchAssociative("SELECT count(*) AS n, coalesce(sum(o.montant), 0) AS m FROM sof_appui_operation o WHERE $where", $params) ?: ['n' => 0, 'm' => 0];
        $total = (int) $agregat['n'];
        $page = min(max(1, $page), max(1, (int) ceil($total / $parPage)));
        $lignes = $this->connexion->fetchAllAssociative(
            "SELECT o.*, l.libelle_agent, l.code_srot, l.ligne_rd, b.code AS bailleur_code, b.libelle AS bailleur_libelle
             FROM sof_appui_operation o
             JOIN sof_appui_ligne l ON l.id = o.ligne_id
             LEFT JOIN sof_appui_bailleur b ON b.id = o.bailleur_id
             WHERE $where ORDER BY $ordre, o.id LIMIT $parPage OFFSET ".(($page - 1) * $parPage),
            $params,
        );

        return ['items' => $lignes, 'total' => $total, 'montant' => bcadd((string) $agregat['m'], '0', 2), 'page' => $page];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function operation(int $id): ?array
    {
        return $this->connexion->fetchAssociative('SELECT * FROM sof_appui_operation WHERE id = :id', ['id' => $id]) ?: null;
    }

    /**
     * Somme, nombre et dernière saisie des opérations de l'exercice, par ligne et par mois.
     *
     * @return array<int, array<int, array{montant: string, nombre: int, derniere: ?string}>>
     */
    public function sommesParLigne(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT ligne_id, mois, sum(montant) AS montant, count(*) AS nombre, max(coalesce(modifie_le, cree_le)) AS derniere
             FROM sof_appui_operation WHERE exercice_annee = :a GROUP BY ligne_id, mois',
            ['a' => $annee],
        ) as $l) {
            $out[(int) $l['ligne_id']][(int) $l['mois']] = [
                'montant' => bcadd((string) $l['montant'], '0', 2),
                'nombre' => (int) $l['nombre'],
                'derniere' => $l['derniere'] !== null ? (string) $l['derniere'] : null,
            ];
        }

        return $out;
    }

    /**
     * Somme des opérations de l'exercice par bailleur et par mois.
     *
     * @return array<int, array<int, string>> bailleur → mois → montant
     */
    public function sommesParBailleur(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT bailleur_id, mois, sum(montant) AS montant FROM sof_appui_operation
             WHERE exercice_annee = :a AND bailleur_id IS NOT NULL GROUP BY bailleur_id, mois',
            ['a' => $annee],
        ) as $l) {
            $out[(int) $l['bailleur_id']][(int) $l['mois']] = bcadd((string) $l['montant'], '0', 2);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $valeurs colonnes de sof_appui_operation
     */
    public function ajouterOperation(array $valeurs): int
    {
        $this->connexion->insert('sof_appui_operation', $valeurs);

        return (int) $this->connexion->lastInsertId();
    }

    /**
     * @param array<string, mixed> $valeurs
     */
    public function modifierOperation(int $id, array $valeurs): void
    {
        $this->connexion->update('sof_appui_operation', $valeurs, ['id' => $id]);
    }

    public function supprimerOperation(int $id): void
    {
        $this->connexion->delete('sof_appui_operation', ['id' => $id]);
    }

    // ------------------------------------------------------------------ confirmations « néant »

    /**
     * @return array<int, array<int, array{id: int, par: ?string, le: string}>> ligne → mois → confirmation
     */
    public function confirmations(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT * FROM sof_appui_confirmation WHERE exercice_annee = :a', ['a' => $annee]) as $l) {
            $out[(int) $l['ligne_id']][(int) $l['mois']] = ['id' => (int) $l['id'], 'par' => $l['confirme_par'], 'le' => (string) $l['confirme_le']];
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function confirmation(int $id): ?array
    {
        return $this->connexion->fetchAssociative('SELECT * FROM sof_appui_confirmation WHERE id = :id', ['id' => $id]) ?: null;
    }

    /** Confirme « néant » ; déjà confirmé : rien ne change. Renvoie l'identifiant. */
    public function confirmer(int $ligneId, int $annee, int $mois, ?string $par, \DateTimeImmutable $le): int
    {
        $this->connexion->executeStatement(
            'INSERT INTO sof_appui_confirmation (ligne_id, exercice_annee, mois, confirme_par, confirme_le) VALUES (:l, :a, :m, :p, :le)
             ON CONFLICT (ligne_id, exercice_annee, mois) DO NOTHING',
            ['l' => $ligneId, 'a' => $annee, 'm' => $mois, 'p' => $par, 'le' => $le->format('Y-m-d H:i:s')],
        );

        return (int) $this->connexion->fetchOne(
            'SELECT id FROM sof_appui_confirmation WHERE ligne_id = :l AND exercice_annee = :a AND mois = :m',
            ['l' => $ligneId, 'a' => $annee, 'm' => $mois],
        );
    }

    public function supprimerConfirmation(int $id): void
    {
        $this->connexion->delete('sof_appui_confirmation', ['id' => $id]);
    }

    // ------------------------------------------------------------------ périodes et SROT

    /**
     * @return array<int, int> mois → id de la période GESPOF
     */
    public function periodesParMois(int $annee): array
    {
        return array_map('intval', $this->connexion->fetchAllKeyValue('SELECT mois, id FROM sof_periode WHERE exercice_annee = :a', ['a' => $annee]));
    }

    /**
     * @return array{0: int, 1: int}|null exercice et mois d'une période
     */
    public function moisDePeriode(int $periodeId): ?array
    {
        $l = $this->connexion->fetchAssociative('SELECT exercice_annee, mois FROM sof_periode WHERE id = :id', ['id' => $periodeId]);

        return $l === false ? null : [(int) $l['exercice_annee'], (int) $l['mois']];
    }

    /**
     * Montants mensuels SROT (sens recette) de ces lignes, toutes origines, par « code|mois ».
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
            "SELECT rubrique_code || '|' || mois, sum(montant) FROM sof_montant_mensuel
             WHERE exercice_annee = :a AND sens = :s AND rubrique_code IN (:codes) GROUP BY 1 ORDER BY 1",
            ['a' => $annee, 's' => SensMontantCompte::RECETTE->value, 'codes' => $codes],
            ['codes' => ArrayParameterType::STRING],
        ));
    }

    /**
     * Total fléché par la chaîne, par mois.
     *
     * @return array<int, string> mois → montant
     */
    public function flecheParMois(int $annee, string $source): array
    {
        return array_map(static fn (mixed $m): string => bcadd((string) $m, '0', 2), $this->connexion->fetchAllKeyValue(
            'SELECT lf.mois, sum(lf.montant) FROM sof_ligne_flechee lf JOIN sof_periode p ON p.id = lf.periode_id
             WHERE p.exercice_annee = :a AND lf.source_table = :s GROUP BY lf.mois',
            ['a' => $annee, 's' => $source],
        ));
    }

    /**
     * Remplace les lignes fléchées de la chaîne pour l'exercice.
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
     * @param array{mois?: ?int, ligne?: ?int} $filtres
     *
     * @return array{0: string, 1: array<string, int>}
     */
    private function filtreOperations(int $annee, array $filtres): array
    {
        $where = ['o.exercice_annee = :a'];
        $params = ['a' => $annee];
        foreach (['mois' => 'o.mois', 'ligne' => 'o.ligne_id'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null) {
                $where[] = "$colonne = :$cle";
                $params[$cle] = (int) $filtres[$cle];
            }
        }

        return [implode(' AND ', $where), $params];
    }
}
