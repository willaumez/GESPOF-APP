<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Tva;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\ExecutionTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\MandatTva;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\ResteAPayerTva;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tables de la chaîne des remboursements de TVA (sof_tva_*) : synchronisation avec Oracle, résultat du
 * calcul, décisions, listes paginées et totaux. Les lectures s'arrêtent à la date demandée, la chaîne
 * allant jusqu'à la date de situation de l'exercice.
 */
final class TraitementTvaRepository
{
    public const COLONNES_MANDAT = [
        'dat_regl', 'n_emis', 'n_regl', 'd_emis', 'compte', 'nature', 'poste', 'mode_reglement', 'mode_libelle', 'mode_disponibilite',
        'matricule', 'beneficiaire', 'montant', 'montant_net', 'num_bv', 'd_visa', 'objet',
    ];
    public const COLONNES_REGLEMENT = [
        'poste', 'd_cpta', 'n_regl', 'n_lig', 'n_op', 'matricule', 'tiers', 'compte', 'table_nature', 'nature', 'montant', 'disponibilite', 'mode_reglement',
    ];
    public const COLONNES_RAP = [
        'genre', 'n_emis', 'n_regl', 'd_emis', 'd_regl', 'poste', 'mode_reglement', 'matricule', 'beneficiaire', 'montant', 'objet', 'blocage',
    ];
    private const COLONNES_CALCUL = [
        'statut', 'reglement_id', 'exercice', 'ligne_srot', 'mois', 'petrole', 'matricule_different', 'montant_multiple', 'motif_non_retrouve',
    ];

    private const LISTE_TVA = "SELECT ltrim(s.matricule, '0') FROM sof_societe_petroliere s WHERE s.liste_tva = true AND s.actif = true";

    /** Mandats, avec leur règlement et la décision de l'agent. */
    private const MANDATS = 'FROM sof_tva_mandat m
        JOIN sof_tva_execution e ON e.id = m.execution_id
        LEFT JOIN sof_tva_reglement_ig r ON r.id = m.reglement_id
        LEFT JOIN sof_tva_decision d ON d.exercice_annee = e.exercice_annee AND d.cle_mandat = m.cle';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connexion,
    ) {
    }

    // ------------------------------------------------------------------ exécution

    public function trouverExecution(int $annee): ?ExecutionTva
    {
        return $this->em->getRepository(ExecutionTva::class)->findOneBy(['exerciceAnnee' => $annee]);
    }

    public function enregistrer(ExecutionTva $execution): void
    {
        $this->em->persist($execution);
        $this->em->flush();
    }

    // ------------------------------------------------------------------ écriture

    /**
     * Remplace le contenu de l'exécution par l'extraction, en une transaction. Mandats et règlements
     * gardent leur identifiant (clé stable) ; les restes à payer sont réécrits.
     *
     * @param list<array<string, mixed>> $mandats    clés : cle + COLONNES_MANDAT
     * @param list<array<string, mixed>> $reglements clés : cle + COLONNES_REGLEMENT
     * @param list<array<string, mixed>> $restes     clés : cle + COLONNES_RAP
     *
     * @return array{mandats_retires: int, reglements_retires: int}
     */
    public function synchroniser(int $executionId, array $mandats, array $reglements, array $restes): array
    {
        return $this->connexion->transactional(function () use ($executionId, $mandats, $reglements, $restes): array {
            $this->connexion->executeStatement('DELETE FROM sof_tva_rap WHERE execution_id = :id', ['id' => $executionId]);
            $this->ecrireLignes('sof_tva_rap', self::COLONNES_RAP, $executionId, $restes);

            return [
                'reglements_retires' => $this->ecrireLignes('sof_tva_reglement_ig', self::COLONNES_REGLEMENT, $executionId, $reglements),
                'mandats_retires' => $this->ecrireLignes('sof_tva_mandat', self::COLONNES_MANDAT, $executionId, $mandats),
            ];
        });
    }

    /**
     * Insère ou rafraîchit chaque ligne, puis retire celles qu'Oracle ne renvoie plus.
     *
     * @param list<string>               $colonnes
     * @param list<array<string, mixed>> $lignes
     */
    private function ecrireLignes(string $table, array $colonnes, int $executionId, array $lignes): int
    {
        $requete = $this->connexion->prepare(sprintf(
            'INSERT INTO %s (execution_id, cle, %s) VALUES (:execution_id, :cle, :%s) ON CONFLICT (execution_id, cle) DO UPDATE SET %s',
            $table,
            implode(', ', $colonnes),
            implode(', :', $colonnes),
            implode(', ', array_map(static fn (string $c): string => $c.' = EXCLUDED.'.$c, $colonnes)),
        ));
        foreach ($lignes as $l) {
            $requete->bindValue('execution_id', $executionId);
            $requete->bindValue('cle', $l['cle']);
            foreach ($colonnes as $c) {
                $requete->bindValue($c, $l[$c]);
            }
            $requete->executeStatement();
        }

        return (int) $this->connexion->executeStatement(
            sprintf('DELETE FROM %s WHERE execution_id = :id AND NOT (cle = ANY(CAST(:cles AS TEXT[])))', $table),
            ['id' => $executionId, 'cles' => '{'.implode(',', array_map(static fn (array $l): string => '"'.addcslashes((string) $l['cle'], '"\\').'"', $lignes)).'}'],
        );
    }

    /**
     * Règlements proposés à l'appariement, d'après le référentiel du jour.
     *
     * @param array<int, bool> $admis par identifiant
     */
    public function ecrireAdmis(array $admis): void
    {
        foreach ([true, false] as $valeur) {
            $ids = array_keys($admis, $valeur, true);
            if ($ids !== []) {
                $this->connexion->executeStatement(
                    'UPDATE sof_tva_reglement_ig SET admis = '.($valeur ? 'true' : 'false').' WHERE id = ANY(CAST(:ids AS INT[]))',
                    ['ids' => '{'.implode(',', $ids).'}'],
                );
            }
        }
    }

    /**
     * Écrit le résultat du calcul.
     *
     * @param array<int, array<string, mixed>> $resultats par identifiant de mandat : COLONNES_CALCUL
     *
     * @return int mandats dont le résultat a changé
     */
    public function ecrireCalcul(array $resultats): int
    {
        $affectations = implode(', ', array_map(static fn (string $c): string => $c.' = :'.$c, self::COLONNES_CALCUL));
        $actuels = '('.implode(', ', self::COLONNES_CALCUL).')';
        $nouveaux = '(CAST(:statut AS VARCHAR), CAST(:reglement_id AS INT), CAST(:exercice AS VARCHAR), CAST(:ligne_srot AS VARCHAR), CAST(:mois AS INT),
                     CAST(:petrole AS BOOLEAN), CAST(:matricule_different AS BOOLEAN), CAST(:montant_multiple AS BOOLEAN), CAST(:motif_non_retrouve AS VARCHAR))';
        $requete = $this->connexion->prepare("UPDATE sof_tva_mandat SET $affectations WHERE id = :id AND $actuels IS DISTINCT FROM $nouveaux");
        $modifies = 0;
        $this->connexion->transactional(static function () use ($resultats, $requete, &$modifies): void {
            foreach ($resultats as $id => $r) {
                $requete->bindValue('id', $id);
                foreach (self::COLONNES_CALCUL as $c) {
                    $requete->bindValue($c, is_bool($r[$c]) ? ($r[$c] ? 'true' : 'false') : $r[$c]);
                }
                $modifies += (int) $requete->executeStatement();
            }
        });

        return $modifies;
    }

    /** Écrit une décision ; null la supprime (retour à l'automatique). */
    public function ecrireDecision(int $annee, string $cleMandat, ?string $decision, ?string $cleReglement, ?string $motif, ?string $par, \DateTimeImmutable $le): void
    {
        $cle = ['exercice_annee' => $annee, 'cle_mandat' => $cleMandat];
        if ($decision === null) {
            $this->connexion->delete('sof_tva_decision', $cle);

            return;
        }
        $this->connexion->executeStatement(
            'INSERT INTO sof_tva_decision (exercice_annee, cle_mandat, decision, cle_reglement, motif, decide_par, decide_le)
             VALUES (:exercice_annee, :cle_mandat, :decision, :cle_reglement, :motif, :par, :le)
             ON CONFLICT (exercice_annee, cle_mandat) DO UPDATE SET decision = EXCLUDED.decision, cle_reglement = EXCLUDED.cle_reglement,
                motif = EXCLUDED.motif, decide_par = EXCLUDED.decide_par, decide_le = EXCLUDED.decide_le',
            $cle + ['decision' => $decision, 'cle_reglement' => $cleReglement, 'motif' => $motif, 'par' => $par, 'le' => $le->format('Y-m-d H:i:s')],
        );
    }

    // ------------------------------------------------------------------ lecture pour le calcul

    /**
     * @return list<array<string, mixed>>
     */
    public function mandatsPourCalcul(int $executionId): array
    {
        return array_map(
            static fn (array $l): array => ['id' => (int) $l['id']] + $l,
            $this->connexion->fetchAllAssociative(
                'SELECT id, cle, dat_regl, n_emis, n_regl, d_emis, matricule, montant, mode_disponibilite FROM sof_tva_mandat WHERE execution_id = :id ORDER BY id',
                ['id' => $executionId],
            ),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function reglementsPourCalcul(int $executionId): array
    {
        return array_map(
            static fn (array $l): array => ['id' => (int) $l['id'], 'admis' => (bool) $l['admis']] + $l,
            $this->connexion->fetchAllAssociative(
                'SELECT id, cle, d_cpta, n_regl, n_lig, matricule, montant, compte, table_nature, nature, disponibilite, admis
                 FROM sof_tva_reglement_ig WHERE execution_id = :id ORDER BY id',
                ['id' => $executionId],
            ),
        );
    }

    /**
     * @return array<string, array{decision: string, cle_reglement: ?string}> par clé de mandat
     */
    public function decisions(int $annee): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT cle_mandat, decision, cle_reglement FROM sof_tva_decision WHERE exercice_annee = :a', ['a' => $annee]) as $l) {
            $out[(string) $l['cle_mandat']] = [
                'decision' => (string) $l['decision'],
                'cle_reglement' => $l['cle_reglement'] !== null ? (string) $l['cle_reglement'] : null,
            ];
        }

        return $out;
    }

    /**
     * Matricules actifs de la « Liste TVA » du référentiel pétrole, sans zéros à gauche.
     *
     * @return array<string, true>
     */
    public function matriculesPetroliers(): array
    {
        return array_fill_keys(array_map('strval', $this->connexion->fetchFirstColumn(self::LISTE_TVA.' ORDER BY 1')), true);
    }

    // ------------------------------------------------------------------ totaux

    /**
     * Mandats par statut et motif, jusqu'à la date.
     *
     * @return list<array{statut: string, motif: ?string, nombre: int, montant: string, montant_ig: string}>
     */
    public function totauxMandats(int $executionId, string $jusquau): array
    {
        return array_map(static fn (array $l): array => [
            'statut' => (string) $l['statut'],
            'motif' => $l['motif_non_retrouve'] !== null ? (string) $l['motif_non_retrouve'] : null,
            'nombre' => (int) $l['nombre'],
            'montant' => (string) $l['montant'],
            'montant_ig' => (string) $l['montant_ig'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT m.statut, m.motif_non_retrouve, count(*) AS nombre, sum(m.montant) AS montant, coalesce(sum(r.montant), 0) AS montant_ig '
            .self::MANDATS.' WHERE m.execution_id = :id AND m.dat_regl <= :d GROUP BY 1, 2',
            ['id' => $executionId, 'd' => $jusquau],
        ));
    }

    /**
     * Mandats retenus à vérifier : matricule différent, montant présent plusieurs fois.
     *
     * @return array{matricule_different: array{nombre: int, montant: string}, montant_multiple: array{nombre: int, montant: string}}
     */
    public function totauxAVerifier(int $executionId, string $jusquau): array
    {
        $l = $this->connexion->fetchAssociative(
            'SELECT count(*) FILTER (WHERE matricule_different) AS n1, coalesce(sum(montant) FILTER (WHERE matricule_different), 0) AS m1,
                    count(*) FILTER (WHERE montant_multiple) AS n2, coalesce(sum(montant) FILTER (WHERE montant_multiple), 0) AS m2
             FROM sof_tva_mandat WHERE execution_id = :id AND dat_regl <= :d',
            ['id' => $executionId, 'd' => $jusquau],
        ) ?: [];

        return [
            'matricule_different' => ['nombre' => (int) ($l['n1'] ?? 0), 'montant' => (string) ($l['m1'] ?? '0')],
            'montant_multiple' => ['nombre' => (int) ($l['n2'] ?? 0), 'montant' => (string) ($l['m2'] ?? '0')],
        ];
    }

    /**
     * Mandats retenus de l'exercice, pour leur montant IG, par ligne SROT, mois et société.
     *
     * @return list<array{ligne_srot: string, mois: int, petrole: bool, montant: string}>
     */
    public function retenus(int $executionId): array
    {
        return array_map(static fn (array $l): array => [
            'ligne_srot' => (string) $l['ligne_srot'],
            'mois' => (int) $l['mois'],
            'petrole' => (bool) $l['petrole'],
            'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            'SELECT m.ligne_srot, m.mois, m.petrole, sum(r.montant) AS montant '.self::MANDATS.'
             WHERE m.execution_id = :id AND m.statut = :statut AND m.ligne_srot IS NOT NULL GROUP BY 1, 2, 3 ORDER BY 1, 2, 3',
            ['id' => $executionId, 'statut' => MandatTva::RETENU],
        ));
    }

    // ------------------------------------------------------------------ listes

    /**
     * @param array<string, mixed> $filtres statut, exercice, petrole, alerte, ligne_srot, mois, recherche
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerMandats(int $executionId, string $jusquau, array $filtres, string $ordre, int $page, int $parPage): array
    {
        $where = ['m.execution_id = :id', 'm.dat_regl <= :jusquau'];
        $params = ['id' => $executionId, 'jusquau' => $jusquau];
        foreach (['statut' => 'm.statut', 'exercice' => 'm.exercice', 'ligne_srot' => 'm.ligne_srot', 'mois' => 'm.mois'] as $cle => $colonne) {
            if (($filtres[$cle] ?? null) !== null) {
                $where[] = $colonne.' = :'.$cle;
                $params[$cle] = $filtres[$cle];
            }
        }
        if (($filtres['petrole'] ?? null) !== null) {
            $where[] = $filtres['petrole'] ? 'm.petrole' : 'NOT m.petrole';
        }
        $alerte = match ($filtres['alerte'] ?? null) {
            'MATRICULE_DIFFERENT' => 'm.matricule_different',
            'MONTANT_MULTIPLE' => 'm.montant_multiple',
            MandatTva::MOTIF_SANS_NATURE, MandatTva::MOTIF_COMPENSATION => 'm.motif_non_retrouve = :alerte',
            'INTROUVABLE' => "m.statut = '".MandatTva::NON_RETROUVE."' AND m.motif_non_retrouve IS NULL",
            'DECISION' => 'd.id IS NOT NULL',
            default => null,
        };
        if ($alerte !== null) {
            $where[] = $alerte;
            if (str_contains($alerte, ':alerte')) {
                $params['alerte'] = $filtres['alerte'];
            }
        }
        $this->filtrerRecherche($where, $params, (string) ($filtres['recherche'] ?? ''), ['m.n_emis', 'm.matricule', 'm.beneficiaire', 'r.n_regl'], 'm.montant');

        return $this->paginer(
            'm.*, r.cle AS r_cle, r.d_cpta AS r_d_cpta, r.n_regl AS r_n_regl, r.poste AS r_poste, r.matricule AS r_matricule, r.tiers AS r_tiers,
             r.montant AS r_montant, r.nature AS r_nature, d.decision, d.motif, d.decide_par, d.decide_le',
            self::MANDATS.' WHERE '.implode(' AND ', $where),
            'm.montant',
            $params,
            $ordre,
            $page,
            $parPage,
        );
    }

    /**
     * Règlements admis qu'aucun mandat n'explique.
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerReglementsSansMandat(int $executionId, string $jusquau, string $recherche, string $ordre, int $page, int $parPage): array
    {
        $where = ['r.execution_id = :id', 'r.admis', 'r.d_cpta <= :jusquau', 'NOT EXISTS (SELECT 1 FROM sof_tva_mandat m WHERE m.reglement_id = r.id)'];
        $params = ['id' => $executionId, 'jusquau' => $jusquau];
        $this->filtrerRecherche($where, $params, $recherche, ['r.n_regl', 'r.matricule', 'r.tiers'], 'r.montant');

        return $this->paginer('r.*', 'FROM sof_tva_reglement_ig r WHERE '.implode(' AND ', $where), 'r.montant', $params, $ordre, $page, $parPage);
    }

    /**
     * Règlements admis encore libres, par montant.
     *
     * @param list<string> $montants
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function reglementsLibres(int $executionId, array $montants): array
    {
        $out = [];
        if ($montants === []) {
            return $out;
        }
        foreach ($this->connexion->fetchAllAssociative(
            'SELECT r.* FROM sof_tva_reglement_ig r
             WHERE r.execution_id = :id AND r.admis AND r.montant = ANY(CAST(:montants AS NUMERIC[]))
               AND NOT EXISTS (SELECT 1 FROM sof_tva_mandat m WHERE m.reglement_id = r.id)
             ORDER BY r.d_cpta, r.id',
            ['id' => $executionId, 'montants' => '{'.implode(',', array_unique($montants)).'}'],
        ) as $l) {
            $out[bcadd((string) $l['montant'], '0', 2)][] = $l;
        }

        return $out;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<array<string, mixed>>
     */
    public function lireMandats(int $executionId, array $ids): array
    {
        return $this->connexion->fetchAllAssociative(
            'SELECT m.id, m.cle, m.dat_regl, m.mois, m.montant, m.matricule, m.statut, m.reglement_id, d.decision, d.cle_reglement, d.motif '.self::MANDATS.'
             WHERE m.execution_id = :id AND m.id = ANY(CAST(:ids AS INT[])) ORDER BY m.id',
            ['id' => $executionId, 'ids' => '{'.implode(',', $ids).'}'],
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function lireReglement(int $executionId, int $id): ?array
    {
        return $this->connexion->fetchAssociative(
            'SELECT r.*, EXISTS (SELECT 1 FROM sof_tva_mandat m WHERE m.reglement_id = r.id) AS pris FROM sof_tva_reglement_ig r WHERE r.execution_id = :e AND r.id = :id',
            ['e' => $executionId, 'id' => $id],
        ) ?: null;
    }

    // ------------------------------------------------------------------ restes à payer

    /**
     * Restes à payer à la date, du plus gros au plus petit.
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    public function paginerRestes(int $executionId, string $date, ?bool $petrole, ?string $emission, string $recherche, string $ordre, int $page, int $parPage): array
    {
        $where = ['1 = 1'];
        $params = ['id' => $executionId, 'date' => $date, 'paye_apres' => ResteAPayerTva::PAYE_APRES];
        if ($petrole !== null) {
            $where[] = $petrole ? 'p.petrole' : 'NOT p.petrole';
        }
        if ($emission !== null) {
            $where[] = "to_char(p.d_emis, 'YYYY-MM') LIKE :emission";
            $params['emission'] = $emission.'%';
        }
        $this->filtrerRecherche($where, $params, $recherche, ['p.n_emis', 'p.matricule', 'p.beneficiaire', 'p.objet'], 'p.montant');

        return $this->paginer('p.*', 'FROM ('.self::restesA().') p WHERE '.implode(' AND ', $where), 'p.montant', $params, $ordre, $page, $parPage);
    }

    /**
     * @return list<array{emission: string, petrole: bool, nombre: int, montant: string}> par mois d'émission (AAAA-MM)
     */
    public function totauxRestes(int $executionId, string $date): array
    {
        return array_map(static fn (array $l): array => [
            'emission' => (string) $l['emission'], 'petrole' => (bool) $l['petrole'], 'nombre' => (int) $l['nombre'], 'montant' => (string) $l['montant'],
        ], $this->connexion->fetchAllAssociative(
            "SELECT to_char(p.d_emis, 'YYYY-MM') AS emission, p.petrole, count(*) AS nombre, sum(p.montant) AS montant FROM (".self::restesA().') p GROUP BY 1, 2 ORDER BY 1, 2',
            ['id' => $executionId, 'date' => $date, 'paye_apres' => ResteAPayerTva::PAYE_APRES],
        ));
    }

    /**
     * Restes à payer à une date antérieure ou égale à la date de situation : ceux de l'extraction, plus
     * les mandats de l'exercice émis avant la date et réglés après.
     */
    private static function restesA(): string
    {
        return "SELECT x.*, ltrim(coalesce(x.matricule, ''), '0') IN (".self::LISTE_TVA.") AS petrole FROM (
                    SELECT 'R' || id AS ref, genre, n_emis, n_regl, d_emis, d_regl, poste, mode_reglement, matricule, beneficiaire, montant, objet, blocage
                    FROM sof_tva_rap WHERE execution_id = :id AND d_emis <= :date
                    UNION ALL
                    SELECT 'M' || id, CAST(:paye_apres AS VARCHAR), n_emis, n_regl, d_emis, dat_regl, poste, mode_reglement, matricule, beneficiaire, montant, objet, NULL
                    FROM sof_tva_mandat WHERE execution_id = :id AND d_emis <= :date AND dat_regl > :date
                ) x";
    }

    // ------------------------------------------------------------------ outils

    /**
     * Opérations d'un mois saisi à la main sur ces lignes SROT (elles s'ajouteraient à la chaîne).
     *
     * @param list<string> $codes
     *
     * @return list<int>
     */
    public function moisAvecSaisieManuelle(int $annee, array $codes): array
    {
        return array_map('intval', $this->connexion->fetchFirstColumn(
            "SELECT DISTINCT mois FROM sof_montant_mensuel WHERE exercice_annee = :a AND origine = 'MANUEL' AND montant <> 0
             AND rubrique_code = ANY(CAST(:codes AS TEXT[])) ORDER BY mois",
            ['a' => $annee, 'codes' => '{'.implode(',', $codes).'}'],
        ));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array{lignes: list<array<string, mixed>>, total: int, montant: string}
     */
    private function paginer(string $colonnes, string $depuis, string $montant, array $params, string $ordre, int $page, int $parPage): array
    {
        $resume = $this->connexion->fetchAssociative("SELECT count(*) AS total, coalesce(sum($montant), 0) AS montant $depuis", $params) ?: [];

        return [
            'lignes' => $this->connexion->fetchAllAssociative(
                "SELECT $colonnes $depuis ORDER BY $ordre".sprintf(' LIMIT %d OFFSET %d', max(1, $parPage), max(0, ($page - 1) * $parPage)),
                $params,
            ),
            'total' => (int) ($resume['total'] ?? 0),
            'montant' => (string) ($resume['montant'] ?? '0'),
        ];
    }

    /**
     * @param list<string>         $where
     * @param array<string, mixed> $params
     * @param list<string>         $colonnes
     */
    private function filtrerRecherche(array &$where, array &$params, string $recherche, array $colonnes, string $montant): void
    {
        $recherche = trim($recherche);
        if ($recherche === '') {
            return;
        }
        $conditions = array_map(static fn (string $c): string => $c.' ILIKE :motif', $colonnes);
        $params['motif'] = '%'.addcslashes($recherche, '%_\\').'%';
        $nombre = (string) preg_replace('/[\s\x{00A0}\x{202F}]/u', '', str_replace(',', '.', $recherche));
        if (preg_match('/^\d+(\.\d*)?$/', $nombre) === 1) {
            $conditions[] = 'CAST('.$montant.' AS TEXT) LIKE :nombre';
            $params['nombre'] = $nombre.'%';
        }
        $where[] = '('.implode(' OR ', $conditions).')';
    }
}
