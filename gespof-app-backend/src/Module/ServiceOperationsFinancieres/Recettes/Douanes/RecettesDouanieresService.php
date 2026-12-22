<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Douanes;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeCompteDouanier;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielDouaneRepository;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lectures Oracle des recettes douanières (Imports › Extractions IG, pages Oracle) à partir du
 * référentiel « Recettes douanes » : comptes actifs des types actifs, requête selon la nature
 * du type (Hors RUSID ou RUSID), disponibilité selon « opérations bancaires seulement ».
 *
 * @phpstan-import-type CompteActif from ReferentielDouaneRepository
 */
class RecettesDouanieresService
{
    /** Cible de préchargement (SofOracleLignesCache::cleLecture). */
    public const LECTURE_LOT = 'douanes-lot';
    /** Cible de préchargement (SofOracleLignesCache::cleLecture). */
    public const LECTURE_RUSID = 'douanes-rusid';

    public function __construct(
        private readonly ReferentielDouaneRepository $referentielDouane,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
    ) {
    }

    /**
     * Comptes douane groupés par type.
     *
     * @return list<array{type: string, type_libelle: string, comptes: list<array{compte: string, libelle_compte: string}>}>
     */
    public function listerComptes(): array
    {
        $parType = [];
        foreach ($this->referentielDouane->comptesActifs() as $compte) {
            $parType[$compte['type']] ??= [
                'type' => $compte['type'],
                'type_libelle' => $compte['type_libelle'],
                'comptes' => [],
            ];
            $parType[$compte['type']]['comptes'][] = [
                'compte' => $compte['compte'],
                'libelle_compte' => $compte['libelle'],
            ];
        }

        return array_values($parType);
    }

    /**
     * Lignes Oracle brutes des comptes RUSID du référentiel (preset « ig-rusid »).
     *
     * @return list<array<string, mixed>>
     */
    public function lireRusidBrut(string $dateDebutFr, string $dateFinFr): array
    {
        return $this->scriptPoolSof->extraireRecettesDouanieresRusid($dateDebutFr, $dateFinFr, $this->numeros($this->comptesRusid()));
    }

    /**
     * Extraction Oracle d'un seul compte (hors RUSID = requête 1, RUSID = requête 2).
     *
     * @return array<string, mixed>
     */
    public function extraireCompte(
        string $dateDebut,
        string $dateFin,
        string $numeroCompte,
        bool $force = false,
    ): array {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $compte = null;
        foreach ($this->referentielDouane->comptesActifs() as $actif) {
            if ($actif['compte'] === trim($numeroCompte)) {
                $compte = $actif;
                break;
            }
        }
        if ($compte === null) {
            throw new DonneesInvalidesException(
                sprintf('Compte douane inconnu : %s.', trim($numeroCompte)),
            );
        }

        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');
        $estRusid = $compte['nature'] === TypeCompteDouanier::NATURE_RUSID;
        $numero = $compte['compte'];
        $cle = 'sof.ora.douanes-compte.'.preg_replace('/[^a-zA-Z0-9._-]/', '_', $numero)
            .'.'.$debut->format('Ymd').'.'.$fin->format('Ymd');

        return $this->oracleCache->obtenir($cle, function () use (
            $compte,
            $dateDeb,
            $dateFinFmt,
            $estRusid,
            $numero,
        ): array {
            try {
                if ($estRusid) {
                    $lignes = $this->scriptPoolSof->extraireRecettesDouanieresRusid($dateDeb, $dateFinFmt, [$numero]);
                } else {
                    $lignes = $this->scriptPoolSof->extraireRecettesDouanieresCompte(
                        $dateDeb,
                        $dateFinFmt,
                        [$numero],
                        $compte['bancaire_seulement'] ? [$numero] : [],
                    );
                }
            } catch (\Throwable $e) {
                throw new LectureOracleException(
                    sprintf(
                        'Impossible d\'extraire le compte %s : %s',
                        $numero,
                        $e->getMessage(),
                    ),
                );
            }

            $operations = [];
            $rusid = [];
            if ($estRusid) {
                foreach ($lignes as $ligne) {
                    $rusid[] = $this->normaliserRusid($ligne);
                }
            } else {
                foreach ($lignes as $ligne) {
                    $operations[] = $this->normaliserOperation($ligne);
                }
            }

            $nombre = $estRusid ? \count($rusid) : \count($operations);

            return [
                'date_debut' => $dateDeb,
                'date_fin' => $dateFinFmt,
                'compte' => $numero,
                'libelle_compte' => $compte['libelle'],
                'type' => $compte['type'],
                'type_libelle' => $compte['type_libelle'],
                'operations' => $operations,
                'rusid' => $rusid,
                'nombre' => $nombre,
                'message' => $nombre === 0
                    ? sprintf('Aucune recette pour le compte %s sur cette période.', $numero)
                    : null,
            ];
        }, $force);
    }

    /**
     * Totaux DOMF par compte (Oracle live, sans lot).
     *
     * @return array<string, string> compte => montant
     */
    public function montantsParCompte(string $dateDebut, string $dateFin): array
    {
        $extraction = $this->extraireLot($dateDebut, $dateFin);
        $out = [];
        foreach ($extraction['comptes'] as $entree) {
            $compte = (string) ($entree['compte'] ?? '');
            if ($compte === '') {
                continue;
            }
            $somme = '0.00';
            foreach ($entree['operations'] as $op) {
                $somme = bcadd($somme, (string) ($op['m_regl'] ?? $op['m_oper'] ?? '0'), 2);
            }
            foreach ($entree['rusid'] as $op) {
                $somme = bcadd($somme, (string) ($op['m_oper'] ?? '0'), 2);
            }
            $out[$compte] = $somme;
        }

        return $out;
    }

    /**
     * Extraction groupée Oracle (sans persistance lot).
     *
     * @return array<string, mixed>
     */
    public function extraireLot(string $dateDebut, string $dateFin, bool $relireOracle = false): array
    {
        // Via sof.oracle.cache : une lecture de moins de SOF_SYNC_FRESHNESS minutes (préchargement)
        // est réutilisée ; $relireOracle (?relire_oracle=1) relit Oracle.
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture(self::LECTURE_LOT, $debut, $fin),
            fn (): array => $this->extraireLotDepuisOracle($dateDebut, $dateFin),
            $relireOracle,
            SofOracleLignesCache::tagsLecture(self::LECTURE_LOT, $debut, $fin),
            // Un compte en erreur : extraction partielle, renvoyée mais pas conservée.
            static fn (array $r): bool => (int) ($r['echecs'] ?? 0) === 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function extraireLotDepuisOracle(string $dateDebut, string $dateFin): array
    {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        $referentiel = $this->referentielDouane->comptesActifs();
        if ($referentiel === []) {
            throw new DonneesInvalidesException('Aucun compte douane dans le référentiel.');
        }

        $parCompte = [];
        foreach ($referentiel as $compte) {
            $parCompte[$compte['compte']] = [
                'compte' => $compte['compte'],
                'libelle_compte' => $compte['libelle'],
                'type' => $compte['type'],
                'type_libelle' => $compte['type_libelle'],
                'operations' => [],
                'rusid' => [],
                'nombre' => 0,
                'erreur' => null,
            ];
        }

        $horsRusid = $this->comptesHorsRusid();
        $bancaires = $this->numeros(array_values(array_filter(
            $horsRusid,
            static fn (array $c): bool => $c['bancaire_seulement'],
        )));
        $this->remplirOperationsHorsRusid($dateDeb, $dateFinFmt, $this->numeros($horsRusid), $bancaires, $parCompte);

        $rusid = $this->numeros($this->comptesRusid());
        if ($rusid !== []) {
            try {
                foreach ($this->scriptPoolSof->extraireRecettesDouanieresRusid($dateDeb, $dateFinFmt, $rusid) as $ligne) {
                    $ligneRusid = $this->normaliserRusid($ligne);
                    $cp = (string) ($ligneRusid['c_it'] ?? '');
                    if (isset($parCompte[$cp])) {
                        $parCompte[$cp]['rusid'][] = $ligneRusid;
                        $parCompte[$cp]['nombre'] = \count($parCompte[$cp]['rusid']);
                    }
                }
            } catch (\Throwable $e) {
                foreach ($rusid as $cp) {
                    $parCompte[$cp]['erreur'] = $e->getMessage();
                }
            }
        }

        $comptes = array_values($parCompte);
        usort(
            $comptes,
            static fn (array $a, array $b): int => strcmp((string) $a['compte'], (string) $b['compte']),
        );

        $nombreTotal = 0;
        $echecs = 0;
        foreach ($comptes as $entree) {
            $nombreTotal += (int) $entree['nombre'];
            if ($entree['erreur'] !== null) {
                ++$echecs;
            }
        }

        return [
            'date_debut' => $dateDeb,
            'date_fin' => $dateFinFmt,
            'nombre' => $nombreTotal,
            'echecs' => $echecs,
            'comptes' => $comptes,
            'message' => $nombreTotal === 0 && $echecs === 0
                ? 'Aucune recette douanière pour cette période.'
                : null,
        ];
    }

    /**
     * @param list<string>                                                              $numeros
     * @param list<string>                                                              $bancaires comptes en disponibilité B seulement
     * @param array<string, array{compte: string, libelle_compte: string, type: string, type_libelle: string, operations: list<array<string, mixed>>, rusid: list<array<string, mixed>>, nombre: int, erreur: ?string}> $parCompte
     */
    private function remplirOperationsHorsRusid(
        string $dateDeb,
        string $dateFinFmt,
        array $numeros,
        array $bancaires,
        array &$parCompte,
    ): void {
        if ($numeros === []) {
            return;
        }

        try {
            $lignes = $this->scriptPoolSof->extraireRecettesDouanieresCompte($dateDeb, $dateFinFmt, $numeros, $bancaires);
            $this->repartirOperations($lignes, $parCompte);

            return;
        } catch (\Throwable $e) {
            if (!$this->estCoupureOracle($e) || \count($numeros) <= 1) {
                foreach ($numeros as $numero) {
                    if (isset($parCompte[$numero])) {
                        $parCompte[$numero]['erreur'] = $e->getMessage();
                    }
                }

                return;
            }
        }

        // Coupure sur un gros lot : découpe en paquets, puis compte à compte si besoin.
        $tailleLot = max(1, (int) ceil(\count($numeros) / 4));
        foreach (array_chunk($numeros, $tailleLot) as $paquet) {
            try {
                $lignes = $this->scriptPoolSof->extraireRecettesDouanieresCompte($dateDeb, $dateFinFmt, $paquet, $bancaires);
                $this->repartirOperations($lignes, $parCompte);
            } catch (\Throwable $e) {
                if (!$this->estCoupureOracle($e) || \count($paquet) <= 1) {
                    foreach ($paquet as $numero) {
                        if (isset($parCompte[$numero])) {
                            $parCompte[$numero]['erreur'] = $e->getMessage();
                        }
                    }
                    continue;
                }
                foreach ($paquet as $numero) {
                    try {
                        $lignes = $this->scriptPoolSof->extraireRecettesDouanieresCompte(
                            $dateDeb,
                            $dateFinFmt,
                            [$numero],
                            $bancaires,
                        );
                        $this->repartirOperations($lignes, $parCompte);
                    } catch (\Throwable $erreurCompte) {
                        if (isset($parCompte[$numero])) {
                            $parCompte[$numero]['erreur'] = $erreurCompte->getMessage();
                        }
                    }
                }
            }
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes
     * @param array<string, array{compte: string, libelle_compte: string, type: string, type_libelle: string, operations: list<array<string, mixed>>, rusid: list<array<string, mixed>>, nombre: int, erreur: ?string}> $parCompte
     */
    private function repartirOperations(array $lignes, array &$parCompte): void
    {
        foreach ($lignes as $ligne) {
            $operation = $this->normaliserOperation($ligne);
            $compte = (string) ($operation['c_it'] ?? '');
            if ($compte === '' || !isset($parCompte[$compte])) {
                continue;
            }
            $parCompte[$compte]['operations'][] = $operation;
            $parCompte[$compte]['nombre'] = \count($parCompte[$compte]['operations']);
            $parCompte[$compte]['erreur'] = null;
        }
    }

    private function estCoupureOracle(\Throwable $e): bool
    {
        $msg = strtoupper($e->getMessage());

        return str_contains($msg, 'ORA-03113')
            || str_contains($msg, 'ORA-03114')
            || str_contains($msg, 'ORA-03135')
            || str_contains($msg, 'ORA-01012')
            || str_contains($msg, 'ORA-00028')
            || str_contains($msg, 'BROKEN PIPE')
            || str_contains($msg, 'END-OF-FILE');
    }

    /**
     * Requête RUSID dédiée (V_FMI / PCAG / VBAL) sur les comptes des types RUSID.
     *
     * @return array<string, mixed>
     */
    public function extraireRusid(string $dateDebut, string $dateFin, bool $relireOracle = false): array
    {
        // Via sof.oracle.cache : une lecture de moins de SOF_SYNC_FRESHNESS minutes (préchargement)
        // est réutilisée ; $relireOracle (?relire_oracle=1) relit Oracle.
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);

        return $this->oracleCache->obtenir(
            SofOracleLignesCache::cleLecture(self::LECTURE_RUSID, $debut, $fin),
            fn (): array => $this->extraireRusidDepuisOracle($dateDebut, $dateFin),
            $relireOracle,
            SofOracleLignesCache::tagsLecture(self::LECTURE_RUSID, $debut, $fin),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function extraireRusidDepuisOracle(string $dateDebut, string $dateFin): array
    {
        [$debut, $fin] = $this->validerPeriode($dateDebut, $dateFin);
        $dateDeb = $debut->format('d/m/Y');
        $dateFinFmt = $fin->format('d/m/Y');

        $comptes = $this->comptesRusid();
        try {
            $lignes = $this->scriptPoolSof->extraireRecettesDouanieresRusid($dateDeb, $dateFinFmt, $this->numeros($comptes));
        } catch (\Throwable $e) {
            throw new LectureOracleException(
                sprintf('Impossible d\'extraire le RUSID (%s) : %s', implode(', ', $this->numeros($comptes)), $e->getMessage()),
            );
        }

        $rusid = [];
        foreach ($lignes as $ligne) {
            $rusid[] = $this->normaliserRusid($ligne);
        }

        return [
            'date_debut' => $dateDeb,
            'date_fin' => $dateFinFmt,
            'compte' => implode(', ', $this->numeros($comptes)),
            'libelle_compte' => implode(', ', array_column($comptes, 'libelle')),
            'type' => implode(', ', array_unique(array_column($comptes, 'type'))),
            'type_libelle' => implode(', ', array_unique(array_column($comptes, 'type_libelle'))),
            'operations' => [],
            'rusid' => $rusid,
            'nombre' => \count($rusid),
            'message' => $rusid === []
                ? 'Aucune recette RUSID pour cette période.'
                : null,
        ];
    }

    /**
     * @return list<CompteActif>
     */
    private function comptesHorsRusid(): array
    {
        return array_values(array_filter(
            $this->referentielDouane->comptesActifs(),
            static fn (array $c): bool => $c['nature'] === TypeCompteDouanier::NATURE_HORS_RUSID,
        ));
    }

    /**
     * @return list<CompteActif>
     */
    private function comptesRusid(): array
    {
        return array_values(array_filter(
            $this->referentielDouane->comptesActifs(),
            static fn (array $c): bool => $c['nature'] === TypeCompteDouanier::NATURE_RUSID,
        ));
    }

    /**
     * @param list<CompteActif> $comptes
     *
     * @return list<string>
     */
    private function numeros(array $comptes): array
    {
        return array_column($comptes, 'compte');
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
    private function normaliserOperation(array $ligne): array
    {
        return [
            'c_pca' => $this->texte($this->cellule($ligne, 'C_PCA')),
            'n_op' => $this->texte($this->cellule($ligne, 'N_OP')),
            'c_guic' => $this->texte($this->cellule($ligne, 'C_GUIC')),
            'n_mattir' => $this->texte($this->cellule($ligne, 'N_MATTIR')),
            'l_tiers' => $this->texte($this->cellule($ligne, 'L_TIERS')),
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
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function normaliserRusid(array $ligne): array
    {
        return [
            'mm' => $this->texte($this->cellule($ligne, 'MM')),
            'mois' => $this->texte($this->cellule($ligne, 'MOIS')),
            'c_pca' => $this->texte($this->cellule($ligne, 'C_PCA')),
            'libelle' => $this->texte($this->cellule($ligne, 'LIBELLE')),
            'c_it' => $this->texte($this->cellule($ligne, 'C_IT')),
            'l_compte' => $this->texte($this->cellule($ligne, 'L_COMPTE')),
            'm_oper' => $this->montant($this->cellule($ligne, 'M_OPER')),
            'operation' => $this->texte($this->cellule($ligne, 'OPERATION')),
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
