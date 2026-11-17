<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Enum\TypeLoiFinances;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Repository\GrilleRepository;
use App\Module\ServiceOperationsFinancieres\Repository\LoiFinancesRepository;
use App\Module\ServiceOperationsFinancieres\Repository\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Repository\SrotArchiveRepository;
use App\Module\ServiceOperationsFinancieres\Support\EquilibreDefinition;
use App\Module\ServiceOperationsFinancieres\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Support\SrotAgregats;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Situation résumée / soldes / équilibre — SPEC §8.2–§8.4 (Lot 6).
 * Mois ouvert : recalcul depuis montant_mensuel consolidé (AUTO+MANUEL+AJUSTEMENT).
 * Mois validé/publié : lecture archive srot_archive (Lot 7).
 */
class SrotSituationService
{
    public function __construct(
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly PeriodeRepository $periodeRepository,
        private readonly ExerciceRepository $exerciceRepository,
        private readonly FicheDepotsService $ficheDepotsService,
        private readonly LoiFinancesRepository $loiFinancesRepository,
        private readonly SrotArchiveRepository $srotArchiveRepository,
        private readonly GrilleRepository $grilleRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function situation(?int $periodeId = null): array
    {
        [$periode, $annee, $mois] = $this->contexte($periodeId);

        if (in_array($periode->getStatut(), [StatutPeriode::VALIDEE, StatutPeriode::PUBLIEE], true)) {
            $archive = $this->lireArchive($annee, $mois);
            if ($archive !== null) {
                return [
                    'periode' => [
                        'id' => $periode->getId(),
                        'exercice_annee' => $annee,
                        'mois' => $mois,
                        'statut' => $periode->getStatut()->value,
                    ],
                    'origine' => 'ARCHIVE',
                    'mode' => 'archive',
                    'note' => 'Mois validé : valeurs lues dans srot_archive (SPEC §8.2).',
                    'lignes' => $archive,
                    'disponibilites' => $this->ficheDepotsService->disponibilites($annee),
                ];
            }
        }

        $index = $this->indexConsolide($annee);
        /** @var Exercice|null $exercice */
        $exercice = $this->exerciceRepository->find($annee);
        $balance = $exercice?->getBalanceInitiale() ?? '0.00';
        $dispo = $this->ficheDepotsService->disponibilites($annee);

        // Chaîne A.mois = G du mois précédent (E-06).
        $gPrecedent = '0.00';
        $vals = [];
        for ($m = 1; $m <= $mois; ++$m) {
            $vals = $this->calculerLettres($index, $m, $balance, $gPrecedent, $dispo);
            $gPrecedent = $vals['gC'];
        }

        $petroleC = $vals['petroleC'];
        $petroleM = $vals['petroleM'];
        $petroleP = $vals['petroleP'];
        $fiscC = $vals['fiscC'];
        $fiscM = $vals['fiscM'];
        $fiscP = $vals['fiscP'];
        $nfC = $vals['nfC'];
        $nfM = $vals['nfM'];
        $nfP = $vals['nfP'];
        $cotC = $vals['cotC'];
        $cotM = $vals['cotM'];
        $cotP = $vals['cotP'];
        $bC = $vals['bC'];
        $bM = $vals['bM'];
        $bP = $vals['bP'];
        $antC = $vals['antC'];
        $antM = $vals['antM'];
        $antP = $vals['antP'];
        $courC = $vals['courC'];
        $courM = $vals['courM'];
        $courP = $vals['courP'];
        $cC = $vals['cC'];
        $cM = $vals['cM'];
        $cP = $vals['cP'];
        $dC = $vals['dC'];
        $dM = $vals['dM'];
        $dP = $vals['dP'];
        $aC = $vals['aC'];
        $aM = $vals['aM'];
        $aP = $vals['aP'];
        $eC = $vals['eC'];
        $eM = $vals['eM'];
        $eP = $vals['eP'];
        $fC = $vals['fC'];
        $fM = $vals['fM'];
        $fP = $vals['fP'];
        $gC = $vals['gC'];
        $gM = $vals['gM'];
        $gP = $vals['gP'];
        $hC = $vals['hC'];
        $hM = $vals['hM'];
        $hP = $vals['hP'];
        $iC = $vals['iC'];
        $iM = $vals['iM'];
        $iP = $vals['iP'];
        $jC = $vals['jC'];
        $jM = $vals['jM'];
        $jP = $vals['jP'];

        $pack = static function (string $id, string $lib, string $p, string $m, string $c, int $niv = 0, bool $sec = false): array {
            return [
                'id' => $id,
                'libelle' => $lib,
                'niveau' => $niv,
                'section' => $sec,
                'cumul_precedent' => $p,
                'mois' => $m,
                'cumul' => $c,
                'millions_cumul_precedent' => SrotAgregats::enMillions($p),
                'millions_mois' => SrotAgregats::enMillions($m),
                'millions_cumul' => SrotAgregats::enMillions($c),
            ];
        };

        $lignes = [
            $pack('A', 'A. Balance d\'entrée', $aP, $aM, $aC, 0, true),
            $pack('B', 'B. Recettes budgétaires brutes', $bP, $bM, $bC, 0, true),
            $pack('B_PET', 'Recettes pétrolières', $petroleP, $petroleM, $petroleC, 1),
            $pack('B_FIS', 'Recettes fiscales', $fiscP, $fiscM, $fiscC, 1),
            $pack('B_NF', 'Recettes non fiscales', $nfP, $nfM, $nfC, 1),
            $pack('B_COT', 'Cotisations sociales', $cotP, $cotM, $cotC, 1),
            $pack('C', 'C. Dépenses budgétaires', $cP, $cM, $cC, 0, true),
            $pack('C_ANT', 'Exercices antérieurs', $antP, $antM, $antC, 1),
            $pack('C_COUR', 'Exercice courant', $courP, $courM, $courC, 1),
            $pack('D', 'D. Dépenses nettes de trésorerie', $dP, $dM, $dC, 0, true),
            $pack('E', 'E. Solde', $eP, $eM, $eC, 0, true),
            $pack('F', 'F. Financement', $fP, $fM, $fC, 0, true),
            $pack('G', 'G. Solde avec financement', $gP, $gM, $gC, 0, true),
            $pack('H', 'H. Solde détaillé (disponibilités + oisive)', $hP, $hM, $hC, 0, true),
            $pack('I', 'I. Opérations en attente', $iP, $iM, $iC, 0, true),
            $pack('J', 'J. Équilibre de trésorerie', $jP, $jM, $jC, 0, true),
        ];

        return [
            'periode' => [
                'id' => $periode->getId(),
                'exercice_annee' => $annee,
                'mois' => $mois,
                'statut' => $periode->getStatut()->value,
            ],
            'origine' => 'AUTO+MANUEL+AJUSTEMENT',
            'mode' => 'ouvert',
            'note' => 'Mois ouvert recalculé (§8.2 / E-06). Archive mois validés : Lot 7.',
            'lignes' => $lignes,
            'disponibilites' => $dispo,
            'totaux_controles' => $this->totauxControles($index, $mois, $bC, $cC, $dC, $fC),
        ];
    }

    /**
     * @param array<string, array<int, string>> $index
     *
     * @return array<string, string>
     */
    private function totauxControles(
        array $index,
        int $mois,
        string $bC,
        string $cC,
        string $dC,
        string $fC,
    ): array {
        $finBrut = SrotAgregats::somme($index, SrotAgregats::codesEmpruntsFinancement(), $mois, true);
        $nonBudg = SrotAgregats::somme($index, SrotAgregats::codesRecettesNonBudgetaires(), $mois, true);

        return [
            'b' => $bC,
            'c' => $cC,
            'd' => $dC,
            'f' => $fC,
            'total_recettes' => SrotAgregats::add(SrotAgregats::add($bC, $finBrut), $nonBudg),
            'total_reglements' => SrotAgregats::add($cC, $dC),
            'financement_brut' => $finBrut,
        ];
    }

    /**
     * Lettres A–J pour un mois (cumul ≤ mois).
     *
     * @param array<string, array<int, string>> $index
     * @param array<string, string>             $dispo
     *
     * @return array<string, string>
     */
    private function calculerLettres(
        array $index,
        int $mois,
        string $balance,
        string $gMoisPrecedent,
        array $dispo,
    ): array {
        $s = static fn (array $codes, bool $cumul): string => SrotAgregats::somme($index, $codes, $mois, $cumul);
        $sPrec = static fn (array $codes): string => $mois <= 1
            ? '0.00'
            : SrotAgregats::somme($index, $codes, $mois - 1, true);

        $petroleC = $s(SrotAgregats::codesPetrole(), true);
        $petroleM = $s(SrotAgregats::codesPetrole(), false);
        $petroleP = $sPrec(SrotAgregats::codesPetrole());

        $fiscC = SrotAgregats::add(
            $s(SrotAgregats::codesDouanes(), true),
            $s(SrotAgregats::codesFiscalesHorsDouanes(), true),
        );
        $fiscM = SrotAgregats::add(
            $s(SrotAgregats::codesDouanes(), false),
            $s(SrotAgregats::codesFiscalesHorsDouanes(), false),
        );
        $fiscP = SrotAgregats::add(
            $sPrec(SrotAgregats::codesDouanes()),
            $sPrec(SrotAgregats::codesFiscalesHorsDouanes()),
        );

        $nfC = $s(SrotAgregats::codesNonFiscales(), true);
        $nfM = $s(SrotAgregats::codesNonFiscales(), false);
        $nfP = $sPrec(SrotAgregats::codesNonFiscales());

        $cotC = $s(SrotAgregats::codesCotisationsSociales(), true);
        $cotM = $s(SrotAgregats::codesCotisationsSociales(), false);
        $cotP = $sPrec(SrotAgregats::codesCotisationsSociales());

        $autresC = $s(SrotAgregats::codesAutresRecettesBudgetaires(), true);
        $autresM = $s(SrotAgregats::codesAutresRecettesBudgetaires(), false);
        $autresP = $sPrec(SrotAgregats::codesAutresRecettesBudgetaires());

        $tvaRembC = $s(SrotAgregats::codesTvaRemboursements(), true);
        $tvaRembM = $s(SrotAgregats::codesTvaRemboursements(), false);
        $tvaRembP = $sPrec(SrotAgregats::codesTvaRemboursements());

        // B = fiscales + NF + cotisations + autres + pétrole − remboursements TVA (E-06).
        $bC = SrotAgregats::sub(
            SrotAgregats::add(
                SrotAgregats::add(SrotAgregats::add(SrotAgregats::add($fiscC, $nfC), $cotC), $autresC),
                $petroleC,
            ),
            $tvaRembC,
        );
        $bM = SrotAgregats::sub(
            SrotAgregats::add(
                SrotAgregats::add(SrotAgregats::add(SrotAgregats::add($fiscM, $nfM), $cotM), $autresM),
                $petroleM,
            ),
            $tvaRembM,
        );
        $bP = SrotAgregats::sub(
            SrotAgregats::add(
                SrotAgregats::add(SrotAgregats::add(SrotAgregats::add($fiscP, $nfP), $cotP), $autresP),
                $petroleP,
            ),
            $tvaRembP,
        );

        $antC = $s(SrotAgregats::codesDepensesAntTotaux(), true);
        $antM = $s(SrotAgregats::codesDepensesAntTotaux(), false);
        $antP = $sPrec(SrotAgregats::codesDepensesAntTotaux());

        $courC = $s(SrotAgregats::codesDepensesCourantBudgetaires(), true);
        $courM = $s(SrotAgregats::codesDepensesCourantBudgetaires(), false);
        $courP = $sPrec(SrotAgregats::codesDepensesCourantBudgetaires());

        $cC = SrotAgregats::add($antC, $courC);
        $cM = SrotAgregats::add($antM, $courM);
        $cP = SrotAgregats::add($antP, $courP);

        // D = D85 − R91 − D107 − D108 − D109 + R23 + R24 (E-06).
        $dBaseC = $s(SrotAgregats::codesDepensesNettesBase(), true);
        $dBaseM = $s(SrotAgregats::codesDepensesNettesBase(), false);
        $dBaseP = $sPrec(SrotAgregats::codesDepensesNettesBase());
        $r91C = $s(SrotAgregats::codesRecettesNonBudgetaires(), true);
        $r91M = $s(SrotAgregats::codesRecettesNonBudgetaires(), false);
        $r91P = $sPrec(SrotAgregats::codesRecettesNonBudgetaires());
        $dC = SrotAgregats::add(SrotAgregats::sub($dBaseC, $r91C), $tvaRembC);
        $dM = SrotAgregats::add(SrotAgregats::sub($dBaseM, $r91M), $tvaRembM);
        $dP = SrotAgregats::add(SrotAgregats::sub($dBaseP, $r91P), $tvaRembP);

        // A : cumul = balance ; mois = G du mois précédent (E-06).
        $aC = $balance;
        $aM = $mois === 1 ? $balance : $gMoisPrecedent;
        $aP = SrotAgregats::sub($aC, $aM);

        $eC = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aC, $bC), $cC), $dC);
        $eM = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aM, $bM), $cM), $dM);
        $eP = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aP, $bP), $cP), $dP);

        $finCodes = SrotAgregats::codesEmpruntsFinancement();
        $fC = SrotAgregats::sub(
            $s($finCodes, true),
            SrotAgregats::add(
                SrotAgregats::add(
                    $s(SrotAgregats::codesRemboursementsBta(), true),
                    $s(SrotAgregats::codesRemboursementsFacilites(), true),
                ),
                $s(SrotAgregats::codesRemboursementsDts(), true),
            ),
        );
        $fM = SrotAgregats::sub(
            $s($finCodes, false),
            SrotAgregats::add(
                SrotAgregats::add(
                    $s(SrotAgregats::codesRemboursementsBta(), false),
                    $s(SrotAgregats::codesRemboursementsFacilites(), false),
                ),
                $s(SrotAgregats::codesRemboursementsDts(), false),
            ),
        );
        $fP = SrotAgregats::sub(
            $sPrec($finCodes),
            SrotAgregats::add(
                SrotAgregats::add(
                    $sPrec(SrotAgregats::codesRemboursementsBta()),
                    $sPrec(SrotAgregats::codesRemboursementsFacilites()),
                ),
                $sPrec(SrotAgregats::codesRemboursementsDts()),
            ),
        );

        $gC = SrotAgregats::add($eC, $fC);
        $gM = SrotAgregats::add($eM, $fM);
        $gP = SrotAgregats::add($eP, $fP);

        $hC = SrotAgregats::add(
            $dispo['total_disponibilites'] ?? '0.00',
            $dispo['tresorerie_oisive'] ?? '0.00',
        );
        // Snapshot à date : mois = stock (plus forcé à 0 — E-06).
        $hM = $hC;
        $hP = '0.00';

        $iC = SrotAgregats::sub($hC, $gC);
        $iM = SrotAgregats::sub($hM, $gM);
        $iP = SrotAgregats::sub($hP, $gP);

        $jC = SrotAgregats::add(SrotAgregats::sub($gC, $hC), $iC);
        $jM = SrotAgregats::add(SrotAgregats::sub($gM, $hM), $iM);
        $jP = SrotAgregats::add(SrotAgregats::sub($gP, $hP), $iP);

        return compact(
            'petroleC', 'petroleM', 'petroleP',
            'fiscC', 'fiscM', 'fiscP',
            'nfC', 'nfM', 'nfP',
            'cotC', 'cotM', 'cotP',
            'bC', 'bM', 'bP',
            'antC', 'antM', 'antP',
            'courC', 'courM', 'courP',
            'cC', 'cM', 'cP',
            'dC', 'dM', 'dP',
            'aC', 'aM', 'aP',
            'eC', 'eM', 'eP',
            'fC', 'fM', 'fP',
            'gC', 'gM', 'gP',
            'hC', 'hM', 'hP',
            'iC', 'iM', 'iP',
            'jC', 'jM', 'jP',
        );
    }

    /**
     * Soldes de gestion — SPEC §8.3.
     *
     * @return array<string, mixed>
     */
    public function soldes(?int $periodeId = null): array
    {
        $sit = $this->situation($periodeId);
        $byId = [];
        foreach ($sit['lignes'] as $l) {
            $byId[$l['id']] = $l;
        }
        $get = static fn (string $id, string $col): string => $byId[$id][$col] ?? '0.00';

        $exceptionnellesM = '0.00'; // saisie à venir
        $antM = SrotAgregats::add($get('A', 'mois'), SrotAgregats::sub($exceptionnellesM, $get('C_ANT', 'mois')));
        // exercices antérieurs = ouverture + recettes exceptionnelles − dépenses antérieures
        $antCumul = SrotAgregats::add($get('A', 'cumul'), SrotAgregats::sub($exceptionnellesM, $get('C_ANT', 'cumul')));

        $courM = SrotAgregats::sub(
            SrotAgregats::sub($get('B', 'mois'), $exceptionnellesM),
            $get('C_COUR', 'mois'),
        );
        $courCumul = SrotAgregats::sub(
            SrotAgregats::sub($get('B', 'cumul'), $exceptionnellesM),
            $get('C_COUR', 'cumul'),
        );

        $dntM = $get('D', 'mois');
        $dntC = $get('D', 'cumul');
        $globalM = SrotAgregats::sub(SrotAgregats::add($antM, $courM), $dntM);
        $globalC = SrotAgregats::sub(SrotAgregats::add($antCumul, $courCumul), $dntC);

        $lignes = [
            [
                'id' => 'SG1',
                'libelle' => '1. Soldes exercices antérieurs',
                'mois' => $antM,
                'cumul' => $antCumul,
                '_fw' => 1,
            ],
            [
                'id' => 'SG2',
                'libelle' => '2. Solde exercice courant',
                'mois' => $courM,
                'cumul' => $courCumul,
                '_fw' => 1,
            ],
            [
                'id' => 'SG3',
                'libelle' => '3. Dépenses nettes de trésorerie',
                'mois' => $dntM,
                'cumul' => $dntC,
                '_fw' => 1,
            ],
            [
                'id' => 'SG4',
                'libelle' => '4. Solde global (1 + 2 − 3)',
                'mois' => $globalM,
                'cumul' => $globalC,
                '_fw' => 1,
            ],
            [
                'id' => 'SG5',
                'libelle' => '5. Financement',
                'mois' => $get('F', 'mois'),
                'cumul' => $get('F', 'cumul'),
                '_fw' => 1,
            ],
        ];

        return [
            'periode' => $sit['periode'],
            'lignes' => $lignes,
        ];
    }

    /**
     * Résumé SROT — SPEC §8.3 (soldes A–J de la situation).
     *
     * @return array<string, mixed>
     */
    public function resume(?int $periodeId = null): array
    {
        $sit = $this->situation($periodeId);
        $byId = [];
        foreach ($sit['lignes'] as $l) {
            $byId[(string) $l['id']] = $l;
        }
        $pick = static function (string $id) use ($byId): array {
            $l = $byId[$id] ?? null;

            return [
                'id' => $id,
                'libelle' => $l['libelle'] ?? $id,
                'mois' => $l['mois'] ?? '0.00',
                'cumul' => $l['cumul'] ?? '0.00',
                'millions_mois' => $l['millions_mois'] ?? '0.000000',
                'millions_cumul' => $l['millions_cumul'] ?? '0.000000',
            ];
        };

        return [
            'periode' => $sit['periode'],
            'note' => 'Résumé SROT (§8.3) — lettres A à J de la situation.',
            'lignes' => [
                $pick('A'), $pick('B'), $pick('C'), $pick('D'), $pick('E'),
                $pick('F'), $pick('G'), $pick('H'), $pick('I'), $pick('J'),
            ],
        ];
    }

    /**
     * Équilibre (exécution mois / cumul) — SPEC §8.4, feuille EQUILIBRE-Titrisation.
     *
     * @return array<string, mixed>
     */
    public function equilibre(?int $periodeId = null): array
    {
        [$periode, $annee, $mois] = $this->contexte($periodeId);
        $index = $this->indexConsolide($annee);
        $s = static fn (array $codes, bool $cumul): string => SrotAgregats::somme($index, $codes, $mois, $cumul);

        $lois = $this->loiFinancesRepository->listerParExercice($annee);
        $lfParLigne = $this->indexLfParLigneEquilibre($lois);
        $prevPlans = $this->indexPrevisionsPlans($annee, $mois);

        $totaux = [
            'ressource' => ['m' => '0.00', 'c' => '0.00'],
            'charge' => ['m' => '0.00', 'c' => '0.00'],
            'financement' => ['m' => '0.00', 'c' => '0.00'],
            'hors_budget' => ['m' => '0.00', 'c' => '0.00'],
        ];
        $chargesFinancieres = ['m' => '0.00', 'c' => '0.00'];

        $brouillon = [];
        foreach (EquilibreDefinition::lignes() as $def) {
            $groupe = $def['groupe'];
            $estSec = $groupe === 'section' || $def['niveau'] === 0;
            if ($estSec || $groupe === 'solde') {
                $brouillon[] = [
                    'def' => $def,
                    'ex_m' => '0.00',
                    'ex_c' => '0.00',
                    'lfi' => null,
                    'lfr' => null,
                    'prev_m' => null,
                    'prev_c' => null,
                ];
                continue;
            }

            $plus = $def['ex_codes'] ?? [];
            $moins = $def['ex_moins'] ?? [];
            $exM = SrotAgregats::sub($s($plus, false), $s($moins, false));
            $exC = SrotAgregats::sub($s($plus, true), $s($moins, true));

            $lfi = $lfParLigne[$def['id']]['lfi'] ?? '0.00';
            $lfr = $lfParLigne[$def['id']]['lfr'] ?? '0.00';
            if ($lfr === '0.00' && $lfi !== '0.00') {
                $lfr = $lfi;
            }

            $prevM = '0.00';
            if (!empty($def['prev_egal_execution'])) {
                $prevM = $exM;
            } elseif (isset($def['prev_source']) && isset($prevPlans[$def['prev_source']])) {
                $prevM = $prevPlans[$def['prev_source']];
            } elseif (bccomp($lfr, '0', 2) !== 0) {
                $prevM = bcdiv($lfr, '12', 2);
            }
            $prevC = bcmul($prevM, (string) max(0, $mois), 2);

            if (isset($totaux[$groupe])) {
                $totaux[$groupe]['m'] = bcadd($totaux[$groupe]['m'], $exM, 2);
                $totaux[$groupe]['c'] = bcadd($totaux[$groupe]['c'], $exC, 2);
            }
            if ($def['id'] === 'D_CF') {
                $chargesFinancieres = ['m' => $exM, 'c' => $exC];
            }

            $brouillon[] = [
                'def' => $def,
                'ex_m' => $exM,
                'ex_c' => $exC,
                'lfi' => $lfi,
                'lfr' => $lfr,
                'prev_m' => $prevM,
                'prev_c' => $prevC,
            ];
        }

        // Soldes A–E (SPEC §8.4).
        $soldeA = [
            'm' => bcsub($totaux['ressource']['m'], $totaux['charge']['m'], 2),
            'c' => bcsub($totaux['ressource']['c'], $totaux['charge']['c'], 2),
        ];
        $soldeB = [
            'm' => bcadd($soldeA['m'], $chargesFinancieres['m'], 2),
            'c' => bcadd($soldeA['c'], $chargesFinancieres['c'], 2),
        ];
        $soldeC = [
            'm' => bcsub($totaux['financement']['m'], $chargesFinancieres['m'], 2),
            'c' => bcsub($totaux['financement']['c'], $chargesFinancieres['c'], 2),
        ];
        $soldeD = [
            'm' => bcsub($soldeC['m'], $totaux['hors_budget']['m'], 2),
            'c' => bcsub($soldeC['c'], $totaux['hors_budget']['c'], 2),
        ];
        $soldeE = [
            'm' => bcadd($soldeA['m'], $soldeD['m'], 2),
            'c' => bcadd($soldeA['c'], $soldeD['c'], 2),
        ];
        $soldes = [
            'S_A' => $soldeA,
            'S_B' => $soldeB,
            'S_C' => $soldeC,
            'S_D' => $soldeD,
            'S_E' => $soldeE,
        ];

        $lignes = [];
        foreach ($brouillon as $row) {
            $def = $row['def'];
            $estSec = $def['groupe'] === 'section' || $def['niveau'] === 0;
            $exM = $row['ex_m'];
            $exC = $row['ex_c'];
            $prevM = $row['prev_m'];
            $prevC = $row['prev_c'];
            if ($def['groupe'] === 'solde' && isset($soldes[$def['id']])) {
                $exM = $soldes[$def['id']]['m'];
                $exC = $soldes[$def['id']]['c'];
                $prevM = null;
                $prevC = null;
            }
            $tauxM = (!$estSec && $prevM !== null && bccomp((string) $prevM, '0', 2) !== 0)
                ? bcmul(bcdiv((string) $exM, (string) $prevM, 6), '100', 2)
                : null;
            $tauxC = (!$estSec && $prevC !== null && bccomp((string) $prevC, '0', 2) !== 0)
                ? bcmul(bcdiv((string) $exC, (string) $prevC, 6), '100', 2)
                : null;
            $lfi = $row['lfi'];
            $lfr = $row['lfr'];
            $rarLfi = (!$estSec && $lfi !== null)
                ? (bccomp($lfi, '0', 2) > 0 ? SrotAgregats::sub($lfi, (string) $exC) : null)
                : null;
            $rarLfr = (!$estSec && $lfr !== null)
                ? (bccomp((string) $lfr, '0', 2) > 0 ? SrotAgregats::sub((string) $lfr, (string) $exC) : null)
                : null;

            $lignes[] = [
                'id' => $def['id'],
                'libelle' => $def['libelle'],
                'niveau' => $def['niveau'],
                'groupe' => $def['groupe'],
                'section' => $estSec,
                'lfi' => $estSec ? null : $lfi,
                'lfr' => $estSec ? null : $lfr,
                'prevision' => $estSec ? null : $prevM,
                'execution' => $estSec ? null : $exM,
                'taux' => $tauxM,
                'prevision_cumulee' => $estSec ? null : $prevC,
                'execution_cumulee' => $estSec ? null : $exC,
                'taux_cumule' => $tauxC,
                'rar_lfi' => $rarLfi !== null && bccomp($rarLfi, '0', 2) < 0 ? '0.00' : $rarLfi,
                'rar_lfr' => $rarLfr !== null && bccomp($rarLfr, '0', 2) < 0 ? '0.00' : $rarLfr,
            ];
        }

        $loiVig = ExecutionDotations::loiEnVigueur($lois);

        return [
            'periode' => [
                'id' => $periode->getId(),
                'exercice_annee' => $annee,
                'mois' => $mois,
                'statut' => $periode->getStatut()->value,
            ],
            'titrisation' => true,
            'loi_en_vigueur' => $loiVig?->getType()->value,
            'note' => 'EQUILIBRE-Titrisation (§8.4). LFI/LFR par ligne ; prévisions = plans (DGI/DGH/DGDDI/dette/titres) sinon LFR÷12 ; personnel = exécution.',
            'lignes' => $lignes,
        ];
    }

    /**
     * @param list<\App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LoiFinances> $lois
     *
     * @return array<string, array{lfi: string, lfr: string}>
     */
    private function indexLfParLigneEquilibre(array $lois): array
    {
        $out = [];
        foreach ($lois as $loi) {
            $slot = $loi->getType() === TypeLoiFinances::LFR ? 'lfr' : (
                $loi->getType() === TypeLoiFinances::LFI ? 'lfi' : null
            );
            if ($slot === null) {
                continue;
            }
            $recettes = [];
            foreach ($loi->getRecettes() as $r) {
                $code = strtoupper(trim($r->getRubriqueCode()));
                $recettes[$code] = bcadd($recettes[$code] ?? '0.00', $r->getMontant(), 2);
            }
            $parTitre = [];
            foreach ($loi->getDepenses() as $d) {
                $t = ExecutionDotations::normaliserTitre($d->getTitre());
                $parTitre[$t] = bcadd($parTitre[$t] ?? '0.00', $d->getMontant(), 2);
            }
            $fin = [];
            foreach ($loi->getFinancements() as $f) {
                $c = strtoupper(trim($f->getCode()));
                $fin[$c] = bcadd($fin[$c] ?? '0.00', $f->getMontant(), 2);
            }

            foreach (EquilibreDefinition::lignes() as $def) {
                $id = $def['id'];
                $mt = '0.00';
                if (!empty($def['lf_recette_codes'])) {
                    foreach ($def['lf_recette_codes'] as $code) {
                        $mt = bcadd($mt, $recettes[strtoupper($code)] ?? '0.00', 2);
                    }
                } elseif (!empty($def['lf_titre'])) {
                    $mt = $parTitre[$def['lf_titre']] ?? '0.00';
                } elseif (!empty($def['lf_financement_codes'])) {
                    foreach ($def['lf_financement_codes'] as $code) {
                        $mt = bcadd($mt, $fin[strtoupper($code)] ?? '0.00', 2);
                    }
                } else {
                    continue;
                }
                if (!isset($out[$id])) {
                    $out[$id] = ['lfi' => '0.00', 'lfr' => '0.00'];
                }
                $out[$id][$slot] = $mt;
            }
        }

        return $out;
    }

    /**
     * Somme des valeurs du mois sur une grille plan (FCFA stockés).
     *
     * @return array<string, string> TypeGrille->value → montant mois
     */
    private function indexPrevisionsPlans(int $annee, int $mois): array
    {
        $out = [];
        foreach ([
            TypeGrille::PLAN_DGI,
            TypeGrille::PLAN_DGH,
            TypeGrille::PLAN_DGDDI,
            TypeGrille::PLAN_DETTE,
            TypeGrille::PLAN_TITRES,
        ] as $type) {
            $grille = $this->grilleRepository->trouver($annee, $type);
            if ($grille === null) {
                continue;
            }
            $sum = '0.00';
            foreach ($grille->getLignes() as $ligne) {
                if ($ligne->isCalculable()) {
                    continue;
                }
                foreach ($ligne->getValeurs() as $v) {
                    if ($v->getMois() === $mois) {
                        $sum = bcadd($sum, $v->getMontant(), 2);
                    }
                }
            }
            // Plans en millions → FCFA (sauf DGDDI déjà FCFA).
            if ($type->uniteImportDefaut() === 'MILLIONS') {
                $sum = bcmul($sum, '1000000', 2);
            }
            $out[$type->value] = $sum;
        }

        return $out;
    }

    /**
     * @return array{0: Periode, 1: int, 2: int}
     */
    private function contexte(?int $periodeId): array
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if ($p === null) {
                throw new DonneesInvalidesException('Période introuvable.');
            }

            return [$p, $p->getExercice()->getAnnee(), $p->getMois()];
        }
        /** @var list<Periode> $periodes */
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)->getQuery()->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }
        $p = $periodes[0];

        return [$p, $p->getExercice()->getAnnee(), $p->getMois()];
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function indexConsolide(int $annee): array
    {
        $out = [];
        foreach ($this->montantMensuelRepository->listerParExercice($annee) as $m) {
            if ($m->getOrigine() === OrigineMontantMensuel::N1) {
                continue;
            }
            $code = $m->getRubriqueCode();
            $mois = $m->getMois();
            $out[$code][$mois] = bcadd($out[$code][$mois] ?? '0.00', $m->getMontant(), 2);
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>|null
     */
    private function lireArchive(int $exerciceAnnee, int $mois): ?array
    {
        $rows = $this->srotArchiveRepository->listerParExerciceMois($exerciceAnnee, $mois);
        if ($rows === []) {
            return null;
        }
        $out = [];
        foreach ($rows as $a) {
            $out[] = [
                'id' => $a->getLigneSrot(),
                'libelle' => $a->getLibelle(),
                'niveau' => $a->getNiveau(),
                'section' => $a->getNiveau() === 0,
                'cumul_precedent' => '0.00',
                'mois' => $a->getValeurMoisFcfa(),
                'cumul' => $a->getValeurCumulFcfa(),
                'millions_cumul_precedent' => '0.000000',
                'millions_mois' => SrotAgregats::enMillions($a->getValeurMoisFcfa()),
                'millions_cumul' => $a->getValeurCumulMillions(),
            ];
        }

        return $out;
    }
}

