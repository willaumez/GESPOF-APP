<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Shared\ExternalSource\DatabaseReader;

/**
 * Lecture Oracle (SGP) des scripts SQL du Service des Opérations Financières.
 */
class ScriptPoolSof
{
    /** @var array<string, string> */
    private array $sqlFichierCache = [];

    /** @var array<string, list<string>> */
    private array $sqlMultiCache = [];

    public function __construct(private readonly DatabaseReader $databaseReader)
    {
    }

    /**
     * Recettes douanières Hors RUSID (requête 1) pour les comptes du référentiel.
     * Disponibilité B pour tous ; N aussi pour les comptes sans « opérations bancaires seulement ».
     *
     * @param list<string> $comptes           comptes actifs des types Hors RUSID
     * @param list<string> $bancaireSeulement ceux qui ne prennent que les disponibilités B
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesDouanieresCompte(
        string $dateDebut,
        string $dateFin,
        array $comptes,
        array $bancaireSeulement = [],
    ): array {
        $comptes = $this->listeComptes($comptes);
        if ($comptes === []) {
            return [];
        }
        $numeraire = array_values(array_diff($comptes, $this->listeComptes($bancaireSeulement)));

        [$horsRusid] = $this->chargerRequetesRecettesDouanieres();
        $params = ['date_deb' => $dateDebut, 'date_fin' => $dateFin];
        $sql = str_replace(
            ['{{comptes_list}}', '{{comptes_numeraire}}'],
            [$this->variablesListe('compte', $comptes, $params), $this->variablesListe('numeraire', $numeraire, $params)],
            $horsRusid,
        );

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * Recettes douanières RUSID (requête 2, vue MCPT GTR.V_FMI) : montants en FCFA par mois,
     * poste comptable et compte.
     *
     * @param list<string> $comptes comptes actifs des types RUSID
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesDouanieresRusid(string $dateDebut, string $dateFin, array $comptes): array
    {
        $comptes = $this->listeComptes($comptes);
        if ($comptes === []) {
            return [];
        }
        [, $rusid] = $this->chargerRequetesRecettesDouanieres();
        $params = ['date_deb' => $dateDebut, 'date_fin' => $dateFin];
        $sql = str_replace('{{comptes_list}}', $this->variablesListe('compte', $comptes, $params), $rusid);

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * Contrôle (requête 3) : comptes qui commencent par un préfixe de type, ont des opérations
     * sur la période et ne sont pas dans le référentiel.
     *
     * @param list<string> $prefixes          préfixes de contrôle des types (ex. 4784-1)
     * @param list<string> $comptesReferences tous les comptes du référentiel
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesDouanieresNonReferences(
        string $dateDebut,
        string $dateFin,
        array $prefixes,
        array $comptesReferences,
    ): array {
        $prefixes = $this->listeComptes($prefixes);
        if ($prefixes === []) {
            return [];
        }
        [, , $controle] = $this->chargerRequetesRecettesDouanieres();
        $params = ['date_deb' => $dateDebut, 'date_fin' => $dateFin];
        $conditions = [];
        foreach ($prefixes as $i => $prefixe) {
            $conditions[] = 'dope.c_it LIKE :prefixe_'.$i;
            $params['prefixe_'.$i] = addcslashes($prefixe, '%_').'%';
        }
        // Référentiel vide : une valeur impossible (NOT IN (NULL) ne renverrait rien).
        $references = $this->listeComptes($comptesReferences) ?: ['-'];
        $sql = str_replace(
            ['{{prefixes}}', '{{comptes_list}}'],
            [implode(' OR ', $conditions), $this->variablesListe('compte', $references, $params)],
            $controle,
        );

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * @param list<mixed> $comptes
     *
     * @return list<string> sans doublon, triés, sans valeur vide
     */
    private function listeComptes(array $comptes): array
    {
        $liste = array_values(array_unique(array_filter(
            array_map(static fn (mixed $c): string => trim((string) $c), $comptes),
            static fn (string $c): bool => $c !== '',
        )));
        sort($liste, \SORT_STRING);

        return $liste;
    }

    /**
     * Variables :{prefixe}_0, :{prefixe}_1… ajoutées aux paramètres ; « NULL » pour une liste vide.
     *
     * @param list<string>         $valeurs
     * @param array<string, mixed> $params
     */
    private function variablesListe(string $prefixe, array $valeurs, array &$params): string
    {
        if ($valeurs === []) {
            return 'NULL';
        }
        $variables = [];
        foreach ($valeurs as $i => $valeur) {
            $variables[] = ':'.$prefixe.'_'.$i;
            $params[$prefixe.'_'.$i] = $valeur;
        }

        return implode(', ', $variables);
    }

    /**
     * Recettes pétrolières — OP BEAC agrégé (STAT.VM_REC_BEAC).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresOpBeac(string $dateDebut, string $dateFin): array
    {
        $sql = $this->chargerSql('model-automatise-recettes-petroliere-op-beac.sql');

        return $this->databaseReader->executeQuery($sql, [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ]);
    }

    /**
     * Recettes pétrolières — états par compte (détail OP_BEAC + E-TAX).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresEtatParCompte(string $dateDebut, string $dateFin): array
    {
        [$detail] = $this->chargerRequetesEtatParCompte();

        return $this->databaseReader->executeQuery($detail, [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ]);
    }

    /**
     * Toutes les lignes E-TAX (sgp_liir_det) des références de la période.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresEtatParCompteDetailsEtaxPeriode(
        string $dateDebut,
        string $dateFin,
    ): array {
        [, $detailsPeriode] = $this->chargerRequetesEtatParCompte();

        return $this->databaseReader->executeQuery($detailsPeriode, [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ]);
    }

    /**
     * Lignes du détail E-TAX (sgp_liir_det) pour une référence.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresEtatParCompteDetailEtax(string $refEtax): array
    {
        [, , $lignesDetail] = $this->chargerRequetesEtatParCompte();

        return $this->databaseReader->executeQuery($lignesDetail, [
            'ref_etax' => $refEtax,
        ]);
    }

    /**
     * Recettes pétrolières — étape B (compte 1812-201, N/A inclus).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieres1812201(string $dateDebut, string $dateFin): array
    {
        $sql = $this->chargerSql('model-automatise-recettes-petroliere-1812-201.sql');

        return $this->databaseReader->executeQuery($sql, [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ]);
    }

    /**
     * Recettes pétrolières — opérations IG VIDR / F1 (numéraire + bancaire).
     *
     * @param list<string> $comptes
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresVidr(
        string $dateDebut,
        string $dateFin,
        array $comptes,
    ): array {
        $comptes = array_values(array_unique(array_filter(
            array_map(static fn (mixed $c): string => trim((string) $c), $comptes),
            static fn (string $c): bool => $c !== '',
        )));
        sort($comptes, \SORT_STRING);
        if ($comptes === []) {
            return [];
        }

        $sql = $this->chargerSql('model-automatise-recettes-petroliere-vidr.sql');
        $params = [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ];
        $placeholders = [];
        foreach ($comptes as $i => $compte) {
            $placeholders[] = ':compte_'.$i;
            $params['compte_'.$i] = $compte;
        }
        $sql = str_replace('{{comptes_list}}', implode(', ', $placeholders), $sql);

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * Recettes pétrolières — paiements OP BEAC ligne par ligne (détail de STAT.VM_REC_BEAC),
     * limités aux codes motif donnés.
     *
     * @param list<string> $codesMotif
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesPetrolieresPaiementsOpBeac(
        string $dateDebut,
        string $dateFin,
        array $codesMotif,
    ): array {
        $codesMotif = array_values(array_unique(array_filter(
            array_map(static fn (mixed $c): string => trim((string) $c), $codesMotif),
            static fn (string $c): bool => $c !== '',
        )));
        if ($codesMotif === []) {
            return [];
        }

        $sql = $this->chargerSql('petrole-op-beac-paiements.sql');
        $params = [
            'date_debut' => $dateDebut,
            'date_fin' => $dateFin,
        ];
        $placeholders = [];
        foreach ($codesMotif as $i => $code) {
            $placeholders[] = ':code_'.$i;
            $params['code_'.$i] = $code;
        }
        $sql = str_replace('{{codes_list}}', implode(', ', $placeholders), $sql);

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * Avances au budget — compte 4701-5* (État).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesAvancesBudgetEtat(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-avances-budget-etat.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Avances au budget — compte 4706-1* (Poste).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesAvancesBudgetPoste(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-avances-budget-poste.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Règlements de l'exercice (origine budgétaire B).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesReglementExercice(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-reglement-exercice.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Règlements sur ordonnances mode BOP (F2 · XRGV) — 1er janvier → date.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesReglementsOrdonnancesXrgv(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-reglements-ordonnances-xrgv.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Crédits délégués — compte 4742-%.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesCreditsDelegues(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-reglements-credits-delegues.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Règlements TVA-IG — compte 4781-31 / nature 81.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesReglementsTvaIg(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-reglements-tva-ig.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Remboursements de TVA de l'exercice (DC) — compte 4781-31 / nature 81.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesRemboursementsTvaExercice(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-remboursements-tva-exercice.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Restes à payer TVA — compte 4781-31 / nature 81 : mandats émis jusqu'à la date de fin,
     * quel que soit leur exercice.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesResteAPayer478131(string $dateFin): array
    {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('depenses-reste-a-payer-4781-31.sql'),
            ['d_fin' => $dateFin],
        );
    }

    /**
     * États de liquidation (déversements IG — SOLDE ETAT / PENSIONS).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDepensesEtatsLiquidation(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'depenses-etats-liquidation.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Mouvements de fonds et effets (VIDR) — un motif LIKE à la fois.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireMouvementsFondsEffets(
        string $dateDebut,
        string $dateFin,
        string $compteLike,
    ): array {
        $sql = $this->chargerSql('mouvements-fonds-effets-vidr.sql');

        return $this->databaseReader->executeQuery($sql, [
            'd_debut' => $dateDebut,
            'd_fin' => $dateFin,
            'compte' => $compteLike,
        ]);
    }

    /**
     * RAP mode BOP (F14 · XRAV) — :d_debut (souvent 01/01/2014) → :d_fin (date de valeur).
     * Reconstitue le RAP à la date de valeur (SPEC-RAP-situation §2.1).
     * Requête à vérifier par Williams.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDcRapModeBop(string $dateDebut, string $dateFin): array
    {
        return $this->extraireDepensesPeriode(
            'dc-rap-mode-bop-xrav.sql',
            $dateDebut,
            $dateFin,
        );
    }

    /**
     * Ordonnances visées (F3 · XLOP) — :d_debut, :d_fin, :ex.
     * Requête à vérifier par Williams.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDcOrdonnancesVisees(
        string $dateDebut,
        string $dateFin,
        int $exercice,
    ): array {
        $sql = $this->chargerSql('dc-ordonnances-visees-xlop.sql');

        return $this->databaseReader->executeQuery($sql, [
            'd_debut' => $dateDebut,
            'd_fin' => $dateFin,
            'ex' => $exercice,
        ]);
    }

    /**
     * Situation des crédits délégués (F6 · CDEL) — :exercice (tous les postes).
     * Lit P_CDEL + STAT.RECAP_AD_VECTIS (SPEC-RAP-situation §2.2).
     * Requête à vérifier par Williams.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireDcSituationCreditsDelegues(
        int $exercice,
        ?string $posteComptable = null,
    ): array {
        unset($posteComptable);
        $sql = $this->chargerSql('dc-situation-credits-delegues-cdel.sql');

        return $this->databaseReader->executeQuery($sql, [
            'exercice' => $exercice,
        ]);
    }

    /**
     * KPIs agrégés XRAV (nb / SUM RAP / SUM M_BRUT) — même pipeline que le détail lean.
     *
     * @return array{nb_lignes: int, total_rap: string, total_m_brut: string}
     */
    public function extraireDcRapModeBopKpis(string $dateDebut, string $dateFin): array
    {
        $rows = $this->databaseReader->executeQuery(
            $this->chargerSql('dc-rap-mode-bop-xrav-kpis.sql'),
            ['d_debut' => $dateDebut, 'd_fin' => $dateFin],
        );
        $row = $rows[0] ?? [];

        return [
            'nb_lignes' => (int) ($row['nb_lignes'] ?? $row['NB_LIGNES'] ?? 0),
            'total_rap' => LigneImportUtilitaire::montant(
                (string) ($row['total_rap'] ?? $row['TOTAL_RAP'] ?? '0'),
            ),
            'total_m_brut' => LigneImportUtilitaire::montant(
                (string) ($row['total_m_brut'] ?? $row['TOTAL_M_BRUT'] ?? '0'),
            ),
        ];
    }

    /**
     * KPIs agrégés CDEL (nb / SUM M_DEL / M_REGL / RAP).
     *
     * @return array{nb_lignes: int, total_m_del: string, total_m_regl: string, total_rap: string}
     */
    public function extraireDcSituationCreditsDeleguesKpis(int $exercice): array
    {
        $rows = $this->databaseReader->executeQuery(
            $this->chargerSql('dc-situation-credits-delegues-cdel-kpis.sql'),
            ['exercice' => $exercice],
        );
        $row = $rows[0] ?? [];

        return [
            'nb_lignes' => (int) ($row['nb_lignes'] ?? $row['NB_LIGNES'] ?? 0),
            'total_m_del' => LigneImportUtilitaire::montant(
                (string) ($row['total_m_del'] ?? $row['TOTAL_M_DEL'] ?? '0'),
            ),
            'total_m_regl' => LigneImportUtilitaire::montant(
                (string) ($row['total_m_regl'] ?? $row['TOTAL_M_REGL'] ?? '0'),
            ),
            'total_rap' => LigneImportUtilitaire::montant(
                (string) ($row['total_rap'] ?? $row['TOTAL_RAP'] ?? '0'),
            ),
        ];
    }

    /**
     * Exécute un fichier SQL du dossier Sql/ (ex. baseline pour comparaison).
     *
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    public function extraireFichierSql(string $fichier, array $params = []): array
    {
        return $this->databaseReader->executeQuery($this->chargerSql($fichier), $params);
    }

    /**
     * Recettes fiscales IG, format VIDR, pour les comptes du référentiel. Disponibilités N et B ;
     * toutes pour les comptes « disponibilité d'ordre ».
     *
     * @param list<string> $comptes            comptes actifs
     * @param list<string> $disponibiliteOrdre ceux pris quelle que soit la disponibilité
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesFiscalesVidr(
        string $dateDebut,
        string $dateFin,
        array $comptes,
        array $disponibiliteOrdre = [],
    ): array {
        return $this->extraireComptesFiscaux('recettes-fiscales-1812-4781-4783-vidr.sql', $dateDebut, $dateFin, $comptes, $disponibiliteOrdre);
    }

    /**
     * Recettes fiscales › Traitement du mois : mêmes opérations, réduites aux colonnes de la chaîne
     * (deux fois plus rapide que le format VIDR complet).
     *
     * @param list<string> $comptes            comptes actifs
     * @param list<string> $disponibiliteOrdre ceux pris quelle que soit la disponibilité
     *
     * @return list<array<string, mixed>>
     */
    public function extraireRecettesFiscalesTraitement(
        string $dateDebut,
        string $dateFin,
        array $comptes,
        array $disponibiliteOrdre = [],
    ): array {
        return $this->extraireComptesFiscaux('fiscal-traitement-operations.sql', $dateDebut, $dateFin, $comptes, $disponibiliteOrdre);
    }

    /**
     * @param list<string> $comptes
     * @param list<string> $disponibiliteOrdre
     *
     * @return list<array<string, mixed>>
     */
    private function extraireComptesFiscaux(
        string $fichier,
        string $dateDebut,
        string $dateFin,
        array $comptes,
        array $disponibiliteOrdre,
    ): array {
        $comptes = $this->listeComptes($comptes);
        if ($comptes === []) {
            return [];
        }
        $params = ['d_debut' => $dateDebut, 'd_fin' => $dateFin];
        $sql = str_replace(
            ['{{comptes_list}}', '{{comptes_ordre}}'],
            [
                $this->variablesListe('compte', $comptes, $params),
                $this->variablesListe('ordre', $this->listeComptes($disponibiliteOrdre), $params),
            ],
            $this->chargerSql($fichier),
        );

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /**
     * Remboursements TVA › Traitement du mois : mandats DC réglés (XRGM) sur la période.
     *
     * @param list<string> $comptes
     * @param list<string> $natures
     *
     * @return list<array<string, mixed>>
     */
    public function extraireTvaMandats(string $dateDebut, string $dateFin, array $comptes, array $natures): array
    {
        return $this->extraireTva('tva-traitement-mandats-dc.sql', ['d_debut' => $dateDebut, 'd_fin' => $dateFin], $comptes, $natures);
    }

    /**
     * Remboursements TVA › Traitement du mois : règlements IG (VIDR) en numéraire et bancaire, avec
     * ceux qui n'ont pas de nature.
     *
     * @param list<string> $comptes
     * @param list<string> $natures
     *
     * @return list<array<string, mixed>>
     */
    public function extraireTvaReglements(string $dateDebut, string $dateFin, array $comptes, array $natures): array
    {
        return $this->extraireTva('tva-traitement-reglements-ig.sql', ['d_debut' => $dateDebut, 'd_fin' => $dateFin], $comptes, $natures);
    }

    /**
     * Remboursements TVA › Traitement du mois : restes à payer (XRAM) à la date de situation.
     *
     * @param list<string> $comptes
     * @param list<string> $natures
     *
     * @return list<array<string, mixed>>
     */
    public function extraireTvaRestesAPayer(string $dateFin, array $comptes, array $natures): array
    {
        return $this->extraireTva('tva-traitement-restes-a-payer.sql', ['d_fin' => $dateFin], $comptes, $natures);
    }

    /**
     * @param array<string, mixed> $params
     * @param list<string>         $comptes
     * @param list<string>         $natures
     *
     * @return list<array<string, mixed>>
     */
    private function extraireTva(string $fichier, array $params, array $comptes, array $natures): array
    {
        $comptes = $this->listeComptes($comptes);
        if ($comptes === []) {
            return [];
        }
        $sql = str_replace(
            ['{{comptes_list}}', '{{natures_list}}'],
            [$this->variablesListe('compte', $comptes, $params), $this->variablesListe('nature', $this->listeComptes($natures), $params)],
            $this->chargerSql($fichier),
        );

        return $this->databaseReader->executeQuery($sql, $params);
    }

    /** Libellé d'un compte (GTR.VBAL), valeur en cours d'abord ; null si absent. */
    public function libelleCompte(string $compte): ?string
    {
        $lignes = $this->databaseReader->executeQuery(
            'SELECT COALESCE(v.l_it_l, v.l_it) AS libelle FROM GTR.VBAL v WHERE v.c_it = :compte
             ORDER BY CASE WHEN v.d_fin_val IS NULL THEN 0 ELSE 1 END, v.d_deb_val DESC',
            ['compte' => $compte],
        );

        return self::libelleLu($lignes);
    }

    /**
     * Libellés de plusieurs comptes (GTR.VBAL).
     *
     * @param list<string> $comptes
     *
     * @return array<string, string> compte → libellé, pour les comptes trouvés
     */
    public function libellesComptes(array $comptes): array
    {
        $out = [];
        // Oracle limite une liste IN à 1 000 valeurs.
        foreach (array_chunk(array_values(array_unique($comptes)), 500) as $paquet) {
            $params = [];
            foreach ($paquet as $i => $compte) {
                $params['compte_'.$i] = $compte;
            }
            foreach ($this->databaseReader->executeQuery(sprintf(
                'SELECT v.c_it AS compte, MAX(COALESCE(v.l_it_l, v.l_it)) KEEP (DENSE_RANK LAST ORDER BY v.d_deb_val) AS libelle
                 FROM GTR.VBAL v WHERE v.c_it IN (:%s) GROUP BY v.c_it',
                implode(', :', array_keys($params)),
            ), $params) as $l) {
                $l = array_change_key_case($l);
                $libelle = trim((string) ($l['libelle'] ?? ''));
                if ($libelle !== '') {
                    $out[(string) $l['compte']] = mb_substr($libelle, 0, 255);
                }
            }
        }

        return $out;
    }

    /**
     * Correspondants — montants d'un mois par compte et par sens (RECETTE, DEPENSE).
     *
     * @param list<string> $comptes  comptes exacts
     * @param list<string> $prefixes débuts de compte (« 4443- »)
     *
     * @return list<array<string, mixed>>
     */
    public function extraireCorrespondantsMontants(string $dateDebut, string $dateFin, array $comptes, array $prefixes): array
    {
        $params = ['d_debut' => $dateDebut, 'd_fin' => $dateFin];
        $conditions = [];
        foreach ($prefixes as $i => $prefixe) {
            $conditions[] = 'dope.c_it LIKE :prefixe_'.$i;
            $params['prefixe_'.$i] = $prefixe.'%';
        }
        $variables = [];
        foreach ($comptes as $i => $compte) {
            $variables[] = ':compte_'.$i;
            $params['compte_'.$i] = $compte;
        }
        foreach (array_chunk($variables, 500) as $paquet) {
            $conditions[] = 'dope.c_it IN ('.implode(', ', $paquet).')';
        }
        if ($conditions === []) {
            return [];
        }

        return array_map(
            static fn (array $l): array => array_change_key_case($l),
            $this->databaseReader->executeQuery(
                str_replace('{{comptes}}', implode(' OR ', $conditions), $this->chargerSql('correspondants-traitement-montants.sql')),
                $params,
            ),
        );
    }

    /**
     * Correspondants — règlements d'un compte pour une période et un sens.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireCorrespondantsOperations(string $dateDebut, string $dateFin, string $compte, bool $depenses): array
    {
        return array_map(
            static fn (array $l): array => array_change_key_case($l),
            $this->databaseReader->executeQuery($this->chargerSql('correspondants-traitement-operations.sql'), [
                'd_debut' => $dateDebut, 'd_fin' => $dateFin, 'compte' => $compte, 'depense' => $depenses ? 1 : 0,
            ]),
        );
    }

    /** Libellé d'une nature de recette (GTR.NATU) ; null si absente. */
    public function libelleNature(string $table, string $nature): ?string
    {
        $lignes = $this->databaseReader->executeQuery(
            'SELECT n.l_nat AS libelle FROM GTR.NATU n WHERE n.c_typnat = :table_nature AND n.c_nat = :nature',
            ['table_nature' => (int) $table, 'nature' => (int) $nature],
        );

        return self::libelleLu($lignes);
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private static function libelleLu(array $lignes): ?string
    {
        $libelle = trim((string) ($lignes[0]['LIBELLE'] ?? $lignes[0]['libelle'] ?? ''));

        return $libelle !== '' ? (string) preg_replace('/\s+/', ' ', $libelle) : null;
    }

    /**
     * Exécution hybride — XRGV agrégé titre × G_NAT.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireExecutionXrgvAgregTitreGnat(
        string $dateDebut,
        string $dateFin,
        string $titre2Mode = 'classeur',
    ): array {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('execution-xrgv-agreg-titre-gnat.sql'),
            [
                'd_debut' => $dateDebut,
                'd_fin' => $dateFin,
                'titre2_mode' => $titre2Mode === 'script' ? 'script' : 'classeur',
            ],
        );
    }

    /**
     * Exécution hybride — XRGV agrégé mission × prog.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireExecutionXrgvAgregMissionProg(
        string $dateDebut,
        string $dateFin,
        string $titre2Mode = 'classeur',
    ): array {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('execution-xrgv-agreg-mission-prog.sql'),
            [
                'd_debut' => $dateDebut,
                'd_fin' => $dateFin,
                'titre2_mode' => $titre2Mode === 'script' ? 'script' : 'classeur',
            ],
        );
    }

    /**
     * Exécution hybride — XLOP agrégé titre × G_NAT.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireExecutionXlopAgregTitreGnat(
        string $dateDebut,
        string $dateFin,
        int $exercice,
    ): array {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('execution-xlop-agreg-titre-gnat.sql'),
            [
                'd_debut' => $dateDebut,
                'd_fin' => $dateFin,
                'ex' => $exercice,
            ],
        );
    }

    /**
     * Exécution hybride — XLOP agrégé mission × prog.
     *
     * @return list<array<string, mixed>>
     */
    public function extraireExecutionXlopAgregMissionProg(
        string $dateDebut,
        string $dateFin,
        int $exercice,
    ): array {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('execution-xlop-agreg-mission-prog.sql'),
            [
                'd_debut' => $dateDebut,
                'd_fin' => $dateFin,
                'ex' => $exercice,
            ],
        );
    }

    /**
     * Exécution — hors ordonnances (détail filtré anti-join XLOP ; RAP en PHP).
     *
     * @return list<array<string, mixed>>
     */
    public function extraireExecutionXrgvHorsOrdonnances(
        string $dateDebut,
        string $dateFin,
        int $exercice,
        string $titre2Mode = 'classeur',
    ): array {
        return $this->databaseReader->executeQuery(
            $this->chargerSql('execution-xrgv-hors-ordonnances.sql'),
            [
                'd_debut' => $dateDebut,
                'd_fin' => $dateFin,
                'ex' => $exercice,
                'titre2_mode' => $titre2Mode === 'script' ? 'script' : 'classeur',
            ],
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function extraireDepensesPeriode(string $fichier, string $dateDebut, string $dateFin): array
    {
        $sql = $this->chargerSql($fichier);

        return $this->databaseReader->executeQuery($sql, [
            'd_debut' => $dateDebut,
            'd_fin' => $dateFin,
        ]);
    }

    /**
     * Hors RUSID, RUSID, contrôle des comptes non référencés.
     *
     * @return array{0: string, 1: string, 2: string}
     */
    private function chargerRequetesRecettesDouanieres(): array
    {
        /** @var array{0: string, 1: string, 2: string} $requetes */
        $requetes = $this->chargerRequetesMultiples(
            'model-automatise-recettes-douanieres.sql',
            3,
        );

        return $requetes;
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function chargerRequetesEtatParCompte(): array
    {
        /** @var array{0: string, 1: string, 2: string} $requetes */
        $requetes = $this->chargerRequetesMultiples(
            'model-automatise-recettes-petroliere-etat-par-compte.sql',
            3,
        );

        return $requetes;
    }

    /**
     * @return list<string>
     */
    private function chargerRequetesMultiples(string $fichier, int $attendu): array
    {
        $cle = $fichier.'#'.$attendu;
        if (isset($this->sqlMultiCache[$cle])) {
            return $this->sqlMultiCache[$cle];
        }

        $sql = $this->chargerSql($fichier);
        $parties = array_values(array_filter(
            array_map('trim', explode(';', $sql)),
            static fn (string $partie): bool => $partie !== '',
        ));

        if (\count($parties) !== $attendu) {
            throw new \RuntimeException(sprintf(
                'Le fichier %s doit contenir exactement %d requête(s).',
                $fichier,
                $attendu,
            ));
        }

        return $this->sqlMultiCache[$cle] = $parties;
    }

    private function chargerSql(string $fichier): string
    {
        if (isset($this->sqlFichierCache[$fichier])) {
            return $this->sqlFichierCache[$fichier];
        }

        $chemin = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'Sql'.DIRECTORY_SEPARATOR.$fichier;
        $contenu = file_get_contents($chemin);
        if ($contenu === false) {
            throw new \RuntimeException(sprintf('Fichier SQL introuvable : %s', $fichier));
        }
        // BOM UTF-8 (souvent ajouté par PowerShell Set-Content) → invalide Oracle.
        if (str_starts_with($contenu, "\xEF\xBB\xBF")) {
            $contenu = substr($contenu, 3);
        }

        $lignes = preg_split('/\R/', $contenu) ?: [];
        $gardees = [];
        $dansBlocCommentaire = false;
        foreach ($lignes as $ligne) {
            $trim = ltrim($ligne);
            // Les blocs /* REQUETE DETAIL CONSERVEE */ restent dans le fichier
            // pour lecture humaine, mais ne sont PAS envoyés à Oracle.
            if ($dansBlocCommentaire) {
                if (str_contains($ligne, '*/')) {
                    $dansBlocCommentaire = false;
                }
                continue;
            }
            if (str_starts_with($trim, '/*')) {
                if (!str_contains($ligne, '*/')) {
                    $dansBlocCommentaire = true;
                }
                continue;
            }
            if ($trim === '' || str_starts_with($trim, '--')) {
                continue;
            }
            $gardees[] = $ligne;
        }

        return $this->sqlFichierCache[$fichier] = rtrim(implode("\n", $gardees), " \t\n\r;");
    }
}
