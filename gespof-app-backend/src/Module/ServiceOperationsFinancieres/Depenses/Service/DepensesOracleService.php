<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\OracleSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Page\OracleSnapshot;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDepensesOracleMapper;
use App\Module\ServiceOperationsFinancieres\Imports\Support\CleDoublonXrgv;
use App\Shared\Exception\DonneesInvalidesException;

class DepensesOracleService
{
    /** Cible de préchargement (SofOracleLignesCache::cleLecture). */
    public const LECTURE_ETATS_LIQUIDATION = 'depenses-etats-liquidation';

    public function __construct(
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly OracleSnapshotRepository $oracleSnapshotRepository,
    ) {
    }

    /**
     * Avances au budget — compte 4701-5* (État).
     *
     * @return array<string, mixed>
     */
    public function extraireAvancesEtat(string $dateDebut, string $dateFin, bool $force = false): array
    {
        return $this->extraireOperationsDope(
            $dateDebut,
            $dateFin,
            'avances_etat',
            'Avances au budget — État (4701-5*)',
            fn (string $d, string $f): array => $this->scriptPoolSof->extraireDepensesAvancesBudgetEtat($d, $f),
            'Aucune avance au budget (État) pour cette période.',
            'ig-avances-etat',
            $force,
        );
    }

    /**
     * Avances au budget — compte 4706-1* (Poste).
     *
     * @return array<string, mixed>
     */
    public function extraireAvancesPoste(string $dateDebut, string $dateFin, bool $force = false): array
    {
        return $this->extraireOperationsDope(
            $dateDebut,
            $dateFin,
            'avances_poste',
            'Avances au budget — Poste (4706-1*)',
            fn (string $d, string $f): array => $this->scriptPoolSof->extraireDepensesAvancesBudgetPoste($d, $f),
            'Aucune avance au budget (Poste) pour cette période.',
            'ig-avances-postes',
            $force,
        );
    }

    /**
     * Crédits délégués — compte 4742-%.
     *
     * @return array<string, mixed>
     */
    public function extraireCreditsDelegues(string $dateDebut, string $dateFin, bool $force = false): array
    {
        return $this->extraireOperationsDope(
            $dateDebut,
            $dateFin,
            'credits_delegues',
            'Crédits délégués (4742-)',
            fn (string $d, string $f): array => $this->scriptPoolSof->extraireDepensesCreditsDelegues($d, $f),
            'Aucun règlement sur crédits délégués pour cette période.',
            'ig-cdel-4742',
            $force,
        );
    }

    /**
     * Règlements sur ordonnances : export XRGV (depenses-reglements-ordonnances-xrgv.sql,
     * instantané dc-xrgv). Les doublons sur 20 colonnes sont marqués et sortent du total.
     *
     * @return array<string, mixed>
     */
    public function extraireReglements(string $dateDebut, string $dateFin, bool $force = false): array
    {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        if (!$force) {
            $depuisPg = $this->depuisSnapshotPg(
                'dc-xrgv',
                $debut,
                $fin,
                $dateDeb,
                $dateFinFmt,
                'reglements',
                'Règlements (ordonnances)',
                'Aucun règlement d\'ordonnance pour cette période.',
                fn (array $l): array => $this->normaliserReglementXrgv($l),
                'montant_regle',
            );
            if ($depuisPg !== null) {
                return $this->avecDoublonsXrgv($depuisPg);
            }

            return [
                'date_debut' => $dateDeb,
                'date_fin' => $dateFinFmt,
                'etape' => 'reglements',
                'etape_libelle' => 'Règlements (ordonnances)',
                'lignes' => [],
                'nombre' => 0,
                'total' => '0.00',
                'message' => 'Aucun règlement d\'ordonnance pour cette période.',
            ];
        }

        // Clé « xrgv » : les entrées de l'ancien script des règlements de l'exercice (retiré) ne
        // sont jamais relues.
        $cle = 'sof.ora.dc-xrgv.xrgv.'.$debut->format('Ymd').'.'.$fin->format('Ymd');

        return $this->oracleCache->obtenir($cle, function () use ($dateDeb, $dateFinFmt): array {
            try {
                $lignesBrutes = $this->scriptPoolSof->extraireDepensesReglementsOrdonnancesXrgv($dateDeb, $dateFinFmt);
            } catch (\Throwable $e) {
                throw new LectureOracleException(
                    'Impossible d\'extraire les règlements sur ordonnances : '.$e->getMessage(),
                );
            }

            return $this->avecDoublonsXrgv([
                'date_debut' => $dateDeb,
                'date_fin' => $dateFinFmt,
                'etape' => 'reglements',
                'etape_libelle' => 'Règlements (ordonnances)',
                'lignes' => array_map(fn (array $l): array => $this->normaliserReglementXrgv($l), $lignesBrutes),
                'message' => $lignesBrutes === []
                    ? 'Aucun règlement d\'ordonnance pour cette période.'
                    : null,
            ]);
        }, true);
    }

    /**
     * États de liquidation (déversements IG).
     *
     * @return array<string, mixed>
     */
    public function extraireEtatsLiquidation(string $dateDebut, string $dateFin, bool $relireOracle = false): array
    {
        // Via sof.oracle.cache : une lecture de moins de SOF_SYNC_FRESHNESS minutes (préchargement)
        // est réutilisée ; $relireOracle (?relire_oracle=1) relit Oracle.
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture(self::LECTURE_ETATS_LIQUIDATION, $debut, $fin),
            fn (): array => $this->extraireEtatsLiquidationDepuisOracle($dateDebut, $dateFin),
            $relireOracle,
            SofOracleLignesCache::tagsLecture(self::LECTURE_ETATS_LIQUIDATION, $debut, $fin),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function extraireEtatsLiquidationDepuisOracle(string $dateDebut, string $dateFin): array
    {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        try {
            $lignesBrutes = $this->scriptPoolSof->extraireDepensesEtatsLiquidation($dateDeb, $dateFinFmt);
        } catch (\Throwable $e) {
            throw new LectureOracleException(
                'Impossible d\'extraire les états de liquidation : '.$e->getMessage(),
            );
        }

        $lignes = [];
        $total = 0.0;
        foreach ($lignesBrutes as $ligne) {
            $normalisee = $this->normaliserEtatLiquidation($ligne);
            $lignes[] = $normalisee;
            $total += (float) $normalisee['m_net'];
        }

        return [
            'date_debut' => $dateDeb,
            'date_fin' => $dateFinFmt,
            'etape' => 'etats_liquidation',
            'etape_libelle' => 'États de liquidation',
            'lignes' => $lignes,
            'nombre' => \count($lignes),
            'total' => number_format($total, 2, '.', ''),
            'message' => $lignes === []
                ? 'Aucun état de liquidation pour cette période.'
                : null,
        ];
    }

    /**
     * @param callable(string, string): list<array<string, mixed>> $extracteur
     *
     * @return array<string, mixed>
     */
    private function extraireOperationsDope(
        string $dateDebut,
        string $dateFin,
        string $etape,
        string $etapeLibelle,
        callable $extracteur,
        string $messageVide,
        string $presetCache,
        bool $force = false,
    ): array {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        if (!$force) {
            $depuisPg = $this->depuisSnapshotPg(
                $presetCache,
                $debut,
                $fin,
                $dateDeb,
                $dateFinFmt,
                $etape,
                $etapeLibelle,
                $messageVide,
                fn (array $l): array => $this->normaliserOperationDope($l),
                'm_regl',
            );
            if ($depuisPg !== null) {
                return $depuisPg;
            }

            return [
                'date_debut' => $dateDeb,
                'date_fin' => $dateFinFmt,
                'etape' => $etape,
                'etape_libelle' => $etapeLibelle,
                'lignes' => [],
                'nombre' => 0,
                'total' => '0.00',
                'message' => $messageVide,
            ];
        }

        $cle = 'sof.ora.'.$presetCache.'.'.$debut->format('Ymd').'.'.$fin->format('Ymd');

        return $this->oracleCache->obtenir($cle, function () use (
            $dateDeb,
            $dateFinFmt,
            $etape,
            $etapeLibelle,
            $extracteur,
            $messageVide,
        ): array {
            try {
                $lignesBrutes = $extracteur($dateDeb, $dateFinFmt);
            } catch (\Throwable $e) {
                throw new LectureOracleException(
                    sprintf('Impossible d\'extraire %s : %s', $etapeLibelle, $e->getMessage()),
                );
            }

            $lignes = [];
            $total = 0.0;
            foreach ($lignesBrutes as $ligne) {
                $normalisee = $this->normaliserOperationDope($ligne);
                $lignes[] = $normalisee;
                $total += (float) $normalisee['m_regl'];
            }

            return [
                'date_debut' => $dateDeb,
                'date_fin' => $dateFinFmt,
                'etape' => $etape,
                'etape_libelle' => $etapeLibelle,
                'lignes' => $lignes,
                'nombre' => \count($lignes),
                'total' => number_format($total, 2, '.', ''),
                'message' => $lignes === [] ? $messageVide : null,
            ];
        }, true);
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $normaliser
     *
     * @return array<string, mixed>|null
     */
    private function depuisSnapshotPg(
        string $preset,
        \DateTimeImmutable $debut,
        \DateTimeImmutable $fin,
        string $dateDeb,
        string $dateFinFmt,
        string $etape,
        string $etapeLibelle,
        string $messageVide,
        callable $normaliser,
        string $cleMontant,
    ): ?array {
        $snap = $this->oracleSnapshotRepository->trouver($preset, $debut, $fin);
        if (!$snap instanceof OracleSnapshot) {
            return null;
        }

        $lignes = [];
        $total = 0.0;
        foreach ($snap->getLignes() as $ligne) {
            // Snapshot Actualiser = lignes brutes Oracle ; normaliser pour le métier.
            $normalisee = $normaliser($ligne);
            $lignes[] = $normalisee;
            $total += (float) ($normalisee[$cleMontant] ?? 0);
        }

        return [
            'date_debut' => $dateDeb,
            'date_fin' => $dateFinFmt,
            'etape' => $etape,
            'etape_libelle' => $etapeLibelle,
            'lignes' => $lignes,
            'nombre' => \count($lignes),
            'total' => number_format($total, 2, '.', ''),
            'message' => $lignes === [] ? $messageVide : null,
            'source' => 'postgres',
        ];
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    private function validerPeriode(string $dateDebut, string $dateFin): array
    {
        $debut = $this->parserDate($dateDebut, 'date de début');
        $fin = $this->parserDate($dateFin, 'date de fin');
        if ($fin < $debut) {
            throw new DonneesInvalidesException(
                'La date de fin doit être postérieure ou égale à la date de début.',
            );
        }

        return [$debut, $fin];
    }

    private function parserDate(string $valeur, string $libelle): \DateTimeImmutable
    {
        $brut = trim($valeur);
        foreach (['Y-m-d', 'd/m/Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $brut);
            if ($date instanceof \DateTimeImmutable) {
                $erreurs = \DateTimeImmutable::getLastErrors();
                if (($erreurs['warning_count'] ?? 0) === 0 && ($erreurs['error_count'] ?? 0) === 0) {
                    return $date;
                }
            }
        }

        throw new DonneesInvalidesException(
            sprintf('La %s doit être au format AAAA-MM-JJ ou JJ/MM/AAAA.', $libelle),
        );
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserOperationDope(array $ligne): array
    {
        return [
            'c_pca' => $this->texte($this->cellule($ligne, 'C_PCA')),
            'n_op' => $this->texte($this->cellule($ligne, 'N_OP')),
            'c_guic' => $this->texte($this->cellule($ligne, 'C_GUIC')),
            'n_mattir' => $this->texte($this->cellule($ligne, 'N_MATTIR')),
            'c_mattir' => $this->texte($this->cellule($ligne, 'C_MATTIR')),
            'l_np' => $this->texte($this->cellule($ligne, 'L_NP')),
            'n_lig_op' => $this->texte($this->cellule($ligne, 'N_LIG_OP')),
            'c_ope' => $this->texte($this->cellule($ligne, 'C_OPE')),
            'c_it' => $this->texte($this->cellule($ligne, 'C_IT')),
            'c_nat' => $this->texte($this->cellule($ligne, 'C_NAT')),
            'c_ref1' => $this->texte($this->cellule($ligne, 'C_REF1')),
            'c_ref2' => $this->texte($this->cellule($ligne, 'C_REF2')),
            'm_oper' => $this->montant($this->cellule($ligne, 'M_OPER')),
            'n_regl' => $this->texte($this->cellule($ligne, 'N_REGL')),
            'n_lig_r' => $this->texte($this->cellule($ligne, 'N_LIG_R')),
            'm_regl' => $this->montant($this->cellule($ligne, 'M_REGL')),
            'c_nop' => $this->texte($this->cellule($ligne, 'C_NOP')),
            'c_mdr' => $this->texte($this->cellule($ligne, 'C_MDR')),
            'n_cheq' => $this->texte($this->cellule($ligne, 'N_CHEQ')),
            'd_cpta' => $this->formaterDate($this->cellule($ligne, 'D_CPTA')),
            'c_cais' => $this->texte($this->cellule($ligne, 'C_CAIS')),
        ];
    }

    /**
     * Marque les doublons XRGV (20 colonnes) ; « total » et « nombre » portent sur les lignes
     * retenues, les doublons sont comptés à part.
     *
     * @param array<string, mixed> $reponse
     *
     * @return array<string, mixed>
     */
    private function avecDoublonsXrgv(array $reponse): array
    {
        /** @var list<array<string, mixed>> $lignes */
        $lignes = CleDoublonXrgv::marquer($reponse['lignes'] ?? []);
        $total = '0.00';
        $totalDoublons = '0.00';
        $nbDoublons = 0;
        foreach ($lignes as $ligne) {
            $montant = (string) ($ligne['montant_regle'] ?? '0.00');
            if ($ligne['doublon']) {
                ++$nbDoublons;
                $totalDoublons = bcadd($totalDoublons, $montant, 2);
            } else {
                $total = bcadd($total, $montant, 2);
            }
        }

        return array_merge($reponse, [
            'lignes' => $lignes,
            'nombre' => \count($lignes) - $nbDoublons,
            'total' => $total,
            'nombre_doublons' => $nbDoublons,
            'total_doublons' => $totalDoublons,
        ]);
    }

    /**
     * Ligne XRGV : colonnes utiles au fléchage (TYPE, CATEG, TITRE, NAT, MDR, DAT_REGL) et à la
     * clé de doublon, plus les clés historiques de la page Règlements (n_ordo, montant_regle…).
     *
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserReglementXrgv(array $ligne): array
    {
        $x = ExecutionDepensesOracleMapper::normaliserXrgv($ligne);
        $vide = static fn (mixed $v): ?string => $v === null || $v === '' ? null : (string) $v;

        return [
            'type' => $vide($x['type']),
            'type_1' => $vide($x['type_1']),
            'categ' => $vide($x['categ']),
            'ex' => $vide($x['ex']),
            'dat_regl' => $x['dat_regl'],
            'ordonnance' => $vide($x['ordonnance']),
            'n_regl' => $vide($x['n_regl']),
            'min' => $vide($x['min']),
            'mission' => $vide($x['mission']),
            'prog' => $vide($x['prog']),
            'action' => $vide($x['action']),
            'titre' => $vide($x['titre']),
            'bop' => $vide($x['bop']),
            'uo' => $vide($x['uo']),
            'nat' => $vide($x['nat']),
            'nature' => $vide($x['nature']),
            'matric' => $vide($x['matric']),
            'nom' => $vide($x['nom']),
            'm_regl' => $x['m_regl'],
            'd_eche' => $x['d_eche'],
            'cle_doublon' => $x['cle_doublon'],
            'doublon' => false,
            // Clés historiques de la page Règlements (inchangées).
            'n_ordo' => $vide($x['ordonnance']),
            'd_emis' => $this->formaterDate($x['d_emis_obj'] ?? null),
            'd_regl' => $this->formaterDate($x['dat_regl_obj'] ?? null),
            'matricule' => $vide($x['matric']),
            'nom_beneficiaire' => $vide($x['nom']),
            'c_mdr' => $this->texte($this->cellule($ligne, 'MDR')),
            'objet' => $this->texte($this->cellule($ligne, 'OBJET')),
            'titr' => $vide($x['titre']),
            'pc' => $this->texte($this->cellule($ligne, 'PC')),
            'montant_regle' => $x['m_regl'],
            'montant_net' => $this->montant($this->cellule($ligne, 'M_NET')),
        ];
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserEtatLiquidation(array $ligne): array
    {
        return [
            'c_dev' => $this->texte($this->cellule($ligne, 'C_DEV')),
            'l_dev' => $this->texte($this->cellule($ligne, 'L_DEV')),
            'd_dev' => $this->formaterDate($this->cellule($ligne, 'D_DEV')),
            'd_valeur' => $this->formaterDate($this->cellule($ligne, 'D_VALEUR')),
            'nombre' => $this->texte($this->cellule($ligne, 'NOMBRE')),
            'm_brut' => $this->montant($this->cellule($ligne, 'M_BRUT')),
            'm_net' => $this->montant($this->cellule($ligne, 'M_NET')),
            'd_valid' => $this->formaterDate($this->cellule($ligne, 'D_VALID')),
        ];
    }

    /** @param array<string, mixed> $ligne */
    private function cellule(array $ligne, string $cle): mixed
    {
        foreach ($ligne as $nom => $valeur) {
            if (strcasecmp((string) $nom, $cle) === 0) {
                return $valeur;
            }
        }

        return null;
    }

    private function formaterDate(mixed $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        if ($valeur instanceof \DateTimeInterface) {
            return $valeur->format('d/m/Y');
        }
        $brut = trim((string) $valeur);
        foreach (['Y-m-d H:i:s', 'Y-m-d', 'd/m/Y', 'd-M-y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $brut);
            if ($date instanceof \DateTimeImmutable) {
                return $date->format('d/m/Y');
            }
        }

        return $brut;
    }

    private function texte(mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $texte = trim((string) $valeur);

        return $texte === '' ? null : $texte;
    }

    private function montant(mixed $valeur): string
    {
        if ($valeur === null || $valeur === '') {
            return '0.00';
        }
        $n = is_numeric($valeur) ? (string) $valeur : preg_replace('/[^\d.,-]/', '', (string) $valeur) ?? '0';
        $n = str_replace(',', '.', $n);
        if (!is_numeric($n)) {
            return '0.00';
        }

        return number_format((float) $n, 2, '.', '');
    }
}
