<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Srot\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Enum\TypeGrille;
use App\Module\ServiceOperationsFinancieres\Enum\TypeLoiFinances;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionDotations;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\GrilleRepository;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\LoiFinancesRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Repository\SrotArchiveRepository;
use App\Module\ServiceOperationsFinancieres\Srot\Support\EquilibreDefinition;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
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
        private readonly RdModelCumulService $rdModelCumulService,
    ) {
    }

    /**
     * Lignes RD Model consolidées pour archive (préfixe RD_R / RD_D).
     *
     * @return list<array<string, mixed>>
     */
    public function etatRdPourArchive(?int $periodeId, string $sens): array
    {
        $etat = strtoupper($sens) === 'DEPENSE'
            ? $this->rdModelCumulService->etatDepenses($periodeId, 'srot')
            : $this->rdModelCumulService->etatRecettes($periodeId, 'srot');
        $prefix = strtoupper($sens) === 'DEPENSE' ? 'RD_D' : 'RD_R';
        $out = [];
        foreach ($etat['lignes'] ?? [] as $l) {
            $ligneRd = (int) ($l['ligne_rd'] ?? 0);
            $code = trim((string) ($l['code'] ?? ''));
            $id = $ligneRd > 0
                ? $prefix.$ligneRd
                : ($code !== '' ? $prefix.'_'.$code : '');
            if ($id === '') {
                continue;
            }
            $out[] = [
                'id' => $id,
                'libelle' => (string) ($l['libelle'] ?? $id),
                'niveau' => (int) ($l['niveau'] ?? 2),
                'mois' => (string) ($l['mois'] ?? '0.00'),
                'cumul' => (string) ($l['cumul'] ?? '0.00'),
                'millions_cumul' => (string) ($l['millions_cumul'] ?? SrotAgregats::enMillions((string) ($l['cumul'] ?? '0'))),
            ];
        }

        return $out;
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

        $detail = $this->detailSituation($index, $mois);

        $lignes = [
            $pack('A', 'A. Balance d\'entrée', $aP, $aM, $aC, 0, true),
            $pack('B', 'B. Recettes budgétaires brutes', $bP, $bM, $bC, 0, true),
            $pack('B_FIS', 'Recettes fiscales', $fiscP, $fiscM, $fiscC, 1),
            $pack('B_FIS_IS', 'Impôts sur les sociétés', $detail['fis_is']['p'], $detail['fis_is']['m'], $detail['fis_is']['c'], 2),
            $pack('B_FIS_DOU', 'Droits et taxes de douanes', $detail['fis_dou']['p'], $detail['fis_dou']['m'], $detail['fis_dou']['c'], 2),
            $pack('B_FIS_AUT', 'Autres recettes fiscales', $detail['fis_aut']['p'], $detail['fis_aut']['m'], $detail['fis_aut']['c'], 2),
            $pack('B_NF', 'Recettes non fiscales', $nfP, $nfM, $nfC, 1),
            $pack('B_PET', 'Recettes pétrolières', $petroleP, $petroleM, $petroleC, 1),
            $pack('B_COT', 'Cotisations sociales', $cotP, $cotM, $cotC, 1),
            $pack('B_AUT', 'Autres recettes', $detail['autres']['p'], $detail['autres']['m'], $detail['autres']['c'], 1),
            $pack('C', 'C. Dépenses budgétaires', $cP, $cM, $cC, 0, true),
            $pack('C_ANT', 'Exercices antérieurs', $antP, $antM, $antC, 1),
            $pack('C_COUR', 'Exercice courant', $courP, $courM, $courC, 1),
            $pack('C_COUR_PERS', 'Personnel', $detail['cour_pers']['p'], $detail['cour_pers']['m'], $detail['cour_pers']['c'], 2),
            $pack('C_COUR_INT', 'Intérêts', $detail['cour_int']['p'], $detail['cour_int']['m'], $detail['cour_int']['c'], 2),
            $pack('C_COUR_INV', 'Investissement', $detail['cour_inv']['p'], $detail['cour_inv']['m'], $detail['cour_inv']['c'], 2),
            $pack('D', 'D. Dépenses nettes de trésorerie', $dP, $dM, $dC, 0, true),
            $pack('D_CAP_EXT', 'Capital dette extérieure', $detail['d_cap_ext']['p'], $detail['d_cap_ext']['m'], $detail['d_cap_ext']['c'], 1),
            $pack('D_CAP_INT', 'Capital dette intérieure', $detail['d_cap_int']['p'], $detail['d_cap_int']['m'], $detail['d_cap_int']['c'], 1),
            $pack('D_TVA', 'Remboursements TVA', $detail['d_tva']['p'], $detail['d_tva']['m'], $detail['d_tva']['c'], 1),
            $pack('E', 'E. Solde (A + B − C − D)', $eP, $eM, $eC, 0, true),
            $pack('F', 'F. Financement', $fP, $fM, $fC, 0, true),
            $pack('G', 'G. Solde avec financement (E + F)', $gP, $gM, $gC, 0, true),
            $pack('H', 'H. Solde détaillé (disponibilités + oisive)', $hP, $hM, $hC, 0, true),
            $pack('I', 'I. Opérations en attente (H − G)', $iP, $iM, $iC, 0, true),
            $pack('J', 'J. Équilibre de trésorerie (G − H + I = 0)', $jP, $jM, $jC, 0, true),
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
            'note' => 'Mois ouvert recalculé (§8.2 / E-06). J est une identité algébrique, pas un gate de validation.',
            'lignes' => $lignes,
            'disponibilites' => $dispo,
            'totaux_controles' => $this->totauxControles($index, $mois, $bC, $cC, $dC, $fC),
            'identites' => [
                'e_eq_a_plus_b_moins_c_moins_d' => bccomp($eC, SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aC, $bC), $cC), $dC), 2) === 0,
                'g_eq_e_plus_f' => bccomp($gC, SrotAgregats::add($eC, $fC), 2) === 0,
                'j_eq_zero' => bccomp($jC, '0.00', 2) === 0,
            ],
        ];
    }

    /**
     * Détail §8.2 (sous-lignes B / C / D).
     *
     * @param array<string, array<string, array<int, string>>> $index sens → code → mois
     *
     * @return array<string, array{p: string, m: string, c: string}>
     */
    private function detailSituation(array $index, int $mois): array
    {
        $triplet = static function (SensMontantCompte $sens, array $codes) use ($index, $mois): array {
            $c = SrotAgregats::somme($index[$sens->value], $codes, $mois, true);
            $m = SrotAgregats::somme($index[$sens->value], $codes, $mois, false);
            $p = $mois <= 1 ? '0.00' : SrotAgregats::somme($index[$sens->value], $codes, $mois - 1, true);

            return ['p' => $p, 'm' => $m, 'c' => $c];
        };
        $recettes = static fn (array $codes): array => $triplet(SensMontantCompte::RECETTE, $codes);
        $depenses = static fn (array $codes): array => $triplet(SensMontantCompte::DEPENSE, $codes);

        $is = $recettes(['103', '184', '185', '187', '186', '188']);
        $dou = $recettes(SrotAgregats::codesDouanes());
        // Autres fiscales = hors douanes − IS (structure §8.2).
        $fisHors = $recettes(SrotAgregats::codesFiscalesHorsDouanes());
        $fisAut = [
            'p' => SrotAgregats::sub($fisHors['p'], $is['p']),
            'm' => SrotAgregats::sub($fisHors['m'], $is['m']),
            'c' => SrotAgregats::sub($fisHors['c'], $is['c']),
        ];

        return [
            'fis_is' => $is,
            'fis_dou' => $dou,
            'fis_aut' => $fisAut,
            'autres' => $recettes(SrotAgregats::codesAutresRecettesBudgetaires()),
            'cour_pers' => $depenses(SrotAgregats::codesPersonnelCourant()),
            'cour_int' => $depenses(SrotAgregats::codesInteretsCourant()),
            'cour_inv' => $depenses(SrotAgregats::codesInvestissementCourant()),
            'd_cap_ext' => $depenses(SrotAgregats::codesCapitalDetteExt()),
            'd_cap_int' => $depenses(SrotAgregats::codesCapitalDetteInt()),
            'd_tva' => $recettes(SrotAgregats::codesTvaRemboursements()),
        ];
    }

    /**
     * @param array<string, array<string, array<int, string>>> $index sens → code → mois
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
        $finBrut = SrotAgregats::somme($index[SensMontantCompte::RECETTE->value], SrotAgregats::codesEmpruntsFinancement(), $mois, true);
        $nonBudg = SrotAgregats::somme($index[SensMontantCompte::RECETTE->value], SrotAgregats::codesRecettesNonBudgetaires(), $mois, true);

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
     * @param array<string, array<string, array<int, string>>> $index sens → code → mois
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
        $somme = static fn (SensMontantCompte $sens, array $codes, bool $cumul): string => SrotAgregats::somme($index[$sens->value], $codes, $mois, $cumul);
        $precedent = static fn (SensMontantCompte $sens, array $codes): string => $mois <= 1
            ? '0.00'
            : SrotAgregats::somme($index[$sens->value], $codes, $mois - 1, true);
        // r : recettes, d : dépenses.
        $r = static fn (array $codes, bool $cumul): string => $somme(SensMontantCompte::RECETTE, $codes, $cumul);
        $d = static fn (array $codes, bool $cumul): string => $somme(SensMontantCompte::DEPENSE, $codes, $cumul);
        $rPrec = static fn (array $codes): string => $precedent(SensMontantCompte::RECETTE, $codes);
        $dPrec = static fn (array $codes): string => $precedent(SensMontantCompte::DEPENSE, $codes);

        $petroleC = $r(SrotAgregats::codesPetrole(), true);
        $petroleM = $r(SrotAgregats::codesPetrole(), false);
        $petroleP = $rPrec(SrotAgregats::codesPetrole());

        $fiscC = SrotAgregats::add(
            $r(SrotAgregats::codesDouanes(), true),
            $r(SrotAgregats::codesFiscalesHorsDouanes(), true),
        );
        $fiscM = SrotAgregats::add(
            $r(SrotAgregats::codesDouanes(), false),
            $r(SrotAgregats::codesFiscalesHorsDouanes(), false),
        );
        $fiscP = SrotAgregats::add(
            $rPrec(SrotAgregats::codesDouanes()),
            $rPrec(SrotAgregats::codesFiscalesHorsDouanes()),
        );

        $nfC = $r(SrotAgregats::codesNonFiscales(), true);
        $nfM = $r(SrotAgregats::codesNonFiscales(), false);
        $nfP = $rPrec(SrotAgregats::codesNonFiscales());

        $cotC = $r(SrotAgregats::codesCotisationsSociales(), true);
        $cotM = $r(SrotAgregats::codesCotisationsSociales(), false);
        $cotP = $rPrec(SrotAgregats::codesCotisationsSociales());

        $autresC = $r(SrotAgregats::codesAutresRecettesBudgetaires(), true);
        $autresM = $r(SrotAgregats::codesAutresRecettesBudgetaires(), false);
        $autresP = $rPrec(SrotAgregats::codesAutresRecettesBudgetaires());

        $tvaRembC = $r(SrotAgregats::codesTvaRemboursements(), true);
        $tvaRembM = $r(SrotAgregats::codesTvaRemboursements(), false);
        $tvaRembP = $rPrec(SrotAgregats::codesTvaRemboursements());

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

        $antC = $d(SrotAgregats::codesDepensesAntTotaux(), true);
        $antM = $d(SrotAgregats::codesDepensesAntTotaux(), false);
        $antP = $dPrec(SrotAgregats::codesDepensesAntTotaux());

        $courC = $d(SrotAgregats::codesDepensesCourantBudgetaires(), true);
        $courM = $d(SrotAgregats::codesDepensesCourantBudgetaires(), false);
        $courP = $dPrec(SrotAgregats::codesDepensesCourantBudgetaires());

        $cC = SrotAgregats::add($antC, $courC);
        $cM = SrotAgregats::add($antM, $courM);
        $cP = SrotAgregats::add($antP, $courP);

        // D = D85 − R91 − D107 − D108 − D109 + R23 + R24 (E-06).
        $dBaseC = $d(SrotAgregats::codesDepensesNettesBase(), true);
        $dBaseM = $d(SrotAgregats::codesDepensesNettesBase(), false);
        $dBaseP = $dPrec(SrotAgregats::codesDepensesNettesBase());
        $r91C = $r(SrotAgregats::codesRecettesNonBudgetaires(), true);
        $r91M = $r(SrotAgregats::codesRecettesNonBudgetaires(), false);
        $r91P = $rPrec(SrotAgregats::codesRecettesNonBudgetaires());
        $dC = SrotAgregats::add(SrotAgregats::sub($dBaseC, $r91C), $tvaRembC);
        $dM = SrotAgregats::add(SrotAgregats::sub($dBaseM, $r91M), $tvaRembM);
        $dP = SrotAgregats::add(SrotAgregats::sub($dBaseP, $r91P), $tvaRembP);

        // A : cumul = balance (stock) ; mois = G du mois précédent (0 en janvier) — §8.2 / E-06.
        $aC = $balance;
        $aM = $mois === 1 ? '0.00' : $gMoisPrecedent;
        $aP = SrotAgregats::sub($aC, $aM);

        $eC = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aC, $bC), $cC), $dC);
        $eM = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aM, $bM), $cM), $dM);
        $eP = SrotAgregats::sub(SrotAgregats::sub(SrotAgregats::add($aP, $bP), $cP), $dP);

        $finCodes = SrotAgregats::codesEmpruntsFinancement();
        $fC = SrotAgregats::sub(
            $r($finCodes, true),
            SrotAgregats::add(
                SrotAgregats::add(
                    $d(SrotAgregats::codesRemboursementsBta(), true),
                    $d(SrotAgregats::codesRemboursementsFacilites(), true),
                ),
                $d(SrotAgregats::codesRemboursementsDts(), true),
            ),
        );
        $fM = SrotAgregats::sub(
            $r($finCodes, false),
            SrotAgregats::add(
                SrotAgregats::add(
                    $d(SrotAgregats::codesRemboursementsBta(), false),
                    $d(SrotAgregats::codesRemboursementsFacilites(), false),
                ),
                $d(SrotAgregats::codesRemboursementsDts(), false),
            ),
        );
        $fP = SrotAgregats::sub(
            $rPrec($finCodes),
            SrotAgregats::add(
                SrotAgregats::add(
                    $dPrec(SrotAgregats::codesRemboursementsBta()),
                    $dPrec(SrotAgregats::codesRemboursementsFacilites()),
                ),
                $dPrec(SrotAgregats::codesRemboursementsDts()),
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
     * Soldes de gestion — SPEC §8.3 / CSV 56.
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
        $row = static function (
            string $id,
            string $lib,
            string $mois,
            string $cumul,
            int $niveau = 0,
        ): array {
            return [
                'id' => $id,
                'libelle' => $lib,
                'niveau' => $niveau,
                'mois' => $mois,
                'cumul' => $cumul,
                'millions_mois' => SrotAgregats::enMillions($mois),
                'millions_cumul' => SrotAgregats::enMillions($cumul),
                '_fw' => $niveau === 0 ? 1 : 0,
            ];
        };

        $exceptionnelles = '0.00'; // saisie à venir
        $ouvM = $get('A', 'mois');
        $ouvC = $get('A', 'cumul');
        $depAntM = $get('C_ANT', 'mois');
        $depAntC = $get('C_ANT', 'cumul');
        $soldeAntM = SrotAgregats::add($ouvM, SrotAgregats::sub($exceptionnelles, $depAntM));
        $soldeAntC = SrotAgregats::add($ouvC, SrotAgregats::sub($exceptionnelles, $depAntC));

        $recCourM = SrotAgregats::sub($get('B', 'mois'), $exceptionnelles);
        $recCourC = SrotAgregats::sub($get('B', 'cumul'), $exceptionnelles);
        $depCourM = $get('C_COUR', 'mois');
        $depCourC = $get('C_COUR', 'cumul');
        $soldeCourM = SrotAgregats::sub($recCourM, $depCourM);
        $soldeCourC = SrotAgregats::sub($recCourC, $depCourC);

        $dntM = $get('D', 'mois');
        $dntC = $get('D', 'cumul');
        $globalM = SrotAgregats::sub(SrotAgregats::add($soldeAntM, $soldeCourM), $dntM);
        $globalC = SrotAgregats::sub(SrotAgregats::add($soldeAntC, $soldeCourC), $dntC);
        $finM = $get('F', 'mois');
        $finC = $get('F', 'cumul');
        $dispoM = SrotAgregats::add($globalM, $finM);
        $dispoC = SrotAgregats::add($globalC, $finC);

        $lignes = [
            $row('SG_ANT', '1. Exercices antérieurs', $soldeAntM, $soldeAntC, 0),
            $row('SG_ANT_A', 'A. Solde d\'ouverture', $ouvM, $ouvC, 1),
            $row('SG_ANT_B', 'B. Recettes exceptionnelles', $exceptionnelles, $exceptionnelles, 1),
            $row('SG_ANT_C', 'C. Dépenses sur exercices antérieurs', $depAntM, $depAntC, 1),
            $row('SG_ANT_SOLDE', 'Solde antérieurs (A + B − C)', $soldeAntM, $soldeAntC, 1),
            $row('SG_COUR', '2. Exercice courant', $soldeCourM, $soldeCourC, 0),
            $row('SG_COUR_C', 'C. Recettes', $recCourM, $recCourC, 1),
            $row('SG_COUR_D', 'D. Dépenses', $depCourM, $depCourC, 1),
            $row('SG_COUR_SOLDE', 'Solde courant (C − D)', $soldeCourM, $soldeCourC, 1),
            $row('SG_DNT', '3. Dépenses nettes de trésorerie', $dntM, $dntC, 0),
            $row('SG_DNT_EXT', 'Capital dette extérieure', $get('D_CAP_EXT', 'mois'), $get('D_CAP_EXT', 'cumul'), 1),
            $row('SG_DNT_INT', 'Capital dette intérieure', $get('D_CAP_INT', 'mois'), $get('D_CAP_INT', 'cumul'), 1),
            $row('SG_DNT_TVA', 'Remboursements TVA', $get('D_TVA', 'mois'), $get('D_TVA', 'cumul'), 1),
            $row('SG_GLOBAL', '4. Solde global (1 + 2 − 3)', $globalM, $globalC, 0),
            $row('SG_FIN', '5. Financement', $finM, $finC, 0),
            $row('SG_DISPO', '6. Disponible (4 + 5)', $dispoM, $dispoC, 0),
        ];

        return [
            'periode' => $sit['periode'],
            'note' => 'Soldes de gestion (§8.3 / CSV 56).',
            'lignes' => $lignes,
        ];
    }

    /**
     * Résumé SROT — SPEC §8.3 / CSV 55.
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
        $pick = static function (string $id, ?string $libelle = null, int $niveau = 0) use ($byId): array {
            $l = $byId[$id] ?? null;
            $mois = $l['mois'] ?? '0.00';
            $cumul = $l['cumul'] ?? '0.00';
            $prec = $l['cumul_precedent'] ?? '0.00';

            return [
                'id' => $id,
                'libelle' => $libelle ?? ($l['libelle'] ?? $id),
                'niveau' => $niveau,
                'section' => $niveau === 0,
                'cumul_precedent' => $prec,
                'mois' => $mois,
                'cumul' => $cumul,
                'millions_cumul_precedent' => SrotAgregats::enMillions($prec),
                'millions_mois' => SrotAgregats::enMillions($mois),
                'millions_cumul' => SrotAgregats::enMillions($cumul),
            ];
        };

        $b = $byId['B'] ?? [];
        $c1 = $byId['C_COUR'] ?? [];
        $soldeBudgM = SrotAgregats::sub($b['mois'] ?? '0.00', $c1['mois'] ?? '0.00');
        $soldeBudgC = SrotAgregats::sub($b['cumul'] ?? '0.00', $c1['cumul'] ?? '0.00');
        $soldeBudgP = SrotAgregats::sub($b['cumul_precedent'] ?? '0.00', $c1['cumul_precedent'] ?? '0.00');

        $e = $byId['E'] ?? [];
        $f = $byId['F'] ?? [];
        $dispoM = SrotAgregats::add($e['mois'] ?? '0.00', $f['mois'] ?? '0.00');
        $dispoC = SrotAgregats::add($e['cumul'] ?? '0.00', $f['cumul'] ?? '0.00');
        $dispoP = SrotAgregats::add($e['cumul_precedent'] ?? '0.00', $f['cumul_precedent'] ?? '0.00');

        return [
            'periode' => $sit['periode'],
            'note' => 'Résumé SROT (§8.3 / CSV 55) — A, B, C.1, solde budgétaire, C.2, D, E, financement, disponible.',
            'lignes' => [
                $pick('A', 'A. Balance d\'entrée', 0),
                $pick('B', 'B. Recettes budgétaires', 0),
                $pick('B_FIS', 'Recettes fiscales', 1),
                $pick('B_NF', 'Recettes non fiscales', 1),
                $pick('B_COT', 'Recettes affectées CAS', 1),
                $pick('B_AUT', 'Autres recettes', 1),
                $pick('C', 'C. Dépenses budgétaires', 0),
                $pick('C_COUR', 'C.1 Dépenses sur exercice courant', 1),
                [
                    'id' => 'SOLDE_BUD',
                    'libelle' => 'Solde budgétaire courant (B − C.1)',
                    'niveau' => 1,
                    'section' => false,
                    'cumul_precedent' => $soldeBudgP,
                    'mois' => $soldeBudgM,
                    'cumul' => $soldeBudgC,
                    'millions_cumul_precedent' => SrotAgregats::enMillions($soldeBudgP),
                    'millions_mois' => SrotAgregats::enMillions($soldeBudgM),
                    'millions_cumul' => SrotAgregats::enMillions($soldeBudgC),
                ],
                $pick('C_ANT', 'C.2 Dépenses sur exercices antérieurs', 1),
                $pick('D', 'D. Dépenses nettes de trésorerie', 0),
                $pick('E', 'E. Solde (A + B − C − D)', 0),
                $pick('F', 'Financement', 0),
                [
                    'id' => 'DISPO',
                    'libelle' => 'Disponible (E + Financement)',
                    'niveau' => 0,
                    'section' => true,
                    'cumul_precedent' => $dispoP,
                    'mois' => $dispoM,
                    'cumul' => $dispoC,
                    'millions_cumul_precedent' => SrotAgregats::enMillions($dispoP),
                    'millions_mois' => SrotAgregats::enMillions($dispoM),
                    'millions_cumul' => SrotAgregats::enMillions($dispoC),
                ],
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
        $s = static fn (SensMontantCompte $sens, array $codes, bool $cumul): string => SrotAgregats::somme($index[$sens->value], $codes, $mois, $cumul);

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
        // II.2 Charges de trésorerie (amortissements, antérieurs, TVA, AGC, correspondants).
        $chargesTresorerie = ['m' => '0.00', 'c' => '0.00'];
        $idsTreso = ['D_AM_I', 'D_AM_E', 'D_ANT', 'D_TVA', 'D_AGC', 'D_CORR'];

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
            // Codes en moins : remboursements, donc dépenses (BTA nets, banques commerciales…).
            $sens = \in_array($groupe, ['ressource', 'financement'], true) ? SensMontantCompte::RECETTE : SensMontantCompte::DEPENSE;
            $exM = SrotAgregats::sub($s($sens, $plus, false), $s(SensMontantCompte::DEPENSE, $moins, false));
            $exC = SrotAgregats::sub($s($sens, $plus, true), $s(SensMontantCompte::DEPENSE, $moins, true));

            $lfi = $lfParLigne[$def['id']]['lfi'] ?? '0.00';
            $lfr = $lfParLigne[$def['id']]['lfr'] ?? '0.00';
            if ($lfr === '0.00' && $lfi !== '0.00') {
                $lfr = $lfi;
            }

            // Prévision : plan mensuel si présent, sinon exécution (plus LFR÷12 — C15).
            $prevM = '0.00';
            $prevC = '0.00';
            if (!empty($def['prev_egal_execution'])) {
                $prevM = $exM;
                $prevC = $exC;
            } elseif (isset($def['prev_source']) && isset($prevPlans[$def['prev_source']])) {
                $prevM = $prevPlans[$def['prev_source']];
                // Cumul = Σ mois ; sans historique mensuel du plan, approx. plan×mois.
                $prevC = bcmul($prevM, (string) max(0, $mois), 2);
            } else {
                $prevM = $exM;
                $prevC = $exC;
            }

            if (isset($totaux[$groupe])) {
                $totaux[$groupe]['m'] = bcadd($totaux[$groupe]['m'], $exM, 2);
                $totaux[$groupe]['c'] = bcadd($totaux[$groupe]['c'], $exC, 2);
            }
            if ($def['id'] === 'D_CF') {
                $chargesFinancieres = ['m' => $exM, 'c' => $exC];
            }
            if (\in_array($def['id'], $idsTreso, true)) {
                $chargesTresorerie['m'] = bcadd($chargesTresorerie['m'], $exM, 2);
                $chargesTresorerie['c'] = bcadd($chargesTresorerie['c'], $exC, 2);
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

        // Soldes A–E (SPEC §8.4). C = financement − charges de trésorerie II.2.
        $soldeA = [
            'm' => bcsub($totaux['ressource']['m'], $totaux['charge']['m'], 2),
            'c' => bcsub($totaux['ressource']['c'], $totaux['charge']['c'], 2),
        ];
        $soldeB = [
            'm' => bcadd($soldeA['m'], $chargesFinancieres['m'], 2),
            'c' => bcadd($soldeA['c'], $chargesFinancieres['c'], 2),
        ];
        $soldeC = [
            'm' => bcsub($totaux['financement']['m'], $chargesTresorerie['m'], 2),
            'c' => bcsub($totaux['financement']['c'], $chargesTresorerie['c'], 2),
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
     * @return array<string, array<string, array<int, string>>> sens → code → mois
     */
    private function indexConsolide(int $annee): array
    {
        return [
            SensMontantCompte::RECETTE->value => $this->montantMensuelRepository->index($annee, SensMontantCompte::RECETTE, OrigineMontantMensuel::SROT),
            SensMontantCompte::DEPENSE->value => $this->montantMensuelRepository->index($annee, SensMontantCompte::DEPENSE, OrigineMontantMensuel::SROT),
        ];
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

