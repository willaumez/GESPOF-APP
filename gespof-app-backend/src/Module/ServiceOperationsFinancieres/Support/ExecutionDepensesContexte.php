<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

/**
 * Référentiels et paramètres d'exécution à une date de situation.
 * Chargé via ReferentielLecteur — PARAMETRAGE-EXECUTION-DEPENSES v3 §5–§6.
 *
 * @phpstan-type TitreDef array{titre: string, libelle: string, ordre: int, type_depense: string}
 * @phpstan-type GNatDef array{titre: string, g_nat: int, libelle: string, ordre: int}
 * @phpstan-type MissionDef array{mission: string, prog: string, libelle: string, ordre: int, afficher: bool}
 * @phpstan-type ImputationDef array{
 *   code: string,
 *   role_grille: string,
 *   parametre_jour: string,
 *   mode: string,
 *   min: string,
 *   mission: string,
 *   prog: string,
 *   titre: string,
 *   nat: string,
 *   l_min: string,
 *   l_mis: string,
 *   l_prog: string,
 *   l_nat: string
 * }
 * @phpstan-type BlocDef array{
 *   ligne: string,
 *   bloc: string,
 *   parent: string,
 *   libelle: string,
 *   role: string,
 *   source: string,
 *   codes_ex: list<string>,
 *   codes_ant: list<string>,
 *   codes_ex_compat: list<string>,
 *   titre: string,
 *   code_lf_financement: string,
 *   ordre: int
 * }
 * @phpstan-type NatureRegleDef array{nature: int, regle: string, libelle: string}
 * @phpstan-type CategorieRegleDef array{code: string, libelle: string, valeurs: list<int>, requetes: string}
 * @phpstan-type ColonneDef array{
 *   etat: string,
 *   cle: string,
 *   libelle: string,
 *   ordre: int,
 *   visible_ecran: bool,
 *   visible_export: bool,
 *   largeur: string
 * }
 * @phpstan-type ControleDef array{
 *   code: string,
 *   libelle: string,
 *   niveau: string,
 *   actif: bool,
 *   seuil: ?string,
 *   message: string,
 *   grouper: bool,
 *   lien: ?string
 * }
 */
final class ExecutionDepensesContexte
{
    /**
     * @param array<string, TitreDef>      $titres
     * @param array<string, list<GNatDef>> $grandesNatures
     * @param array<string, MissionDef>    $missions
     * @param list<ImputationDef>          $imputations
     * @param list<BlocDef>                $blocs
     * @param list<NatureRegleDef>         $naturesRegles
     * @param array<string, CategorieRegleDef> $categoriesRegles
     * @param array<string, list<ColonneDef>> $colonnes  code only (v3)
     * @param array<string, ControleDef>   $controles   code only (v3)
     * @param array<string, string>        $parametres
     * @param array<string, array{version: ?int, empreinte: ?string}> $versions
     * @param array<string, array{l_mis?: string, l_prog?: string}> $libellesLf
     */
    public function __construct(
        public readonly array $titres,
        public readonly array $grandesNatures,
        public readonly array $missions,
        public readonly array $imputations,
        public readonly array $blocs,
        public readonly array $naturesRegles,
        public readonly array $categoriesRegles,
        public readonly array $colonnes,
        public readonly array $controles,
        public readonly array $parametres,
        public readonly array $versions,
        public readonly array $libellesLf = [],
        public readonly bool $compatExcel = true,
    ) {
    }

    public function parametre(string $nom, ?string $defaut = null): ?string
    {
        return $this->parametres[$nom] ?? $defaut;
    }

    public function categReglement(): string
    {
        return strtoupper(trim((string) $this->parametre('exec_categ_reglement', 'REG')));
    }

    /** @return 'classeur'|'script' */
    public function titre2Courant(): string
    {
        $v = strtolower(trim((string) $this->parametre('exec_titre2_courant', 'classeur')));

        return $v === 'script' ? 'script' : 'classeur';
    }

    /**
     * Natures conservées titre 2 — source de vérité EXEC_NATURES_REGLES / TITRE2_CONSERVEE.
     *
     * @return list<int>
     */
    public function titre2NaturesConservees(): array
    {
        $out = [];
        foreach ($this->naturesRegles as $nr) {
            if (strtoupper($nr['regle']) !== 'TITRE2_CONSERVEE') {
                continue;
            }
            if ($nr['nature'] > 0) {
                $out[] = $nr['nature'];
            }
        }
        if ($out !== []) {
            return array_values(array_unique($out));
        }
        // Repli historique si référentiel vide
        $raw = (string) $this->parametre('exec_titre2_natures_conservees', '669,663,661103,661107');
        foreach (explode(',', $raw) as $p) {
            $n = (int) preg_replace('/\D+/', '', trim($p));
            if ($n > 0) {
                $out[] = $n;
            }
        }

        return $out;
    }

    public function typeDepense(string|int $titre): string
    {
        $t = ExecutionDotations::normaliserTitre((string) $titre);
        $td = strtoupper(trim((string) ($this->titres[$t]['type_depense'] ?? '')));
        if ($td === 'INV' || $td === 'FCT') {
            return $td;
        }

        return $t === '5' ? 'INV' : 'FCT';
    }

    /**
     * @return list<int>
     */
    public function valeursCategorie(string $code): array
    {
        $c = strtoupper(trim($code));
        if (!isset($this->categoriesRegles[$c])) {
            return self::categoriesReglesDefaut()[$c]['valeurs'] ?? [];
        }

        return $this->categoriesRegles[$c]['valeurs'];
    }

    public function valeurCategorieUnique(string $code, int $defaut = 0): int
    {
        $vals = $this->valeursCategorie($code);

        return $vals[0] ?? $defaut;
    }

    /**
     * Binds Oracle bornés (entiers validés) — aucune concaténation dans le SQL.
     *
     * @return array<string, int|string>
     */
    public function bindsCategoriesSql(): array
    {
        $horsAgc = $this->valeursCategorie('COMPTES_HORS_AGC');
        $mdrHors = $this->valeursCategorie('MDR_HORS_AGC');
        $mats = $this->valeursCategorie('MATRICULES_GENERIQUES');
        $natures = $this->titre2NaturesConservees();
        $floors = [];
        $exactes = [];
        foreach ($natures as $n) {
            if ($n < 1000) {
                $floors[] = $n;
            } else {
                $exactes[] = $n;
            }
        }

        return [
            'agc_plafond' => $this->valeurCategorieUnique('AGC_COMPTE_PLAFOND', 5000),
            'hors_agc_1' => $horsAgc[0] ?? 450,
            'hors_agc_2' => $horsAgc[1] ?? 600,
            'mdr_hors_1' => $mdrHors[0] ?? 900,
            'mdr_hors_2' => $mdrHors[1] ?? 650,
            'xrgv_mdr_tpg_min' => $this->valeurCategorieUnique('XRGV_MDR_TPG_MIN', 700),
            'mdr_delegue' => $this->valeurCategorieUnique('MDR_DELEGUE', 900),
            'mdr_tpg_plafond' => $this->valeurCategorieUnique('MDR_TPG_PLAFOND', 850),
            'mdr_tpg' => $this->valeurCategorieUnique('MDR_TPG', 800),
            'mdr_ent_plafond' => $this->valeurCategorieUnique('MDR_ENT_PLAFOND', 800),
            'mat_gen_1' => $mats[0] ?? 99999,
            'mat_gen_2' => $mats[1] ?? 99740,
            'mat_gen_3' => $mats[2] ?? 99710,
            'mat_prefixe_hors_ent' => $this->valeurCategorieUnique('MATRICULE_PREFIXE_HORS_ENT', 900),
            'titre2_floor_1' => $floors[0] ?? 669,
            'titre2_floor_2' => $floors[1] ?? 663,
            'titre2_nat_1' => $exactes[0] ?? 661103,
            'titre2_nat_2' => $exactes[1] ?? 661107,
            'titre2_mode' => $this->titre2Courant(),
        ];
    }

    public function triMissions(): string
    {
        $v = strtolower(trim((string) $this->parametre('exec_tri_missions', 'texte')));

        return $v === 'numerique' ? 'numerique' : 'texte';
    }

    public function missionsSansActivite(): bool
    {
        return $this->boolParam('exec_missions_sans_activite', false);
    }

    public function taillePage(): int
    {
        return max(1, (int) $this->parametre('exec_taille_page', '50'));
    }

    public function uniteAffichage(): int
    {
        $u = (int) $this->parametre('exec_unite_affichage', '1');

        return $u > 0 ? $u : 1;
    }

    public function libelleTitre(string|int $titre): string
    {
        $t = ExecutionDotations::normaliserTitre((string) $titre);
        if (isset($this->titres[$t])) {
            return $this->titres[$t]['libelle'];
        }

        return '(libellé à paramétrer)';
    }

    /**
     * @return array<string, string> titre => libellé
     */
    public function titresLibelles(): array
    {
        $out = [];
        foreach ($this->titres as $t => $def) {
            $out[(string) $t] = $def['libelle'];
        }

        return $out;
    }

    /**
     * @return array<string, list<int>>
     */
    public function grandesNaturesRef(): array
    {
        $out = [];
        foreach ($this->grandesNatures as $t => $liste) {
            $out[(string) $t] = [];
            foreach ($liste as $gn) {
                if ($gn['g_nat'] > 0) {
                    $out[(string) $t][] = $gn['g_nat'];
                }
            }
        }

        return $out;
    }

    public function libelleGrandeNature(string|int $titre, int $gNat): string
    {
        $t = ExecutionDotations::normaliserTitre((string) $titre);
        foreach ($this->grandesNatures[$t] ?? [] as $gn) {
            if ($gn['g_nat'] === $gNat) {
                $lib = trim($gn['libelle']);
                if ($lib !== '') {
                    return $this->libelleTitre($t).' · '.$lib;
                }
            }
        }
        if ($gNat === 0) {
            return $this->libelleTitre($t).' · 00-';
        }

        return $this->libelleTitre($t).' · (libellé à paramétrer)';
    }

    public function libelleMissionProg(string $mis, string $prog, ?string $lMisLf = null, ?string $lProgLf = null): string
    {
        $cle = ($mis !== '' ? $mis : '?').'|'.($prog !== '' ? $prog : '?');
        if (isset($this->missions[$cle]) && trim($this->missions[$cle]['libelle']) !== '') {
            return $this->missions[$cle]['libelle'];
        }
        $cleMission = ($mis !== '' ? $mis : '?').'|0';
        if ($prog === '0' && isset($this->missions[$cleMission]) && trim($this->missions[$cleMission]['libelle']) !== '') {
            return $this->missions[$cleMission]['libelle'];
        }
        $lfMis = trim((string) ($lMisLf ?? $this->libellesLf[$cle]['l_mis'] ?? ''));
        $lfProg = trim((string) ($lProgLf ?? $this->libellesLf[$cle]['l_prog'] ?? ''));
        if ($lfMis !== '' || $lfProg !== '') {
            return trim($lfMis.($lfMis !== '' && $lfProg !== '' ? ' · ' : '').$lfProg);
        }
        if ($mis !== '' || $prog !== '') {
            return sprintf('%s · %s', $mis !== '' ? $mis : '?', $prog !== '' ? $prog : '?');
        }

        return '(libellé à paramétrer)';
    }

    /**
     * @return list<ColonneDef>
     */
    public function colonnesEtat(string $etat, bool $ecran = true): array
    {
        $liste = $this->colonnes[strtoupper($etat)] ?? [];
        $filtre = array_values(array_filter(
            $liste,
            static fn (array $c): bool => $ecran ? $c['visible_ecran'] : $c['visible_export'],
        ));
        usort($filtre, static fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return $filtre;
    }

    public function metaPourEnveloppe(): array
    {
        return [
            'versions_referentiels' => $this->versions,
            'parametres' => [
                'titre2_courant' => $this->titre2Courant(),
                'exec_categ_reglement' => $this->categReglement(),
                'exec_tri_missions' => $this->triMissions(),
                'exec_taille_page' => $this->taillePage(),
                'exec_unite_affichage' => $this->uniteAffichage(),
                'compat_excel' => $this->compatExcel,
            ],
        ];
    }

    private function boolParam(string $nom, bool $defaut): bool
    {
        $v = $this->parametre($nom);
        if ($v === null) {
            return $defaut;
        }
        $s = mb_strtolower(trim($v));

        return \in_array($s, ['1', 'true', 'vrai', 'oui', 'yes'], true);
    }

    /**
     * Fallback local aligné sur les CSV initiaux (avant reprise / tests unitaires).
     */
    public static function defaut(): self
    {
        $titres = [
            '1' => ['titre' => '1', 'libelle' => 'Charges financières de la dette', 'ordre' => 1, 'type_depense' => 'FCT'],
            '2' => ['titre' => '2', 'libelle' => 'Dépenses de personnel', 'ordre' => 2, 'type_depense' => 'FCT'],
            '3' => ['titre' => '3', 'libelle' => 'Dépenses de biens et services', 'ordre' => 3, 'type_depense' => 'FCT'],
            '4' => ['titre' => '4', 'libelle' => 'Dépenses de transfert', 'ordre' => 4, 'type_depense' => 'FCT'],
            '5' => ['titre' => '5', 'libelle' => 'Dépenses d\'investissement', 'ordre' => 5, 'type_depense' => 'INV'],
            '6' => ['titre' => '6', 'libelle' => 'Autres dépenses', 'ordre' => 6, 'type_depense' => 'FCT'],
        ];
        $gn = [
            '1' => [['titre' => '1', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1], ['titre' => '1', 'g_nat' => 67, 'libelle' => '67', 'ordre' => 2]],
            '2' => [['titre' => '2', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1], ['titre' => '2', 'g_nat' => 66, 'libelle' => '66', 'ordre' => 2]],
            '3' => [
                ['titre' => '3', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1],
                ['titre' => '3', 'g_nat' => 60, 'libelle' => '60', 'ordre' => 2],
                ['titre' => '3', 'g_nat' => 61, 'libelle' => '61', 'ordre' => 3],
                ['titre' => '3', 'g_nat' => 66, 'libelle' => '66', 'ordre' => 4],
            ],
            '4' => [
                ['titre' => '4', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1],
                ['titre' => '4', 'g_nat' => 63, 'libelle' => '63', 'ordre' => 2],
                ['titre' => '4', 'g_nat' => 64, 'libelle' => '64', 'ordre' => 3],
            ],
            '5' => [
                ['titre' => '5', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1],
                ['titre' => '5', 'g_nat' => 20, 'libelle' => '20', 'ordre' => 2],
                ['titre' => '5', 'g_nat' => 21, 'libelle' => '21', 'ordre' => 3],
                ['titre' => '5', 'g_nat' => 22, 'libelle' => '22', 'ordre' => 4],
                ['titre' => '5', 'g_nat' => 23, 'libelle' => '23', 'ordre' => 5],
                ['titre' => '5', 'g_nat' => 24, 'libelle' => '24', 'ordre' => 6],
                ['titre' => '5', 'g_nat' => 26, 'libelle' => '26', 'ordre' => 7],
            ],
            '6' => [
                ['titre' => '6', 'g_nat' => 0, 'libelle' => '00-', 'ordre' => 1],
                ['titre' => '6', 'g_nat' => 65, 'libelle' => '65', 'ordre' => 2],
            ],
        ];
        $imputations = [
            [
                'code' => 'INTERETS',
                'role_grille' => 'INTERETS',
                'parametre_jour' => 'jour_fictif_interets',
                'mode' => 'FIXE',
                'min' => '53',
                'mission' => '35',
                'prog' => '556',
                'titre' => '1',
                'nat' => '671111',
                'l_min' => '',
                'l_mis' => '',
                'l_prog' => '',
                'l_nat' => '',
            ],
            [
                'code' => 'PENSIONS',
                'role_grille' => 'PENSIONS',
                'parametre_jour' => 'jour_fictif_pensions',
                'mode' => 'FIXE',
                'min' => '51',
                'mission' => '60',
                'prog' => '703',
                'titre' => '4',
                'nat' => '645601',
                'l_min' => '',
                'l_mis' => '',
                'l_prog' => '',
                'l_nat' => '',
            ],
            [
                'code' => 'SOLDE',
                'role_grille' => 'SOLDE',
                'parametre_jour' => 'jour_fictif_solde',
                'mode' => 'PRORATA_LF',
                'min' => '',
                'mission' => '',
                'prog' => '',
                'titre' => '2',
                'nat' => '661801',
                'l_min' => '',
                'l_mis' => '',
                'l_prog' => '',
                'l_nat' => '',
            ],
        ];
        $blocs = [
            self::blocLigne('AVANCES', 'Avances au budget', '', 'Avances au budget', 'TOTAL', 'AVANCES', [], [], [], '', '', 10),
            self::blocLigne('CDEL', 'Crédits délégués', '', 'Crédits délégués', 'TOTAL', 'CDEL', ['AI'], ['AI'], [], '', '', 20),
            self::blocLigne('AGC', 'Agences comptables', '', 'Agences comptables', 'TOTAL', 'SROT', ['AJ'], ['L'], ['AJ', 'L'], '', '', 30),
            self::blocLigne('AJUST', 'Ajustements budgétaires', '', 'Ajustements budgétaires', 'TOTAL', 'AJUSTEMENT', ['AK1', 'AK2', 'I3'], [], [], '', '', 40),
            self::blocLigne('TRES_AZ', 'Amortissement dette extérieure', 'TRES', 'Capital extérieur', 'DETAIL', 'SROT', ['AZ'], [], [], '', '', 111),
            self::blocLigne('TRES_AAD', 'Amortissement dette extérieure', 'TRES', 'DTS', 'DETAIL', 'SROT', ['AAD'], [], [], '', '', 112),
            self::blocLigne('TRES_AAA', 'Amortissement prêts bancaires', 'TRES', 'Capital intérieur', 'DETAIL', 'SROT', ['AAA'], [], [], '', '', 121),
            self::blocLigne('TRES_AM', 'Fonds', 'TRES', 'Sport', 'DETAIL', 'SROT', ['AM'], [], [], '', '', 131),
            self::blocLigne('TRES_AO2', 'Fonds', 'TRES', 'Riposte', 'DETAIL', 'SROT', ['AO2'], [], [], '', '', 132),
            self::blocLigne('TRES_AO3', 'Fonds', 'TRES', 'Solidarité', 'DETAIL', 'SROT', ['AO3'], [], [], '', '', 133),
            self::blocLigne('TRES_AV', 'Fonds', 'TRES', 'Fonds divers', 'DETAIL', 'SROT', ['AV'], [], [], '', '', 134),
            self::blocLigne('TRES_AW', 'Fonds', 'TRES', 'FER', 'DETAIL', 'SROT', ['AW'], [], [], '', '', 135),
            self::blocLigne('TRES_AL', 'Correspondants', 'TRES', 'Assurance maladie', 'DETAIL', 'SROT', ['AL'], [], [], '', '', 141),
            self::blocLigne('TRES_AN', 'Correspondants', 'TRES', 'CNSS', 'DETAIL', 'SROT', ['AN'], [], [], '', '', 142),
            self::blocLigne('TRES_AO', 'Correspondants', 'TRES', 'Autres', 'DETAIL', 'SROT', ['AO'], [], [], '', '', 143),
            self::blocLigne('TRES_AX', 'Correspondants', 'TRES', 'Collectivités', 'DETAIL', 'SROT', ['AX'], [], [], '', '', 144),
            self::blocLigne('TRES_AY', 'Correspondants', 'TRES', 'Autres op. de trésorerie', 'DETAIL', 'SROT', ['AY'], [], [], '', '', 145),
            self::blocLigne('TRES_AO1', 'Autres charges de trésorerie', 'TRES', 'Club de Libreville', 'DETAIL', 'SROT', ['AO1'], [], [], '', '', 151),
            self::blocLigne('TRES_AP', 'Autres charges de trésorerie', 'TRES', 'Cautions', 'DETAIL', 'SROT', ['AP'], [], [], '', '', 152),
            self::blocLigne('TRES_AQ', 'Autres charges de trésorerie', 'TRES', 'Consignations', 'DETAIL', 'SROT', ['AQ'], [], [], '', '', 153),
            self::blocLigne('TRES_AR', 'Autres charges de trésorerie', 'TRES', 'Excédents', 'DETAIL', 'SROT', ['AR'], [], [], '', '', 154),
            self::blocLigne('TRES_I3', 'Autres charges de trésorerie', 'TRES', 'Virements divers', 'DETAIL', 'SROT', ['I3'], [], [], '', '', 155),
            self::blocLigne('TRES_AS', 'Autres charges de trésorerie', 'TRES', 'Bonus', 'DETAIL', 'SROT', ['AS'], [], [], '', '', 156),
            self::blocLigne('TRES_AT', 'Autres charges de trésorerie', 'TRES', 'Primes', 'DETAIL', 'SROT', ['AT'], [], [], '', '', 157),
            self::blocLigne('TRES_AU', 'Autres charges de trésorerie', 'TRES', 'Fonds d\'équipement', 'DETAIL', 'SROT', ['AU'], [], [], '', '', 158),
            self::blocLigne('TRES_AAB', 'Autres charges de trésorerie', 'TRES', 'BTA', 'DETAIL', 'SROT', ['AAB'], [], [], '', '', 159),
            self::blocLigne('TRES_AAC', 'Autres charges de trésorerie', 'TRES', 'Facilités', 'DETAIL', 'SROT', ['AAC'], [], [], '', '', 160),
        ];
        $naturesRegles = [
            ['nature' => 669, 'regle' => 'TITRE2_CONSERVEE', 'libelle' => 'Tranche 669'],
            ['nature' => 663, 'regle' => 'TITRE2_CONSERVEE', 'libelle' => 'Tranche 663'],
            ['nature' => 661103, 'regle' => 'TITRE2_CONSERVEE', 'libelle' => 'Nature 661103'],
            ['nature' => 661107, 'regle' => 'TITRE2_CONSERVEE', 'libelle' => 'Nature 661107'],
        ];
        $categoriesRegles = self::categoriesReglesDefaut();
        $clesEtat = ['libelle', 'dotation', 'ordonne', 'pct_ord', 'regl_ex', 'pct_regl_ex', 'restes_ex', 'instances_ant', 'regl_ant', 'pct_regl_ant', 'restes_ant', 'total_reglements'];
        $libCols = [
            'libelle' => 'Libellé',
            'dotation' => 'Dotation',
            'ordonne' => 'Ordonnancé',
            'pct_ord' => '% Ord',
            'regl_ex' => 'Règl. sur Ex.',
            'pct_regl_ex' => '% Règ. Ex',
            'restes_ex' => 'Restes sur Ex.',
            'instances_ant' => 'Instances / Ant.',
            'regl_ant' => 'Règl. / Ant.',
            'pct_regl_ant' => '% Règ. Ant',
            'restes_ant' => 'Restes / Ant.',
            'total_reglements' => 'Total règlements',
        ];
        $colonnes = [];
        foreach (['TITRES_NATURES', 'TITRES', 'MISSIONS'] as $etat) {
            $ordre = 10;
            foreach ($clesEtat as $cle) {
                $colonnes[$etat][] = [
                    'etat' => $etat,
                    'cle' => $cle,
                    'libelle' => $libCols[$cle],
                    'ordre' => $ordre,
                    'visible_ecran' => true,
                    'visible_export' => true,
                    'largeur' => '',
                ];
                $ordre += 10;
            }
        }
        $colonnes['HORS_ORDOS'] = [
            ['etat' => 'HORS_ORDOS', 'cle' => 'ordonnance', 'libelle' => 'Ordonnance', 'ordre' => 10, 'visible_ecran' => true, 'visible_export' => true, 'largeur' => ''],
            ['etat' => 'HORS_ORDOS', 'cle' => 'date', 'libelle' => 'Date', 'ordre' => 20, 'visible_ecran' => true, 'visible_export' => true, 'largeur' => '100'],
            ['etat' => 'HORS_ORDOS', 'cle' => 'beneficiaire', 'libelle' => 'Bénéficiaire', 'ordre' => 30, 'visible_ecran' => true, 'visible_export' => true, 'largeur' => ''],
            ['etat' => 'HORS_ORDOS', 'cle' => 'titre', 'libelle' => 'Titre', 'ordre' => 40, 'visible_ecran' => true, 'visible_export' => true, 'largeur' => '60'],
            ['etat' => 'HORS_ORDOS', 'cle' => 'montant', 'libelle' => 'Montant', 'ordre' => 50, 'visible_ecran' => true, 'visible_export' => true, 'largeur' => ''],
        ];
        $controles = [];
        foreach (
            [
                ['SRC_XRGV', 'Source règlements', 'BLOQUANT', '{source} manquante pour {exercice}', false, '/sof/imports/extractions'],
                ['SRC_XLOP', 'Source ordonnances', 'BLOQUANT', '{source} manquante pour {exercice}', false, '/sof/imports/extractions'],
                ['SRC_LF', 'Loi de finances', 'BLOQUANT', '{source} manquante pour {exercice}', false, '/sof/parametrage/loi-finances'],
                ['SRC_RAP_ANT', 'RAP antérieurs', 'BLOQUANT', '{source} manquante pour {exercice}', false, '/sof/parametrage/rap-anterieurs'],
                ['SRC_MANUEL', 'Dépenses manuelles', 'BLOQUANT', 'Dépenses manuelles absentes : {mois}', false, null],
                ['ECART_SROT', 'Écart SROT', 'BLOQUANT', 'Écart avec la SROT : {ecart} ({rubriques})', false, null],
                ['HORS_LF', 'Couple hors LF', 'AVERTISSEMENT', 'Mission {mission}, programme {prog} hors LF : {montant}', true, null],
                ['IMPUTATION_HORS_LF', 'Imputation hors LF', 'AVERTISSEMENT', 'Imputation manuelle {code} sur un couple absent de la LF', false, null],
                ['RESTE_NEGATIF', 'Reste négatif', 'AVERTISSEMENT', '{ligne} : {colonne} = {montant}', true, null],
                ['LIBELLE_MANQUANT', 'Libellé manquant', 'AVERTISSEMENT', 'Libellé à paramétrer : {code}', true, null],
                ['TITRE_INCONNU', 'Titre inconnu', 'BLOQUANT', 'Titre {titre} absent du référentiel : {montant}', true, null],
                ['HORS_ORDOS_RAP', 'Hors ordonnances', 'INFO', '{nb} règlements hors ordonnances : {montant} ({part} %)', false, null],
                ['DOUBLONS_RETIRES', 'Doublons retirés', 'INFO', '{nb} doublons retirés : {montant}', false, null],
                ['NAT_VIDE', 'Nature vide', 'INFO', '{nb} lignes sans nature (NAT = 0) : {montant}', true, null],
            ] as $c
        ) {
            $controles[$c[0]] = [
                'code' => $c[0],
                'libelle' => $c[1],
                'niveau' => $c[2],
                'actif' => true,
                'seuil' => $c[0] === 'ECART_SROT' || $c[0] === 'RESTE_NEGATIF' ? '1' : null,
                'message' => $c[3],
                'grouper' => $c[4],
                'lien' => $c[5],
            ];
        }

        return new self(
            $titres,
            $gn,
            [],
            $imputations,
            $blocs,
            $naturesRegles,
            $categoriesRegles,
            $colonnes,
            $controles,
            [
                'exec_categ_reglement' => 'REG',
                'exec_titre2_courant' => 'classeur',
                'exec_tri_missions' => 'texte',
                'exec_missions_sans_activite' => 'false',
                'exec_taille_page' => '50',
                'exec_unite_affichage' => '1',
                'jour_fictif_interets' => '15',
                'jour_fictif_solde' => '25',
                'jour_fictif_pensions' => '28',
                'compat_excel' => 'true',
            ],
            [],
            [],
            true,
        );
    }

    /**
     * @return array<string, CategorieRegleDef>
     */
    public static function categoriesReglesDefaut(): array
    {
        $defs = [
            ['AGC_COMPTE_PLAFOND', 'Agence : compte inférieur à', [5000], 'XRGV,XLOP,XRAV'],
            ['COMPTES_HORS_AGC', 'Comptes exclus des agences', [450, 600], 'XRGV,XLOP,XRAV'],
            ['MDR_HORS_AGC', 'MDR exclus des agences', [900, 650], 'XRGV,XLOP,XRAV'],
            ['XRGV_MDR_TPG_MIN', 'XRGV : TPG à partir du MDR', [700], 'XRGV'],
            ['MDR_DELEGUE', 'MDR des crédits délégués', [900], 'XLOP'],
            ['MDR_TPG_PLAFOND', 'TPG : MDR inférieur à', [850], 'XLOP,XRAV'],
            ['MDR_TPG', 'MDR toujours TPG', [800], 'XLOP,XRAV'],
            ['MDR_ENT_PLAFOND', 'Entreprise : MDR inférieur à', [800], 'XLOP,XRAV'],
            ['MATRICULES_GENERIQUES', 'Matricules génériques', [99999, 99740, 99710], 'XLOP,XRAV'],
            ['MATRICULE_PREFIXE_HORS_ENT', 'Préfixe de matricule hors entreprise', [900], 'XLOP,XRAV'],
        ];
        $out = [];
        foreach ($defs as $d) {
            $out[$d[0]] = [
                'code' => $d[0],
                'libelle' => $d[1],
                'valeurs' => $d[2],
                'requetes' => $d[3],
            ];
        }

        return $out;
    }

    /**
     * @param list<string> $codesEx
     * @param list<string> $codesAnt
     * @param list<string> $codesCompat
     *
     * @return BlocDef
     */
    private static function blocLigne(
        string $ligne,
        string $bloc,
        string $parent,
        string $libelle,
        string $role,
        string $source,
        array $codesEx,
        array $codesAnt,
        array $codesCompat,
        string $titre,
        string $codeLf,
        int $ordre,
    ): array {
        return [
            'ligne' => $ligne,
            'bloc' => $bloc,
            'parent' => $parent,
            'libelle' => $libelle,
            'role' => $role,
            'source' => $source,
            'codes_ex' => $codesEx,
            'codes_ant' => $codesAnt,
            'codes_ex_compat' => $codesCompat,
            'titre' => $titre,
            'code_lf_financement' => $codeLf,
            'ordre' => $ordre,
        ];
    }
}
