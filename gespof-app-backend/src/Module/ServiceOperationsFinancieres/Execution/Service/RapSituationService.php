<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use App\Module\ServiceOperationsFinancieres\Execution\Support\ExecutionRapCalcul;
use App\Module\ServiceOperationsFinancieres\Execution\Support\RapSyntheseBuilder;
use App\Module\ServiceOperationsFinancieres\Parametrage\Support\RapParametresDefaut;

/**
 * Pipeline Methods.donnees_rap (SPEC-RAP-production §4).
 */
final class RapSituationService
{
    /** @var list<string> */
    public const COLONNES_RAP = [
        'ECHÉANCE', 'STATUT', 'EXERCICE', 'TYPE', 'EX', 'ORDONNANCE', 'N_LIG', 'D_EMIS',
        'MIN', 'MINISTÈRE', 'MIS', 'MISSION', 'PROG', 'PROGRAMME', 'ACT', 'TIT', 'TITRE',
        'BOP', 'UO', 'LIB_UO', 'PC', 'LIB_PC', 'NAT', 'NATURE', 'MDR', 'MATRIC', 'NOM',
        'M_BRUT', 'RAP', 'D_VISA', 'OBJET', 'C_BLOCAG', 'L_BLOCAG', 'C_CATEG', 'ORIG',
        'Mois', 'Prog_L', 'Mis_L', 'Min_L', 'Invest', 'Arriérés', 'Instances', 'time_to_RAP',
    ];

    /**
     * @param list<array<string, mixed>> $bop
     * @param list<array<string, mixed>> $avant
     * @param list<array<string, mixed>> $cdel
     * @param array<string, mixed>       $parametres
     *
     * @return array<string, mixed>
     */
    public function calculer(
        array $bop,
        array $avant,
        array $cdel,
        \DateTimeImmutable $dv,
        array $parametres,
    ): array {
        $params = array_merge(RapParametresDefaut::script(), $parametres);
        $annee = (int) $dv->format('Y');
        $ecartees = [];
        $controles = [
            'rap_negatifs' => [],
            'echeances_vides' => [],
            'cdel_inegalite' => [],
            'ecartes_par_etape' => [],
        ];

        $p3 = array_map('strval', (array) ($params['P3'] ?? []));
        $p4 = (int) ($params['P4'] ?? 2015);
        $p5 = array_map('strtoupper', array_map('strval', (array) ($params['P5'] ?? ['ENT'])));
        $p6 = array_map('strval', (array) ($params['P6'] ?? []));
        $p7 = array_map('strtoupper', array_map('strval', (array) ($params['P7'] ?? ['ENT'])));
        $p8 = array_map('strval', (array) ($params['P8'] ?? []));
        $p9 = array_map('strtoupper', array_map('strval', (array) ($params['P9'] ?? [])));
        $p10 = (string) ($params['P10'] ?? 0);
        $p11 = array_map('strval', (array) ($params['P11'] ?? ['5']));
        $p12 = (string) ($params['P12'] ?? 'nature');
        $p13 = (array) ($params['P13'] ?? []);
        $p14 = (array) ($params['P14'] ?? RapParametresDefaut::script()['P14']);
        $p15 = (array) ($params['P15'] ?? ['TYPE', 'ECHÉANCE']);
        $delai = (int) ($params['P2'] ?? 90);

        // 1. Exclusion natures — avant
        $avant = $this->filtrer(
            $avant,
            static function (array $l) use ($p6): bool {
                $nat = trim((string) ($l['NATURE'] ?? ''));

                foreach ($p6 as $excl) {
                    if (strcasecmp($nat, (string) $excl) === 0) {
                        return false;
                    }
                }

                return true;
            },
            '1',
            'NATURE_EXCLUE',
            'AVANT_BOP',
            $ecartees,
            $controles,
        );

        // 2. Exclusion MDR — bop
        $bop = $this->filtrer(
            $bop,
            static function (array $l) use ($p3): bool {
                $mdr = trim((string) ($l['MDR'] ?? ''));

                return $mdr === '' || !in_array($mdr, $p3, true);
            },
            '2',
            'MDR_EXCLU',
            'BOP',
            $ecartees,
            $controles,
        );

        // 3. Premier exercice BOP
        $bop = $this->filtrer(
            $bop,
            static function (array $l) use ($p4, $p5): bool {
                $ex = (int) ($l['EX'] ?? 0);
                $cat = strtoupper(trim((string) ($l['C_CATEG'] ?? '')));
                if ($ex === $p4) {
                    return in_array($cat, $p5, true);
                }

                return $ex > $p4;
            },
            '3',
            'PREMIER_EXERCICE_BOP',
            'BOP',
            $ecartees,
            $controles,
        );

        // 4. Catégories avant BOP
        $avant = $this->filtrer(
            $avant,
            static function (array $l) use ($p7): bool {
                return in_array(strtoupper(trim((string) ($l['C_CATEG'] ?? ''))), $p7, true);
            },
            '4',
            'CATEGORIE_AVANT_BOP',
            'AVANT_BOP',
            $ecartees,
            $controles,
        );

        // 5. Renommage MINISTERE → MINISTÈRE
        foreach ($avant as &$la) {
            if (!isset($la['MINISTÈRE']) && isset($la['MINISTERE'])) {
                $la['MINISTÈRE'] = $la['MINISTERE'];
            }
        }
        unset($la);

        // 6. Invest sur bop seulement
        foreach ($bop as &$lb) {
            $lb['_Invest'] = ExecutionRapCalcul::libelleInvest(
                isset($lb['NAT']) ? (string) $lb['NAT'] : null,
                isset($lb['TIT']) ? (string) $lb['TIT'] : null,
                $p12,
                $p11,
            );
            $lb['_source'] = 'BOP';
        }
        unset($lb);
        foreach ($avant as &$la) {
            $la['_Invest'] = '';
            $la['_source'] = 'AVANT_BOP';
        }
        unset($la);

        // 7. Concat
        $tout = array_merge($bop, $avant);

        // 8. Ordonnances hors RAP
        $tout = $this->filtrer(
            $tout,
            static function (array $l) use ($p8): bool {
                $ord = trim((string) ($l['ORDONNANCE'] ?? ''));

                return $ord === '' || !in_array($ord, $p8, true);
            },
            '8',
            'ORDONNANCE_EXCLUE',
            null,
            $ecartees,
            $controles,
        );

        // 9. Ajustements P13
        $ajustements = [];
        foreach ($p13 as $aj) {
            if (!is_array($aj)) {
                continue;
            }
            $ordCible = trim((string) ($aj['ordonnance'] ?? ''));
            $montant = LigneImportUtilitaire::montant($aj['montant'] ?? '0');
            $motif = (string) ($aj['motif'] ?? '');
            if ($ordCible === '' || bccomp($montant, '0', 2) === 0) {
                continue;
            }
            foreach ($tout as &$ligne) {
                if (trim((string) ($ligne['ORDONNANCE'] ?? '')) !== $ordCible) {
                    continue;
                }
                $rapAvant = LigneImportUtilitaire::montant($ligne['RAP'] ?? '0');
                $ligne['RAP'] = bcsub($rapAvant, $montant, 2);
                $ajustements[] = [
                    'ordonnance' => $ordCible,
                    'montant' => $montant,
                    'motif' => $motif,
                    'rap_avant' => $rapAvant,
                    'rap_apres' => $ligne['RAP'],
                ];
                break;
            }
            unset($ligne);
        }

        // 10. Catégories retenues
        $tout = $this->filtrer(
            $tout,
            static function (array $l) use ($p9): bool {
                return in_array(strtoupper(trim((string) ($l['C_CATEG'] ?? ''))), $p9, true);
            },
            '10',
            'CATEGORIE_NON_RETENUE',
            null,
            $ecartees,
            $controles,
        );

        // 11–12. Colonnes calculées + sélection
        $lignesRap = [];
        foreach ($tout as $l) {
            $rap = LigneImportUtilitaire::montant($l['RAP'] ?? '0');
            $echeance = $this->parserDate($l['ECHÉANCE'] ?? $l['ECHEANCE'] ?? null);
            $dEmis = $this->parserDate($l['D_EMIS'] ?? null);
            $dec = ExecutionRapCalcul::decouperRapProduction($rap, $echeance, $dv, $delai);
            $ex = (int) ($l['EX'] ?? 0);
            $tit = isset($l['TIT']) ? (string) $l['TIT'] : null;
            $type = ExecutionRapCalcul::typeTitre($tit);
            // TYPE selon P11 (liste de titres INV)
            $titNorm = trim((string) $tit);
            $type = in_array($titNorm, $p11, true) || in_array(ltrim($titNorm, '0') ?: '0', $p11, true)
                ? 'INV'
                : 'FCT';
            $exerciceLabel = ExecutionRapCalcul::exerciceCrnAnt($ex, $annee);
            $mois = $dEmis?->format('n');

            $ligne43 = [
                'ECHÉANCE' => $echeance?->format('Y-m-d'),
                'STATUT' => $dec['statut'],
                'EXERCICE' => $exerciceLabel,
                'TYPE' => $type,
                'EX' => $ex > 0 ? $ex : null,
                'ORDONNANCE' => $l['ORDONNANCE'] ?? null,
                'N_LIG' => $l['N_LIG'] ?? null,
                'D_EMIS' => $dEmis?->format('Y-m-d'),
                'MIN' => $l['MIN'] ?? null,
                'MINISTÈRE' => $l['MINISTÈRE'] ?? $l['MINISTERE'] ?? null,
                'MIS' => $l['MIS'] ?? null,
                'MISSION' => $l['MISSION'] ?? null,
                'PROG' => $l['PROG'] ?? null,
                'PROGRAMME' => $l['PROGRAMME'] ?? null,
                'ACT' => $l['ACT'] ?? null,
                'TIT' => $tit,
                'TITRE' => $l['TITRE'] ?? null,
                'BOP' => $l['BOP'] ?? null,
                'UO' => $l['UO'] ?? null,
                'LIB_UO' => $l['LIB_UO'] ?? null,
                'PC' => $l['PC'] ?? null,
                'LIB_PC' => $l['LIB_PC'] ?? null,
                'NAT' => $l['NAT'] ?? null,
                'NATURE' => $l['NATURE'] ?? null,
                'MDR' => $l['MDR'] ?? null,
                'MATRIC' => $l['MATRIC'] ?? null,
                'NOM' => $l['NOM'] ?? null,
                'M_BRUT' => LigneImportUtilitaire::montant($l['M_BRUT'] ?? '0'),
                'RAP' => $rap,
                'D_VISA' => $this->formaterDateCellule($l['D_VISA'] ?? null),
                'OBJET' => $l['OBJET'] ?? null,
                'C_BLOCAG' => $l['C_BLOCAG'] ?? null,
                'L_BLOCAG' => $l['L_BLOCAG'] ?? null,
                'C_CATEG' => strtoupper(trim((string) ($l['C_CATEG'] ?? ''))),
                'ORIG' => $l['ORIG'] ?? null,
                'Mois' => $mois,
                'Prog_L' => ExecutionRapCalcul::etiquetteCodeLibelle($l['PROG'] ?? null, $l['PROGRAMME'] ?? null),
                'Mis_L' => ExecutionRapCalcul::etiquetteCodeLibelle($l['MIS'] ?? null, $l['MISSION'] ?? null),
                'Min_L' => ExecutionRapCalcul::etiquetteCodeLibelle($l['MIN'] ?? null, $l['MINISTÈRE'] ?? $l['MINISTERE'] ?? null),
                'Invest' => (string) ($l['_Invest'] ?? ''),
                'Arriérés' => $dec['arrieres'],
                'Instances' => $dec['instances'],
                'time_to_RAP' => $dec['time_to_rap'],
                '_source' => $l['_source'] ?? 'BOP',
            ];

            if (bccomp($rap, '0', 2) < 0) {
                $controles['rap_negatifs'][] = [
                    'ordonnance' => $ligne43['ORDONNANCE'],
                    'rap' => $rap,
                ];
            }
            if ($echeance === null) {
                $controles['echeances_vides'][] = [
                    'ordonnance' => $ligne43['ORDONNANCE'],
                    'rap' => $rap,
                ];
            }

            $lignesRap[] = $ligne43;
        }

        // 13. CDEL RAP > P10
        $lignesCdel = [];
        foreach ($cdel as $c) {
            $rapC = LigneImportUtilitaire::montant($c['RAP'] ?? '0');
            if (bccomp($rapC, LigneImportUtilitaire::montant($p10), 2) !== 1) {
                $ecartees[] = [
                    'etape' => '13',
                    'motif' => 'CDEL_RAP_SEUIL',
                    'source' => 'CDEL',
                    'montant' => $rapC,
                    'ligne' => $c,
                ];
                $this->accumulerEcart($controles, '13', $rapC);
                continue;
            }
            $mDel = LigneImportUtilitaire::montant($c['M_DEL'] ?? '0');
            $mRegl = LigneImportUtilitaire::montant($c['M_REGL'] ?? '0');
            $somme = bcadd($mRegl, $rapC, 2);
            if (bccomp($mDel, $somme, 2) !== 0) {
                $controles['cdel_inegalite'][] = [
                    'n_ad' => $c['N_AD'] ?? null,
                    'm_del' => $mDel,
                    'm_regl' => $mRegl,
                    'rap' => $rapC,
                ];
            }
            $lignesCdel[] = $c;
        }

        // 14. Tri
        usort($lignesRap, static function (array $a, array $b) use ($p15): int {
            foreach ($p15 as $col) {
                $col = (string) $col;
                $va = (string) ($a[$col] ?? '');
                $vb = (string) ($b[$col] ?? '');
                $cmp = strcmp($va, $vb);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }

            return 0;
        });

        // 15. Vues
        $vues = [];
        foreach ($p14 as $vue) {
            if (!is_array($vue)) {
                continue;
            }
            $exLab = strtoupper((string) ($vue['exercice'] ?? ''));
            $cat = strtoupper((string) ($vue['categorie'] ?? ''));
            $cle = $exLab.' '.$cat;
            $vues[$cle] = array_values(array_filter(
                $lignesRap,
                static fn (array $l): bool => ($l['EXERCICE'] ?? '') === $exLab && ($l['C_CATEG'] ?? '') === $cat,
            ));
        }

        $syntheseLignes = [];
        foreach ($lignesRap as $l) {
            $syntheseLignes[] = [
                'source' => strtolower((string) ($l['_source'] ?? 'bop')),
                'c_categ' => $l['C_CATEG'],
                'type' => $l['TYPE'],
                'exercice_label' => $l['EXERCICE'],
                'rap' => $l['RAP'],
            ];
        }
        foreach ($lignesCdel as $c) {
            $aagest = (int) ($c['AAGEST'] ?? 0);
            $syntheseLignes[] = [
                'source' => 'cdel',
                'c_categ' => 'CDEL',
                'type' => 'FCT',
                'exercice_label' => $aagest === $annee ? 'CRN' : 'ANT',
                'rap' => LigneImportUtilitaire::montant($c['RAP'] ?? '0'),
            ];
        }
        $synthese = RapSyntheseBuilder::depuisLignes($syntheseLignes);

        $sumRap = '0.00';
        $sumArr = '0.00';
        $sumInst = '0.00';
        foreach ($lignesRap as $l) {
            $sumRap = bcadd($sumRap, (string) $l['RAP'], 2);
            $sumArr = bcadd($sumArr, (string) $l['Arriérés'], 2);
            $sumInst = bcadd($sumInst, (string) $l['Instances'], 2);
        }
        $sumCdel = '0.00';
        foreach ($lignesCdel as $c) {
            $sumCdel = bcadd($sumCdel, LigneImportUtilitaire::montant($c['RAP'] ?? '0'), 2);
        }

        $nbParFeuille = ['RAP' => \count($lignesRap), 'CDEL' => \count($lignesCdel)];
        foreach ($vues as $nom => $lignes) {
            $nbParFeuille[$nom] = \count($lignes);
        }

        // Nettoyer _source pour export
        foreach ($lignesRap as &$l) {
            unset($l['_source']);
        }
        unset($l);

        return [
            'lignes_rap' => $lignesRap,
            'lignes_cdel' => $lignesCdel,
            'vues' => $vues,
            'ecartees' => $ecartees,
            'controles' => [
                'nb_rap_negatifs' => \count($controles['rap_negatifs']),
                'rap_negatifs' => $controles['rap_negatifs'],
                'nb_echeances_vides' => \count($controles['echeances_vides']),
                'echeances_vides' => $controles['echeances_vides'],
                'nb_cdel_inegalite' => \count($controles['cdel_inegalite']),
                'cdel_inegalite' => $controles['cdel_inegalite'],
                'ecartes_par_etape' => $controles['ecartes_par_etape'],
            ],
            'synthese' => $synthese,
            'ajustements' => $ajustements,
            'totaux' => [
                'nb_rap' => \count($lignesRap),
                'sum_rap' => $sumRap,
                'sum_arrieres' => $sumArr,
                'sum_instances' => $sumInst,
                'nb_cdel' => \count($lignesCdel),
                'sum_cdel' => $sumCdel,
                'total_general' => bcadd($sumRap, $sumCdel, 2),
                'nb_par_feuille' => $nbParFeuille,
                'date_valeur' => $dv->format('Y-m-d'),
                'annee' => $annee,
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>>                                                                 $lignes
     * @param callable(array<string, mixed>): bool                                                       $garder
     * @param list<array<string, mixed>>                                                                 $ecartees
     * @param array{rap_negatifs: list, echeances_vides: list, cdel_inegalite: list, ecartes_par_etape: array} $controles
     *
     * @return list<array<string, mixed>>
     */
    private function filtrer(
        array $lignes,
        callable $garder,
        string $etape,
        string $motif,
        ?string $sourceDefaut,
        array &$ecartees,
        array &$controles,
    ): array {
        $out = [];
        foreach ($lignes as $l) {
            if ($garder($l)) {
                $out[] = $l;
                continue;
            }
            $montant = LigneImportUtilitaire::montant($l['RAP'] ?? '0');
            $ecartees[] = [
                'etape' => $etape,
                'motif' => $motif,
                'source' => $sourceDefaut ?? ($l['_source'] ?? null),
                'montant' => $montant,
                'ordonnance' => $l['ORDONNANCE'] ?? null,
                'ligne' => $l,
            ];
            $this->accumulerEcart($controles, $etape, $montant);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $controles
     */
    private function accumulerEcart(array &$controles, string $etape, string $montant): void
    {
        if (!isset($controles['ecartes_par_etape'][$etape])) {
            $controles['ecartes_par_etape'][$etape] = ['nb' => 0, 'montant' => '0.00'];
        }
        ++$controles['ecartes_par_etape'][$etape]['nb'];
        $controles['ecartes_par_etape'][$etape]['montant'] = bcadd(
            (string) $controles['ecartes_par_etape'][$etape]['montant'],
            $montant,
            2,
        );
    }

    private function parserDate(mixed $v): ?\DateTimeImmutable
    {
        if ($v instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($v)->setTime(0, 0);
        }
        $s = trim((string) $v);
        if ($s === '') {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y', 'Y-m-d H:i:s', 'd/m/Y H:i:s'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $s);
            if ($d instanceof \DateTimeImmutable) {
                return $d->setTime(0, 0);
            }
        }
        try {
            return (new \DateTimeImmutable($s))->setTime(0, 0);
        } catch (\Throwable) {
            return null;
        }
    }

    private function formaterDateCellule(mixed $v): ?string
    {
        $d = $this->parserDate($v);

        return $d?->format('Y-m-d');
    }
}
