<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;

/**
 * Registre déclaratif des presets d'extraction / dépôt par catégorie métier.
 */
final class ExtractionRegistry
{
    /** @var list<ExtractionDefinition>|null */
    private ?array $definitions = null;

    public function __construct(
        private readonly ?ComptesExtractionProvider $comptesExtractionProvider = null,
    ) {
    }

    /**
     * @return list<ExtractionDefinition>
     */
    public function toutes(): array
    {
        return $this->definitions ??= $this->construire();
    }

    public function trouver(string $code): ?ExtractionDefinition
    {
        foreach ($this->toutes() as $def) {
            if ($def->code === $code) {
                return $def;
            }
        }

        return null;
    }

    /**
     * Arbre catégorie → groupes (ordre d'affichage).
     *
     * @return list<array{id: string, libelle: string, slug: string, groupes: list<array{id: string, libelle: string, ordre: int}>}>
     */
    public function categories(): array
    {
        $groupes = [
            CategorieExtraction::RECETTES->value => [
                ['id' => 'douanes', 'libelle' => 'Douanes', 'ordre' => 1],
                ['id' => 'petrole', 'libelle' => 'Pétrole', 'ordre' => 2],
                ['id' => 'fiscales-dgi', 'libelle' => 'Fiscales (DGI)', 'ordre' => 3],
                ['id' => 'tva', 'libelle' => 'TVA', 'ordre' => 4],
            ],
            CategorieExtraction::DEPENSES->value => [
                ['id' => 'reglements-ordonnances', 'libelle' => 'Règlements sur ordonnances', 'ordre' => 1],
                ['id' => 'credits-delegues', 'libelle' => 'Crédits délégués', 'ordre' => 2],
                ['id' => 'avances', 'libelle' => 'Avances au budget', 'ordre' => 3],
                ['id' => 'solde-pensions', 'libelle' => 'Solde et pensions', 'ordre' => 4],
                ['id' => 'rap-ordonnances', 'libelle' => 'Exécution budgétaire : RAP et ordonnances', 'ordre' => 5],
            ],
            CategorieExtraction::AUTRES->value => [
                ['id' => 'dette-financement', 'libelle' => 'Dette et financement', 'ordre' => 1],
                ['id' => 'correspondants', 'libelle' => 'Correspondants', 'ordre' => 2],
                ['id' => 'tresorerie-compta', 'libelle' => 'Trésorerie et comptabilité', 'ordre' => 3],
            ],
        ];

        $out = [];
        foreach (CategorieExtraction::cases() as $cat) {
            $out[] = [
                'id' => $cat->value,
                'libelle' => $cat->libelle(),
                'slug' => $cat->slug(),
                'groupes' => $groupes[$cat->value] ?? [],
            ];
        }

        return $out;
    }

    /**
     * @deprecated Utiliser categories().
     *
     * @return list<array{id: string, libelle: string}>
     */
    public function familles(): array
    {
        return array_map(
            static fn (array $c): array => ['id' => $c['id'], 'libelle' => $c['libelle']],
            $this->categories(),
        );
    }

    /**
     * Ordre d'extraction Oracle (hors FICHIER / indisponibles).
     *
     * @return list<string>
     */
    public function ordreExtraction(?CategorieExtraction $categorie = null): array
    {
        $codes = [];
        foreach ($this->toutes() as $def) {
            if ($categorie !== null && $def->categorie !== $categorie) {
                continue;
            }
            if ($def->source === SourceExtraction::FICHIER) {
                continue;
            }
            if (!$def->disponible || $def->depotExcelUniquement) {
                continue;
            }
            $codes[] = $def->code;
        }

        return $codes;
    }

    /**
     * @deprecated Utiliser ordreExtraction().
     *
     * @return list<string>
     */
    public function ordreExtraireTout(): array
    {
        return $this->ordreExtraction(null);
    }

    /**
     * @return list<ExtractionDefinition>
     */
    private function construire(): array
    {
        $petroleCouples = $this->couplesPetrolePourRegistry();
        $nbPetrole = count($petroleCouples);
        $aujourdhui = new \DateTimeImmutable();
        $comptesTva = $this->motifsFamille(FamilleCompteExtraction::TVA, $aujourdhui, ['4781-31']);
        $naturesTva = $this->comptesExtractionProvider?->naturesTva() ?? [81];
        $comptesFiscales = $this->motifsFamille(
            FamilleCompteExtraction::RECETTES_FISCALES,
            $aujourdhui,
            [],
        );
        $comptesCdel = $this->motifsFamille(FamilleCompteExtraction::CREDITS_DELEGUES, $aujourdhui, ['4742-%']);
        $compteAvanceEtat = $this->motifParType(FamilleCompteExtraction::AVANCES, 'ETAT', $aujourdhui, '4701-5%');
        $compteAvancePoste = $this->motifParType(FamilleCompteExtraction::AVANCES, 'POSTE', $aujourdhui, '4706-1%');
        $comptesMvm = $this->motifsFamille(
            FamilleCompteExtraction::MOUVEMENTS_FONDS,
            $aujourdhui,
            ['181%', '581%', '582%', '583%', '584%', '512%'],
        );

        return [
            // —— RECETTES · Douanes ——
            new ExtractionDefinition(
                code: 'ig-douanes',
                libelle: 'Recettes douanières (30 comptes)',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'douanes',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'model-automatise-recettes-douanieres.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Douanières', 'route' => '/sof/recettes/douanieres/mois'],
                refManuel: 'SROT p. 24-25',
                typesOperation: ['X', 'S'],
                sourceLot: 'ig-douanes',
            ),
            new ExtractionDefinition(
                code: 'ig-rusid',
                libelle: 'RUSID (4663-218)',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'douanes',
                ecran: 'MCPT',
                format: 'F8',
                sqlFile: 'model-automatise-recettes-douanieres.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Douanières', 'route' => '/sof/recettes/douanieres/mois'],
                refManuel: 'SROT p. 25',
                comptes: ['4663-218'],
                sourceLot: 'ig-douanes',
            ),

            // —— RECETTES · Pétrole ——
            new ExtractionDefinition(
                code: 'ig-beac',
                libelle: 'Récapitulatif des recettes BEAC',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'petrole',
                ecran: 'REC_BEAC',
                format: 'F7',
                sqlFile: 'model-automatise-recettes-petroliere-op-beac.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Pétrolières › BEAC', 'route' => '/sof/recettes/petrolieres/beac'],
                refManuel: 'SROT p. 26',
                sourceLot: 'ig-petrole',
            ),
            new ExtractionDefinition(
                code: 'ig-petrole-1812-201',
                libelle: 'Transferts pétroliers (1812-201)',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'petrole',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'model-automatise-recettes-petroliere-1812-201.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Pétrolières › Transferts', 'route' => '/sof/recettes/petrolieres/transferts'],
                refManuel: 'SROT p. 26',
                comptes: ['1812-201'],
                sourceLot: 'ig-petrole',
            ),
            new ExtractionDefinition(
                code: 'ig-petrole-comptes',
                libelle: sprintf(
                    'Recettes pétrolières par compte (%d couple%s)',
                    $nbPetrole,
                    $nbPetrole > 1 ? 's' : '',
                ),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'petrole',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'model-automatise-recettes-petroliere-etat-par-compte.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Pétrolières › Consolidation', 'route' => '/sof/recettes/petrolieres/consolidation'],
                refManuel: 'SROT p. 27',
                couplesCompteNature: $petroleCouples,
                sourceLot: 'ig-petrole',
            ),

            // —— RECETTES · Fiscales (DGI) ——
            new ExtractionDefinition(
                code: 'dgi-rapprochement',
                libelle: 'État de rapprochement DGCPT ↔ DGI par mode',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'fiscales-dgi',
                ecran: '—',
                format: 'DGI-MODE',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Fiscales › Rapprochement DGI', 'route' => '/sof/recettes/fiscales/rapprochement'],
                pageDepot: '/sof/imports/extractions?preset=dgi-rapprochement',
                disponible: true,
                depotExcelUniquement: true,
                motifIndisponible: 'Pas de requête Oracle.',
                sourceLot: 'dgi',
                oracleDisponible: false,
            ),
            new ExtractionDefinition(
                code: 'ig-recettes-fiscales',
                libelle: sprintf('Recettes fiscales (%d comptes du référentiel)', count($comptesFiscales)),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'fiscales-dgi',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'recettes-fiscales-1812-4781-4783-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Recettes › Fiscales › Traitement du mois', 'route' => '/sof/recettes/fiscales/traitement'],
                pageDepot: '/sof/imports/extractions?preset=ig-recettes-fiscales',
                comptes: $comptesFiscales,
                typesOperation: ['X', 'S'],
                disponible: true,
                motifIndisponible: '',
                sourceLot: 'ig-fiscal',
                oracleDisponible: true,
                requeteAVerifier: true,
            ),

            // —— RECETTES · TVA ——
            new ExtractionDefinition(
                code: 'ig-tva',
                libelle: sprintf(
                    'Règlements TVA IG (%s, nature %s)',
                    implode(', ', $comptesTva),
                    implode('/', array_map(static fn ($n) => (string) $n, $naturesTva)),
                ),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'tva',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'ig-operations-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Recettes › TVA › Traitement du mois', 'route' => '/sof/recettes/tva/traitement'],
                refManuel: 'SROT p. 13',
                comptes: $comptesTva,
                natures: $naturesTva,
                sourceLot: 'ig-tva',
            ),
            new ExtractionDefinition(
                code: 'dc-xrgm-tva',
                libelle: 'Règlements des mandats TVA',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'tva',
                ecran: 'XRGM',
                format: 'F4',
                sqlFile: 'depenses-remboursements-tva-exercice.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Recettes › TVA › Remboursements', 'route' => '/sof/recettes/tva/remboursements'],
                refManuel: 'SROT p. 10-11',
                sourceLot: 'dc-tva',
            ),
            new ExtractionDefinition(
                code: 'dc-xram-tva',
                libelle: 'RAP sur mandats TVA',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::RECETTES,
                groupe: 'tva',
                ecran: 'XRAM',
                format: 'F5',
                sqlFile: 'depenses-reste-a-payer-4781-31.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Recettes › TVA › RAP', 'route' => '/sof/recettes/tva/tofe?onglet=rap'],
                refManuel: 'SROT p. 9-10',
                sourceLot: 'dc-rap-tva',
            ),

            // —— DEPENSES · Règlements sur ordonnances ——
            new ExtractionDefinition(
                code: 'dc-xrgv',
                libelle: 'Règlements sur ordonnances (mode BOP)',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'reglements-ordonnances',
                ecran: 'XRGV',
                format: 'F2',
                sqlFile: 'depenses-reglements-ordonnances-xrgv.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Dépenses › Règlements sur ordonnances', 'route' => '/sof/depenses/reglements'],
                refManuel: 'SROT p. 8-9',
                sourceLot: 'dc-regl',
                oracleDisponible: true,
                requeteAVerifier: true,
            ),

            // —— DEPENSES · Crédits délégués ——
            new ExtractionDefinition(
                code: 'ig-cdel-4742',
                libelle: sprintf('Paiements des crédits délégués (%s)', implode(', ', $comptesCdel)),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'credits-delegues',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'ig-operations-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Dépenses › Crédits délégués', 'route' => '/sof/depenses/credits-delegues'],
                refManuel: 'SROT p. 11-12',
                comptes: $comptesCdel,
                sourceLot: 'ig-cdel',
            ),
            new ExtractionDefinition(
                code: 'dc-cdel',
                libelle: 'Situation des crédits délégués',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'credits-delegues',
                ecran: 'CDEL',
                format: 'F6',
                sqlFile: 'dc-situation-credits-delegues-cdel.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Dépenses › Crédits délégués', 'route' => '/sof/depenses/credits-delegues'],
                pageDepot: '/sof/imports/extractions?preset=dc-cdel',
                disponible: true,
                motifIndisponible: 'Requête à vérifier.',
                sourceLot: 'dc-cdel',
                oracleDisponible: true,
                requeteAVerifier: true,
            ),

            // —— DEPENSES · Avances ——
            new ExtractionDefinition(
                code: 'ig-avances-etat',
                libelle: sprintf('Avances au budget de l\'État (%s)', rtrim($compteAvanceEtat, '%')),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'avances',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'ig-operations-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Dépenses › Avances au budget', 'route' => '/sof/depenses/avances'],
                refManuel: 'SROT p. 13-14',
                comptes: [$compteAvanceEtat],
                sourceLot: 'ig-avances-4701',
            ),
            new ExtractionDefinition(
                code: 'ig-avances-postes',
                libelle: sprintf('Avances au budget des postes comptables (%s)', rtrim($compteAvancePoste, '%')),
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'avances',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'ig-operations-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Dépenses › Avances au budget', 'route' => '/sof/depenses/avances'],
                refManuel: 'SROT p. 14',
                comptes: [$compteAvancePoste],
                sourceLot: 'ig-avances-4706',
            ),

            // —— DEPENSES · Solde et pensions ——
            new ExtractionDefinition(
                code: 'ig-rcdd',
                libelle: 'Déversements solde et pension (RCDD)',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'solde-pensions',
                ecran: 'RCDD',
                format: 'F9',
                sqlFile: 'depenses-etats-liquidation.sql',
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Solde, MONP et pensions', 'route' => '/sof/depenses/manuelles/personnel'],
                pageDepot: '/sof/imports/extractions?preset=ig-rcdd',
                refManuel: 'SROT p. 6-7',
                disponible: true,
                depotExcelUniquement: false,
                motifIndisponible: '',
                sourceLot: 'ig-deversements',
                oracleDisponible: true,
            ),
            new ExtractionDefinition(
                code: 'liquidatifs',
                libelle: 'États liquidatifs (solde, MONP, pension)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'solde-pensions',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Solde, MONP et pensions', 'route' => '/sof/depenses/manuelles/personnel'],
                pageDepot: '/sof/imports/services/liquidatifs',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-liquidatifs',
            ),
            new ExtractionDefinition(
                code: 'fiches-comptes',
                libelle: 'Fiches de comptes (CAS Pensions, CNAMGS)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'solde-pensions',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Recettes › Retenues pension et CNAMGS', 'route' => '/sof/recettes/retenues'],
                pageDepot: '/sof/imports/services/fiches-comptes',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-fiches-comptes',
            ),

            // —— DEPENSES · RAP et ordonnances ——
            new ExtractionDefinition(
                code: 'dc-xrav',
                libelle: 'RAP sur ordonnances (mode BOP)',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'rap-ordonnances',
                ecran: 'XRAV',
                format: 'F14-BOP',
                sqlFile: 'dc-rap-mode-bop-xrav.sql',
                // Dates = plage topbar (émission début/fin + date de situation).
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Exécution › Situation des RAP', 'route' => '/sof/execution/rap'],
                pageDepot: '/sof/imports/extractions?preset=dc-xrav',
                disponible: true,
                motifIndisponible: 'Requête à vérifier.',
                sourceLot: 'dc-rap-bop',
                oracleDisponible: true,
                requeteAVerifier: true,
            ),
            new ExtractionDefinition(
                code: 'dc-rap-avant-bop',
                libelle: 'RAP avant BOP',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'rap-ordonnances',
                ecran: '—',
                format: 'F14-AVANT',
                sqlFile: null,
                periode: PeriodeParDefaut::AUCUNE,
                alimente: ['libelle' => 'Exécution › Situation des RAP', 'route' => '/sof/execution/rap'],
                pageDepot: '/sof/imports/extractions?preset=dc-rap-avant-bop',
                disponible: true,
                depotExcelUniquement: true,
                oracleDisponible: false,
                sourceLot: 'dc-rap-avant-bop',
            ),
            new ExtractionDefinition(
                code: 'dc-xlop',
                libelle: 'Ordonnances visées',
                source: SourceExtraction::DC,
                categorie: CategorieExtraction::DEPENSES,
                groupe: 'rap-ordonnances',
                ecran: 'XLOP',
                format: 'F3',
                sqlFile: 'dc-ordonnances-visees-xlop.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Exécution › Par titres', 'route' => '/sof/execution/depenses/titres'],
                pageDepot: '/sof/imports/extractions?preset=dc-xlop',
                disponible: true,
                motifIndisponible: 'Requête à vérifier.',
                sourceLot: 'dc-ordos',
                oracleDisponible: true,
                requeteAVerifier: true,
            ),

            // —— AUTRES · Dette et financement ——
            new ExtractionDefinition(
                code: 'dette-tdp',
                libelle: 'Exécution de la dette (TDP)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'dette-financement',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Dette publique', 'route' => '/sof/depenses/manuelles/dette'],
                pageDepot: '/sof/imports/services/dette',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-dette',
            ),
            new ExtractionDefinition(
                code: 'titres-smc',
                libelle: 'Émissions BTA / OTA (SMC)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'dette-financement',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › BTA / OTA', 'route' => '/sof/depenses/manuelles/titres'],
                pageDepot: '/sof/imports/services/titres',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-titres',
            ),
            new ExtractionDefinition(
                code: 'facilites-scr',
                libelle: 'Facilités : principal, tirages et remboursements (SCR)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'dette-financement',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Facilités', 'route' => '/sof/depenses/manuelles/facilites'],
                pageDepot: '/sof/imports/services/facilites',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'facilites-scr',
            ),
            new ExtractionDefinition(
                code: 'agios-scr',
                libelle: 'Agios et autres frais bancaires (SCR)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'dette-financement',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Agios', 'route' => '/sof/depenses/manuelles/agios'],
                pageDepot: '/sof/imports/services/facilites',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'agios-scr',
            ),
            new ExtractionDefinition(
                code: 'covid',
                libelle: 'Fonds COVID-19',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'dette-financement',
                ecran: '—',
                format: 'F12',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Dépenses › Fonds COVID-19', 'route' => '/sof/depenses/manuelles/covid'],
                pageDepot: '/sof/imports/services/covid',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-covid',
            ),

            // —— AUTRES · Correspondants ——
            new ExtractionDefinition(
                code: 'correspondants',
                libelle: 'Correspondants, recettes et dépenses (DSI)',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'correspondants',
                ecran: '—',
                format: 'F10',
                sqlFile: null,
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'Recettes › Correspondants', 'route' => '/sof/recettes/correspondants'],
                pageDepot: '/sof/imports/services/correspondants',
                disponible: true,
                depotExcelUniquement: true,
                sourceLot: 'srv-correspondants',
            ),

            // —— AUTRES · Trésorerie et comptabilité ——
            new ExtractionDefinition(
                code: 'ig-mvm-fe',
                libelle: 'Mouvements de fonds et effets',
                source: SourceExtraction::IG,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'tresorerie-compta',
                ecran: 'VIDR',
                format: 'F1',
                sqlFile: 'mouvements-fonds-effets-vidr.sql',
                periode: PeriodeParDefaut::EXERCICE_A_DATE,
                alimente: ['libelle' => 'SROT › Fiche de dépôts', 'route' => '/sof/srot/depots'],
                pageDepot: '/sof/imports/extractions?preset=ig-mvm-fe',
                disponible: true,
                motifIndisponible: '',
                comptes: $comptesMvm,
                typesOperation: ['X', 'S', 'D'],
                sourceLot: 'srv-mvm-fe',
                oracleDisponible: true,
            ),
            new ExtractionDefinition(
                code: 'balance',
                libelle: 'Balance générale mensuelle',
                source: SourceExtraction::FICHIER,
                categorie: CategorieExtraction::AUTRES,
                groupe: 'tresorerie-compta',
                ecran: '—',
                format: 'F13',
                sqlFile: null,
                periode: PeriodeParDefaut::MOIS,
                alimente: ['libelle' => 'Rapports › DGBFiP', 'route' => '/sof/rapports'],
                pageDepot: '/sof/imports/comptabilite/balance',
                disponible: true,
                depotExcelUniquement: true,
                oracleDisponible: false,
                sourceLot: 'cpt-balance',
            ),
        ];
    }

    /**
     * Couples pétrole pour ig-petrole-comptes : DB via Provider, sinon seed historique.
     *
     * @return list<array{compte: string, nature: int|string, libelle: string}>
     */
    private function couplesPetrolePourRegistry(): array
    {
        if ($this->comptesExtractionProvider === null) {
            return ComptesPetroleReferentiel::couplesPourRegistry();
        }

        $out = [];
        foreach ($this->comptesExtractionProvider->couplesPetrole(new \DateTimeImmutable()) as $f) {
            if ($f['nature'] === null || $f['nature'] === '') {
                continue;
            }
            $out[] = [
                'compte' => $f['compte'],
                'nature' => is_numeric($f['nature']) ? (int) $f['nature'] : $f['nature'],
                'libelle' => $f['libelle'],
            ];
        }

        return $out;
    }

    /**
     * @param list<string> $repli
     *
     * @return list<string>
     */
    private function motifsFamille(
        FamilleCompteExtraction $famille,
        \DateTimeInterface $date,
        array $repli,
    ): array {
        if ($this->comptesExtractionProvider === null) {
            return $repli;
        }
        $motifs = $this->comptesExtractionProvider->motifsCompte($famille, $date);

        return $motifs !== [] ? $motifs : $repli;
    }

    private function motifParType(
        FamilleCompteExtraction $famille,
        string $type,
        \DateTimeInterface $date,
        string $repli,
    ): string {
        if ($this->comptesExtractionProvider === null) {
            return $repli;
        }

        return $this->comptesExtractionProvider->motifCompte($famille, $type, $date) ?? $repli;
    }
}
