<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Rapports\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\HorsSrotValeurRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\HorsSrotValeur;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RapportCommentaire;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutPeriode;
use App\Module\ServiceOperationsFinancieres\Enum\TypeLoiFinances;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionDepensesService;
use App\Module\ServiceOperationsFinancieres\Execution\Service\ExecutionRapService;
use App\Module\ServiceOperationsFinancieres\Parametrage\Repository\LoiFinancesRepository;
use App\Module\ServiceOperationsFinancieres\Rapports\Repository\RapportCommentaireRepository;
use App\Module\ServiceOperationsFinancieres\Rapports\Support\DgbfipCsvLoader;
use App\Module\ServiceOperationsFinancieres\Rapports\Support\DgbfipRecettesMapping;
use App\Module\ServiceOperationsFinancieres\Rapports\Support\Resume0Grille;
use App\Module\ServiceOperationsFinancieres\Rapports\Support\TableRapportFiche;
use App\Module\ServiceOperationsFinancieres\Rapports\Support\TdbReferenceLoader;
use App\Module\ServiceOperationsFinancieres\Srot\Service\SrotSituationService;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SrotAgregats;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Rapports SOF — SPEC §11 (Lot 12) : Fiche SROT, TDB, DGBFiP.
 */
class RapportsService
{
    private const COMMENTAIRES = [
        'commentaire_recettes',
        'commentaire_depenses',
        'commentaire_financement',
    ];

    public function __construct(
        private readonly PeriodeRepository $periodeRepository,
        private readonly RapportCommentaireRepository $rapportCommentaireRepository,
        private readonly HorsSrotValeurRepository $horsSrotValeurRepository,
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly LoiFinancesRepository $loiFinancesRepository,
        private readonly SrotSituationService $srotSituationService,
        private readonly ExecutionRapService $executionRapService,
        private readonly ExecutionDepensesService $executionDepensesService,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Fiche SROT (MBCP) — Table Rapport (CSV 65) + INDEX Résumé_0 (CSV 76 / live).
     *
     * @return array<string, mixed>
     */
    public function ficheSrot(?int $periodeId = null): array
    {
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();

        $dir = $this->dirListes();
        $table = TableRapportFiche::depuisCsv($dir.'/'.TableRapportFiche::LISTE65);
        $grille = Resume0Grille::depuisCsv($dir.'/'.TableRapportFiche::LISTE76);
        $variablesTable = $table->resoudre($grille, $mois, $annee);

        // KPIs situation (compat + bandeau) — conservés en tête.
        $sit = $this->srotSituationService->situation($periode->getId());
        $byId = [];
        foreach ($sit['lignes'] as $l) {
            $byId[$l['id']] = $l;
        }
        $rap = $this->executionRapService->situation($periode->getId());
        $get = static fn (string $id, string $col = 'mois'): string => (string) ($byId[$id][$col] ?? '0.00');
        $index = $this->indexConsolide($annee);
        $amort = bcadd(
            SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteExt(), $mois, false),
            SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteInt(), $mois, false),
            2,
        );
        $kpis = [
            ['nom' => 'RECETTES_BUDGETAIRES', 'valeur' => $get('B'), 'source' => 'situation.B.mois', 'document' => 'KPI'],
            ['nom' => 'DEPENSES_TOTALES', 'valeur' => $get('C'), 'source' => 'situation.C.mois', 'document' => 'KPI'],
            ['nom' => 'SOLDE_MOIS', 'valeur' => $get('E'), 'source' => 'situation.E.mois', 'document' => 'KPI'],
            ['nom' => 'TIRAGES', 'valeur' => $get('F'), 'source' => 'situation.F.mois', 'document' => 'KPI'],
            ['nom' => 'AMORTISSEMENTS', 'valeur' => $amort, 'source' => 'AZ+AAA', 'document' => 'KPI'],
            ['nom' => 'RAP_TOTAL', 'valeur' => (string) ($rap['kpis']['total_rap'] ?? '0.00'), 'source' => 'execution.rap', 'document' => 'KPI'],
            ['nom' => 'SOLDE_AVEC_FINANCEMENT', 'valeur' => $get('G'), 'source' => 'situation.G.mois', 'document' => 'KPI'],
            ['nom' => 'EQUILIBRE_TRESORERIE', 'valeur' => $get('J'), 'source' => 'situation.J.mois', 'document' => 'KPI'],
            ['nom' => 'RECETTES_CUMUL', 'valeur' => $get('B', 'cumul'), 'source' => 'situation.B.cumul', 'document' => 'KPI'],
            ['nom' => 'DEPENSES_CUMUL', 'valeur' => $get('C', 'cumul'), 'source' => 'situation.C.cumul', 'document' => 'KPI'],
        ];

        $variables = array_merge($kpis, $variablesTable);

        $commentaires = [];
        foreach (self::COMMENTAIRES as $cle) {
            $row = $this->rapportCommentaireRepository->trouver((int) $periode->getId(), $cle);
            $commentaires[$cle] = $row?->getTexte() ?? '';
        }

        return [
            'periode' => $this->metaPeriode($periode),
            'peut_generer' => in_array(
                $periode->getStatut(),
                [StatutPeriode::VALIDEE, StatutPeriode::PUBLIEE, StatutPeriode::OUVERTE, StatutPeriode::EN_CONTROLE],
                true,
            ),
            'note' => sprintf(
                'Table Rapport : %d variables (CSV 65) via INDEX Résumé_0. Modèle Word Fiche [Template].docx à brancher (PhpWord) — export HTML/PDF disponible.',
                $table->count(),
            ),
            'nb_variables_table' => $table->count(),
            'variables' => $variables,
            'variables_table' => $variablesTable,
            'commentaires' => $commentaires,
            'apercu_html' => $this->apercuFicheHtml($periode, $variablesTable, $commentaires),
        ];
    }

    /**
     * @param array<string, string> $commentaires
     *
     * @return array<string, mixed>
     */
    public function enregistrerCommentaires(int $periodeId, array $commentaires): array
    {
        $periode = $this->exigerPeriode($periodeId);
        foreach ($commentaires as $cle => $texte) {
            $cle = (string) $cle;
            if (!in_array($cle, self::COMMENTAIRES, true)) {
                continue;
            }
            $row = $this->rapportCommentaireRepository->trouver($periodeId, $cle);
            if ($row === null) {
                $row = new RapportCommentaire($periode, $cle);
                $this->em->persist($row);
            }
            $row->setTexte(trim((string) $texte));
        }
        $this->em->flush();

        return $this->ficheSrot($periodeId);
    }

    /**
     * Tableau de bord — SROT + hors SROT.
     *
     * @return array<string, mixed>
     */
    public function tableauDeBord(?int $periodeId = null): array
    {
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $sit = $this->srotSituationService->situation($periode->getId());
        $byId = [];
        foreach ($sit['lignes'] as $l) {
            $byId[$l['id']] = $l;
        }

        $hors = [];
        foreach ($this->horsSrotValeurRepository->lister($annee) as $h) {
            $hors[$h->getCode()][$h->getMois()] = $h->getValeur();
        }

        $moisBrent = [];
        for ($m = max(1, $mois - 5); $m <= $mois; ++$m) {
            $moisBrent[] = [
                'mois' => $m,
                'brent' => $hors['brent'][$m] ?? '',
                'usd_xaf' => $hors['usd_xaf'][$m] ?? '',
                'prevision_lf' => $hors['brent_prev'][$m] ?? '72',
            ];
        }

        $ref = TdbReferenceLoader::charger($this->dirListes());

        return [
            'periode' => $this->metaPeriode($periode),
            'srot' => [
                'recettes' => $byId['B']['mois'] ?? '0.00',
                'depenses' => $byId['C']['mois'] ?? '0.00',
                'solde' => $byId['E']['mois'] ?? '0.00',
                'financement' => $byId['F']['mois'] ?? '0.00',
                'equilibre' => $byId['J']['mois'] ?? '0.00',
                'mode' => $sit['mode'] ?? 'ouvert',
            ],
            'tableaux' => [
                'recettes' => $ref['recettes'],
                'depenses' => $ref['depenses'],
                'financement' => $ref['financement'],
                'complements' => $ref['complements'],
            ],
            'hors_srot' => [
                'cours' => $moisBrent,
                'ota_ressources' => $hors['ota_ressources'][0] ?? ($hors['ota_ressources'][$mois] ?? ''),
                'ota_charges' => $hors['ota_charges'][0] ?? ($hors['ota_charges'][$mois] ?? ''),
                'tmp_bta' => $hors['tmp_bta'][0] ?? '',
                'pmp_ota' => $hors['pmp_ota'][0] ?? '',
                'pib_nominal' => $hors['pib_nominal'][0] ?? '',
                'debits_t1' => $hors['debit_t1'][0] ?? '',
                'debits_t2' => $hors['debit_t2'][0] ?? '',
                'debits_t3' => $hors['debit_t3'][0] ?? '',
            ],
            'note' => 'TDB : KPIs SROT live + tableaux de référence CSV 66–69 ; hors SROT saisis par le SCR (SPEC §11).',
        ];
    }

    /**
     * @param list<array<string, mixed>> $valeurs
     *
     * @return array<string, mixed>
     */
    public function enregistrerHorsSrot(int $exerciceAnnee, array $valeurs): array
    {
        foreach ($valeurs as $row) {
            if (!\is_array($row) || !isset($row['code'])) {
                continue;
            }
            $code = trim((string) $row['code']);
            $mois = isset($row['mois']) ? (int) $row['mois'] : 0;
            $valeur = trim((string) ($row['valeur'] ?? ''));
            $ent = $this->horsSrotValeurRepository->trouver($exerciceAnnee, $mois, $code);
            if ($ent === null) {
                $ent = new HorsSrotValeur($exerciceAnnee, $mois, $code, $valeur);
                $this->em->persist($ent);
            } else {
                $ent->setValeur($valeur);
            }
        }
        $this->em->flush();

        return ['ok' => true, 'exercice' => $exerciceAnnee, 'nb' => count($valeurs)];
    }

    /**
     * Exécution DGBFiP — onglets.
     *
     * @return array<string, mixed>
     */
    public function dgbfip(?int $periodeId = null, string $loi = 'LFR'): array
    {
        $periode = $this->exigerPeriode($periodeId);
        $annee = $periode->getExercice()->getAnnee();
        $mois = $periode->getMois();
        $index = $this->indexConsolide($annee);
        $lfi = $this->totauxLoi($annee, TypeLoiFinances::LFI);
        $lfr = $this->totauxLoi($annee, TypeLoiFinances::LFR);
        if ($lfr === '0.00') {
            $lfr = $lfi;
        }

        $typeLoi = strtoupper($loi) === 'LFI' ? TypeLoiFinances::LFI : TypeLoiFinances::LFR;
        $indexLf = $this->indexLfRecette($annee, $typeLoi);
        // Repli LFI si LFR vide.
        if ($indexLf === [] && $typeLoi === TypeLoiFinances::LFR) {
            $indexLf = $this->indexLfRecette($annee, TypeLoiFinances::LFI);
        }

        $recettes = [];
        foreach (DgbfipRecettesMapping::articles() as $article => $def) {
            $exec = SrotAgregats::somme($index, $def['codes'], $mois, true);
            // E-17 : prévision par article depuis lf_recette (pas LFR ÷ 29).
            $partPrev = '0.00';
            foreach ($def['codes'] as $code) {
                $partPrev = bcadd($partPrev, $indexLf[$code] ?? '0.00', 2);
            }
            $taux = bccomp($partPrev, '0', 2) === 0
                ? null
                : bcmul(bcdiv($exec, $partPrev, 6), '100', 2);
            $recettes[] = [
                'article' => $article,
                'libelle' => $def['libelle'],
                'lfi' => $partPrev,
                'execution' => $exec,
                'taux' => $taux,
                'codes' => $def['codes'],
            ];
        }

        $dep = $this->executionDepensesService->parTitres($periode->getId());
        $depenses = [];
        foreach ($dep['lignes'] as $l) {
            $dot = (string) $l['dotation'];
            $regl = (string) $l['total_reglements'];
            $taux = bccomp($dot, '0', 2) === 0
                ? null
                : bcmul(bcdiv($regl, $dot, 6), '100', 2);
            $depenses[] = [
                'libelle' => $l['libelle'],
                'lfi' => $dot,
                'ordonnancements' => $l['ordonne'],
                'reglements' => $regl,
                'taux' => $taux,
            ];
        }

        $sit = $this->srotSituationService->situation($periode->getId());
        $byId = [];
        foreach ($sit['lignes'] as $l) {
            $byId[$l['id']] = $l;
        }
        $tresorerie = [
            ['libelle' => 'Tirages / financement', 'execution' => $byId['F']['cumul'] ?? '0.00'],
            ['libelle' => 'Amortissements (dette)', 'execution' => bcadd(
                SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteExt(), $mois, true),
                SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteInt(), $mois, true),
                2,
            )],
            ['libelle' => 'Solde avec financement', 'execution' => $byId['G']['cumul'] ?? '0.00'],
        ];

        $loiLibelle = sprintf('%s %d', strtoupper($loi), $annee);
        $dir = $this->dirListes();
        $mappingRd = DgbfipCsvLoader::mappingArticlesRd($dir.'/75-dgbfip-rd-recettes.csv');

        // Amortissements en millions (SPEC §11 ÷ 1e6).
        $amortCumul = bcadd(
            SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteExt(), $mois, true),
            SrotAgregats::somme($index, SrotAgregats::codesCapitalDetteInt(), $mois, true),
            2,
        );
        $tresorerie[] = [
            'libelle' => 'Amortissements (M FCFA)',
            'execution' => bcdiv($amortCumul, '1000000', 2),
        ];

        $cas = DgbfipCsvLoader::casMai($dir.'/73-dgbfip-cas-mai-2025.csv');
        $adp = DgbfipCsvLoader::adpMai($dir.'/74-dgbfip-adp-mai-2025.csv');

        return [
            'periode' => $this->metaPeriode($periode),
            'parametres' => [
                'annee' => $annee,
                'loi' => $loiLibelle,
                'mois' => $mois,
                'colonne_excel' => chr(97 + 2 * $mois),
                'nb_articles_mapping_rd' => count($mappingRd),
            ],
            'note' => sprintf(
                'Prévisions lf_recette (E-17). Mapping RD CSV 75 : %d articles. CAS/ADP : référence mai 2025 (CSV 73–74) tant que lots CAS absents.',
                count($mappingRd),
            ),
            'totaux_loi' => ['lfi' => $lfi, 'lfr' => $lfr],
            'onglets' => [
                'recettes' => $recettes,
                'depenses' => $depenses,
                'tresorerie' => $tresorerie,
                'cas' => $cas,
                'adp' => $adp,
            ],
        ];
    }

    /**
     * Export classeur DGBFiP (xlsx).
     *
     * @return array{filename: string, content: string, content_type: string}
     */
    public function exporterDgbfipXlsx(?int $periodeId = null, string $loi = 'LFR'): array
    {
        $data = $this->dgbfip($periodeId, $loi);
        $ss = new Spreadsheet();

        $ws = $ss->getActiveSheet();
        $ws->setTitle('Recettes');
        $ws->fromArray(['Article', 'Libellé', 'LFI/LFR', 'Exécution cumul', 'Taux %'], null, 'A1');
        $r = 2;
        foreach ($data['onglets']['recettes'] as $row) {
            $ws->fromArray([
                $row['article'],
                $row['libelle'],
                $row['lfi'],
                $row['execution'],
                $row['taux'],
            ], null, 'A'.$r);
            ++$r;
        }

        $ws2 = $ss->createSheet();
        $ws2->setTitle('Depenses');
        $ws2->fromArray(['Libellé', 'LFI', 'Ordonnancements', 'Règlements', 'Taux %'], null, 'A1');
        $r = 2;
        foreach ($data['onglets']['depenses'] as $row) {
            $ws2->fromArray([
                $row['libelle'],
                $row['lfi'],
                $row['ordonnancements'],
                $row['reglements'],
                $row['taux'],
            ], null, 'A'.$r);
            ++$r;
        }

        $ws3 = $ss->createSheet();
        $ws3->setTitle('Tresorerie');
        $ws3->fromArray(['Rubrique', 'Exécution'], null, 'A1');
        $r = 2;
        foreach ($data['onglets']['tresorerie'] as $row) {
            $ws3->fromArray([$row['libelle'], $row['execution']], null, 'A'.$r);
            ++$r;
        }

        $ws4 = $ss->createSheet();
        $ws4->setTitle('CAS');
        $ws4->fromArray(['Libellé', 'LFI', 'Exécution', 'Taux'], null, 'A1');
        $r = 2;
        foreach ($data['onglets']['cas'] ?? [] as $row) {
            $ws4->fromArray([
                $row['libelle'] ?? '',
                $row['lfi'] ?? '',
                $row['execution'] ?? '',
                $row['taux'] ?? '',
            ], null, 'A'.$r);
            ++$r;
        }

        $ws5 = $ss->createSheet();
        $ws5->setTitle('ADP');
        $ws5->fromArray(['Article', 'Bénéficiaires', 'Nature', 'LFI', 'Exécution', 'Taux'], null, 'A1');
        $r = 2;
        foreach ($data['onglets']['adp'] ?? [] as $row) {
            $ws5->fromArray([
                $row['article'] ?? '',
                $row['beneficiaires'] ?? '',
                $row['nature'] ?? '',
                $row['lfi'] ?? '',
                $row['execution'] ?? '',
                $row['taux'] ?? '',
            ], null, 'A'.$r);
            ++$r;
        }

        $ws6 = $ss->createSheet();
        $ws6->setTitle('Parametres');
        $ws6->fromArray([
            ['Année', $data['parametres']['annee']],
            ['Loi', $data['parametres']['loi']],
            ['Mois', $data['parametres']['mois']],
            ['Colonne Excel', $data['parametres']['colonne_excel']],
            ['Note', $data['note']],
        ], null, 'A1');

        $tmp = tempnam(sys_get_temp_dir(), 'dgbfip');
        (new Xlsx($ss))->save($tmp);
        $content = (string) file_get_contents($tmp);
        @unlink($tmp);

        $filename = sprintf(
            'DGBFiP_%d_%02d.xlsx',
            $data['parametres']['annee'],
            $data['parametres']['mois'],
        );

        return [
            'filename' => $filename,
            'content' => $content,
            'content_type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ];
    }

    /**
     * Export HTML fiche SROT (impression → PDF).
     *
     * @return array{filename: string, content: string, content_type: string}
     */
    public function exporterFicheHtml(?int $periodeId = null): array
    {
        $fiche = $this->ficheSrot($periodeId);
        $p = $fiche['periode'];
        $filename = sprintf('Fiche_SROT_%d_%02d.html', $p['exercice_annee'], $p['mois']);

        return [
            'filename' => $filename,
            'content' => (string) $fiche['apercu_html'],
            'content_type' => 'text/html; charset=UTF-8',
        ];
    }

    /**
     * @param list<array{nom: string, valeur: string}> $variables
     * @param array<string, string>                    $commentaires
     */
    private function apercuFicheHtml(Periode $periode, array $variables, array $commentaires): string
    {
        $titre = sprintf('Fiche SROT · %02d/%d', $periode->getMois(), $periode->getExercice()->getAnnee());
        $rows = '';
        foreach ($variables as $v) {
            $rows .= sprintf(
                '<tr><td class="m">%s</td><td class="r">%s</td></tr>',
                htmlspecialchars($v['nom']),
                htmlspecialchars($v['valeur']),
            );
        }
        $coms = '';
        foreach ($commentaires as $k => $t) {
            if ($t === '') {
                continue;
            }
            $coms .= sprintf(
                '<p><strong>%s</strong><br/>%s</p>',
                htmlspecialchars(str_replace('_', ' ', $k)),
                nl2br(htmlspecialchars($t)),
            );
        }

        return <<<HTML
<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"/><title>{$titre}</title>
<style>
body{font-family:"IBM Plex Sans",Arial,sans-serif;color:#0f172a;font-size:12px;margin:24px}
h1{font-size:18px} table{width:100%;border-collapse:collapse;margin:16px 0}
td,th{border-bottom:1px solid #e2e8f0;padding:8px;text-align:left}
.m{font-family:"IBM Plex Mono",monospace}.r{text-align:right;font-family:"IBM Plex Mono",monospace}
@media print{.noprint{display:none}}
</style></head><body>
<button class="noprint" onclick="window.print()">Imprimer / PDF</button>
<h1>{$titre}</h1>
<p>Situation résumée des opérations du Trésor — DOMF / SOF</p>
<table><thead><tr><th>Variable</th><th>Valeur (FCFA)</th></tr></thead><tbody>{$rows}</tbody></table>
{$coms}
</body></html>
HTML;
    }

    private function totauxLoi(int $annee, TypeLoiFinances $type): string
    {
        $s = '0.00';
        foreach ($this->indexLfRecette($annee, $type) as $montant) {
            $s = bcadd($s, $montant, 2);
        }

        return $s;
    }

    /**
     * Index rubrique_code → montant LF (E-17).
     *
     * @return array<string, string>
     */
    private function indexLfRecette(int $annee, TypeLoiFinances $type): array
    {
        $out = [];
        foreach ($this->loiFinancesRepository->listerParExercice($annee) as $loi) {
            if ($loi->getType() !== $type) {
                continue;
            }
            foreach ($loi->getRecettes() as $r) {
                $code = $r->getRubriqueCode();
                $out[$code] = bcadd($out[$code] ?? '0.00', $r->getMontant(), 2);
            }
        }

        return $out;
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
     * @return array<string, mixed>
     */
    private function metaPeriode(Periode $p): array
    {
        return [
            'id' => $p->getId(),
            'exercice_annee' => $p->getExercice()->getAnnee(),
            'mois' => $p->getMois(),
            'statut' => $p->getStatut()->value,
            'statut_libelle' => $p->getStatut()->libelle(),
            'date_situation' => $p->getDateSituation()?->format('Y-m-d'),
        ];
    }

    private function exigerPeriode(?int $periodeId): Periode
    {
        if ($periodeId !== null && $periodeId > 0) {
            $p = $this->periodeRepository->find($periodeId);
            if (!$p instanceof Periode) {
                throw new DonneesInvalidesException(sprintf('Période #%d introuvable.', $periodeId));
            }

            return $p;
        }
        $periodes = $this->periodeRepository->createQueryBuilder('p')
            ->leftJoin('p.exercice', 'e')->addSelect('e')
            ->orderBy('e.annee', 'DESC')->addOrderBy('p.mois', 'DESC')
            ->setMaxResults(1)->getQuery()->getResult();
        if ($periodes === []) {
            throw new DonneesInvalidesException('Aucune période SROT.');
        }

        return $periodes[0];
    }

    private function dirListes(): string
    {
        return dirname(__DIR__, 5).'/resources/sof/parametrable/listes';
    }
}
