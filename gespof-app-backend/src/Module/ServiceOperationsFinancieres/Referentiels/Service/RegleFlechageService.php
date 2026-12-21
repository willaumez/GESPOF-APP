<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\PeriodeRepository;
use App\Module\ServiceOperationsFinancieres\Depenses\Service\DepensesAutomatiseesService;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Entite\Periode;
use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\FormatImport;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Repository\LotImportRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Correspondants\CorrespondantMouvementRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\VarianteFlechageService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DateFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Page « Règles de fléchage » : testeur, couverture et valeurs connues. Les tables elles-mêmes
 * sont lues par RegleFlechageLecteur ; leur modification passe par les brouillons des
 * référentiels paramétrables.
 */
class RegleFlechageService
{
    public function __construct(
        private readonly LotImportRepository $lotImportRepository,
        private readonly CorrespondantMouvementRepository $correspondantMouvementRepository,
        private readonly FlechageDeterministeService $flechageDeterministe,
        private readonly RegleFlechageLecteur $lecteur,
        private readonly VarianteFlechageService $variantes,
        private readonly PeriodeRepository $periodeRepository,
        private readonly DepensesAutomatiseesService $depensesAutomatisees,
        private readonly RegleFlechageVueLecteur $vue,
        private readonly TablesFlechageLecteur $tables,
        private readonly ReferentielLecteur $referentielLecteur,
        private readonly NomenclatureFlechageLecteur $nomenclature,
    ) {
    }

    /**
     * Ancienne lecture (tables-decision), gardée pour compatibilité ; la page lit /domaines.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function tablesDecision(): array
    {
        return $this->flechageDeterministe->tablesDecision();
    }

    /**
     * @return array<string, mixed>
     */
    public function domaines(?string $date, ?int $periodeId): array
    {
        return $this->lecteur->domaines($this->dateReference($date, $periodeId));
    }

    /**
     * Page simple : Nomenclature SROT du sens et règles qui mènent à chaque ligne.
     *
     * @return array<string, mixed>
     */
    public function arbre(string $sens, ?string $date, ?int $periodeId, bool $avecBrouillon): array
    {
        return $this->vue->arbre($this->sens($sens), $this->dateReference($date, $periodeId), $avecBrouillon);
    }

    /**
     * Page simple : règles par type d'opération et réglages avancés.
     *
     * @return array<string, mixed>
     */
    public function parType(string $sens, ?string $date, ?int $periodeId, bool $avecBrouillon): array
    {
        return $this->vue->parType($this->sens($sens), $this->dateReference($date, $periodeId), $avecBrouillon);
    }

    /**
     * Phrases d'une version d'une table de fléchage.
     *
     * @return array<string, mixed>
     */
    public function phrases(string $table, ?int $numero, ?string $date, ?int $periodeId): array
    {
        return $this->vue->phrases($table, $numero, $this->dateReference($date, $periodeId));
    }

    /**
     * Teste une chaîne : {domaine, entrees, date?, periode_id?, brouillon?}. Domaine obligatoire ;
     * brouillon vrai : les brouillons en cours remplacent les versions en vigueur.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function tester(array $donnees): array
    {
        $domaineBrut = trim((string) ($donnees['domaine'] ?? ''));
        if ($domaineBrut === '') {
            throw new DonneesInvalidesException(
                'Le domaine est obligatoire (corresp_recette, corresp_depense, avance, reglement, credit_delegue).',
            );
        }
        $domaine = $this->parserDomaine($domaineBrut);
        // Entrées dans « entrees » ; à défaut, à la racine du corps (ancien format).
        $entrees = is_array($donnees['entrees'] ?? null) ? $donnees['entrees'] : $donnees;
        $date = $this->dateReference(
            isset($donnees['date']) ? (string) $donnees['date'] : null,
            isset($donnees['periode_id']) && is_numeric($donnees['periode_id']) ? (int) $donnees['periode_id'] : null,
        );

        $surcharges = [];
        $numeros = [];
        if (!empty($donnees['brouillon'])) {
            foreach ($this->tables->brouillons() as $code => $b) {
                $surcharges[$code] = $this->tables->compilerBrouillon($b);
                $numeros[$code] = $b->getNumero();
            }
        }
        $res = $this->flechageDeterministe->flecherAvec($surcharges, $numeros, $domaine, $entrees, $date);
        $trace = $this->flechageDeterministe->derniereTrace();
        $code = $res['code'];
        $trouve = $code !== '' && $code !== 'NONE';
        $meta = $res['meta'];

        return [
            'trouve' => $trouve,
            'code' => $trouve ? $code : null,
            'libelle' => $trouve ? $this->lecteur->libelleCode($code, $domaine) : null,
            'motif' => $res['motif'],
            'titre' => $res['titre'],
            'titre_bud' => $meta['titre_bud'] ?? null,
            'titre_ab' => $meta['titre_ab'] ?? null,
            'type_exercice' => $meta['type_exercice'] ?? $meta['exercice'] ?? null,
            'nature' => $meta['nature'] ?? null,
            'anomalies' => $meta['anomalies'] ?? [],
            'meta' => $meta,
            'domaine' => $domaine->value,
            'date' => $date->format('Y-m-d'),
            'compat_excel' => $this->variantes->compatExcel($date),
            'variante' => $this->variantes->description($date),
            'trace' => $trace,
            'message' => $trouve
                ? sprintf('Code obtenu : %s (%s).', $code, $meta['table'] ?? 'table')
                : sprintf('Aucune règle déterministe (%s).', $res['motif'] ?? 'NONE'),
        ];
    }

    /**
     * Couverture : catégories de correspondants sans règle (dernier lot actif) et, pour une
     * période, lignes restées NONE en règlements, avances et crédits délégués.
     *
     * @return array<string, mixed>
     */
    public function couverture(?int $periodeId): array
    {
        $out = $this->couvertureCorrespondants();
        $out['domaines'] = [];
        if ($periodeId === null) {
            return $out;
        }

        $date = $this->dateReference(null, $periodeId);
        foreach ([DomaineFlechage::REGLEMENT, DomaineFlechage::AVANCE, DomaineFlechage::CREDIT_DELEGUE, DomaineFlechage::CORRESP_DEPENSE] as $domaine) {
            // Correspondants (dépenses) : page « Dépenses › Correspondants » (lignes du lot).
            $page = $domaine === DomaineFlechage::CORRESP_DEPENSE ? 'correspondants' : OngletsFlechage::pageDepenses($domaine);
            if ($page === null) {
                continue;
            }
            $domaineVue = ['domaine' => $domaine->value, 'onglet' => $domaine->onglet(), 'libelle' => $domaine->libelle()]
                + $this->depensesAutomatisees->nonFlechees($page, $periodeId);
            $domaineVue['par_valeur'] = $this->classerParValeur($domaineVue['par_valeur'] ?? [], $page, $date);
            $out['domaines'][] = $domaineVue;
        }
        $recettes = $this->couvertureCorrespondantsRecettes($periodeId, $date);
        if ($recettes !== null) {
            $out['domaines'][] = $recettes;
        }

        return $out;
    }

    /**
     * Groupes de lignes non fléchées : « à traiter » quand aucune règle ne les range (règle par
     * défaut, sortie NONE, pas de version) ; les exclusions volontaires (opération d'ordre,
     * mode de règlement 700 ou plus…) ne le sont pas. Avec un libellé en clair.
     *
     * @param list<array<string, mixed>> $groupes
     *
     * @return list<array<string, mixed>>
     */
    private function classerParValeur(array $groupes, string $page, \DateTimeImmutable $date): array
    {
        $segments = [];
        $out = [];
        foreach ($groupes as $g) {
            $table = isset($g['table']) && is_string($g['table']) ? $g['table'] : null;
            $regle = isset($g['regle']) && is_numeric($g['regle']) ? (int) $g['regle'] : null;
            $aTraiter = \in_array($g['motif'] ?? null, [
                FlechageDeterministeService::MOTIF_AUCUNE_VERSION,
                FlechageDeterministeService::MOTIF_CATEGORIE_INCONNUE,
            ], true);
            if ($table !== null && $regle !== null) {
                $segments[$table] ??= $this->segmentsParPriorite($table, $date);
                $infos = $segments[$table][$regle] ?? null;
                $aTraiter = $infos === null || $infos['defaut'] || $infos['sortie'] === 'NONE';
            }
            $g['a_traiter'] = $aTraiter;
            $g['libelle'] = self::libelleValeurs($page, (array) ($g['valeurs'] ?? []));
            $out[] = $g;
        }

        return $out;
    }

    /**
     * @return array<int, array{defaut: bool, sortie: string}>
     */
    private function segmentsParPriorite(string $table, \DateTimeImmutable $date): array
    {
        $version = $this->referentielLecteur->versionEnVigueur($table, $date);
        if ($version === null) {
            return [];
        }
        $compilee = $this->referentielLecteur->compiler($version);
        $segments = SegmentsFlechage::segments($compilee);
        $out = [];
        foreach ($compilee->regles as $i => $r) {
            $out[$r->priorite] = [
                'defaut' => $segments[$i] === SegmentsFlechage::DEFAUT,
                'sortie' => strtoupper(SegmentsFlechage::sortie($compilee, $r)),
            ];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $v
     */
    private static function libelleValeurs(string $page, array $v): string
    {
        $exercice = ($v['exercice'] ?? '') === 'anterieur' ? "d'un exercice antérieur" : "de l'exercice";

        return match ($page) {
            'ordonnances' => trim(sprintf(
                'Titre %s, nature %s (%s)',
                ($v['titre'] ?? '') !== '' ? $v['titre'] : '—',
                ($v['nature'] ?? '') !== '' ? $v['nature'] : '—',
                $exercice,
            )),
            'avances' => sprintf('Nature IG %s (%s)', ($v['nature_ig'] ?? '') !== '' ? $v['nature_ig'] : '—', $exercice),
            'credits-delegues' => sprintf("Nature d'opération %s", ($v['nature_operation'] ?? '') !== '' ? $v['nature_operation'] : '—'),
            default => ($v['categorie'] ?? '') !== '' ? (string) $v['categorie'] : 'Sans catégorie',
        };
    }

    /**
     * Correspondants (recettes) : lignes de la période non fléchées, par catégorie.
     *
     * @return array<string, mixed>|null
     */
    private function couvertureCorrespondantsRecettes(?int $periodeId, \DateTimeImmutable $date): ?array
    {
        $periode = $periodeId !== null ? $this->periodeRepository->find($periodeId) : null;
        if (!$periode instanceof Periode) {
            return null;
        }
        $nb = 0;
        $total = '0.00';
        $nbNone = 0;
        $montantNone = '0.00';
        $parValeur = [];
        foreach ($this->depensesAutomatisees->lignesLocales('correspondants', $periode, SensMontantCompte::RECETTE) as $ligne) {
            $montant = (string) ($ligne['montant'] ?? '0.00');
            ++$nb;
            $total = bcadd($total, $montant, 2);
            $res = $this->flechageDeterministe->flecher(
                DomaineFlechage::CORRESP_RECETTE,
                $ligne,
                DateFlechage::pourLigne($ligne, $periode->getExercice()->getAnnee(), (int) ($ligne['mois'] ?? $periode->getMois())),
            );
            if ($res['code'] !== 'NONE' && $res['code'] !== '') {
                continue;
            }
            ++$nbNone;
            $montantNone = bcadd($montantNone, $montant, 2);
            $categorie = trim((string) ($ligne['categorie'] ?? ''));
            $cle = $categorie.'|'.($res['meta']['regle_code'] ?? '');
            $parValeur[$cle] ??= [
                'valeurs' => ['categorie' => $categorie],
                'table' => $res['meta']['table_code'] ?? null,
                'regle' => $res['meta']['regle_code'] ?? null,
                'motif' => (string) ($res['motif'] ?? 'SANS_CODE'),
                'nombre' => 0,
                'montant' => '0.00',
            ];
            ++$parValeur[$cle]['nombre'];
            $parValeur[$cle]['montant'] = bcadd($parValeur[$cle]['montant'], $montant, 2);
        }
        $groupes = array_values($parValeur);
        usort($groupes, static fn (array $a, array $b): int => bccomp($b['montant'], $a['montant'], 2));

        return [
            'domaine' => DomaineFlechage::CORRESP_RECETTE->value,
            'onglet' => DomaineFlechage::CORRESP_RECETTE->onglet(),
            'libelle' => DomaineFlechage::CORRESP_RECETTE->libelle(),
            'page' => 'correspondants-recettes',
            'periode' => [
                'id' => $periode->getId(),
                'exercice_annee' => $periode->getExercice()->getAnnee(),
                'mois' => $periode->getMois(),
                'mois_libelle' => null,
            ],
            'nombre_lignes' => $nb,
            'montant_total' => $total,
            'nombre_non_flechees' => $nbNone,
            'montant_non_flechees' => $montantNone,
            'par_motif' => [],
            'par_valeur' => $this->classerParValeur($groupes, 'correspondants', $date),
        ];
    }

    /**
     * Valeurs connues d'une colonne (listes du testeur) : valeurs citées dans les règles en
     * vigueur, plus, pour la catégorie des correspondants, celles du dernier lot importé.
     *
     * @return array<string, mixed>
     */
    public function valeurs(string $colonne, string $domaineBrut, ?string $date): array
    {
        $colonne = strtoupper(trim($colonne));
        if ($colonne === '') {
            throw new DonneesInvalidesException('La colonne est obligatoire.');
        }
        $domaine = $this->parserDomaine($domaineBrut);
        $dateRef = $this->dateReference($date, null);

        $correspondants = \in_array($domaine, [DomaineFlechage::CORRESP_RECETTE, DomaineFlechage::CORRESP_DEPENSE], true);
        $dansRegles = array_fill_keys(
            $correspondants ? $this->valeursCorrespondants($colonne) : $this->lecteur->valeursCitees($domaine, $colonne, $dateRef),
            true,
        );
        $dansLot = [];
        if ($colonne === 'CATEGORIE' && $correspondants) {
            $sens = $domaine === DomaineFlechage::CORRESP_RECETTE ? SensMontantCompte::RECETTE : SensMontantCompte::DEPENSE;
            $dansLot = array_fill_keys($this->categoriesDuDernierLot($sens), true);
        }

        $valeurs = array_map('strval', array_keys($dansRegles + $dansLot));
        sort($valeurs, SORT_NATURAL | SORT_FLAG_CASE);

        return [
            'colonne' => $colonne,
            'domaine' => $domaine->value,
            'valeurs' => array_map(
                static fn (string $v): array => [
                    'valeur' => $v,
                    'dans_regles' => isset($dansRegles[$v]),
                    'dans_lot' => isset($dansLot[$v]),
                ],
                $valeurs,
            ),
        ];
    }

    /**
     * Valeurs du référentiel « Correspondants » : catégories actives, ou comptes à ligne particulière.
     *
     * @return list<string>
     */
    private function valeursCorrespondants(string $colonne): array
    {
        $regles = [...$this->flechageDeterministe->correspondants()->regles('D'), ...$this->flechageDeterministe->correspondants()->regles('R')];

        return match ($colonne) {
            'CATEGORIE' => array_values(array_unique(array_column($regles, 'categorie'))),
            'C_IT' => array_values(array_unique(array_merge([], ...array_column($regles, 'comptes')))),
            default => [],
        };
    }

    /**
     * @return array{
     *   lot_id: int|null,
     *   lot_importe_le: ?string,
     *   recettes: list<array{categorie: string, trouve: bool, code: ?string}>,
     *   depenses: list<array{categorie: string, trouve: bool, code: ?string}>,
     *   sans_regle: list<array{sens: string, categorie: string}>,
     *   message: ?string
     * }
     */
    public function couvertureCorrespondants(): array
    {
        $lot = $this->dernierLotCorrespondants();
        if (!$lot instanceof LotImport || $lot->getId() === null) {
            return [
                'lot_id' => null,
                'lot_importe_le' => null,
                'recettes' => [],
                'depenses' => [],
                'sans_regle' => [],
                'message' => 'Aucun lot Correspondants (DSI) actif trouvé.',
            ];
        }

        $recettes = $this->evaluerCategories($this->categoriesDuLot($lot, SensMontantCompte::RECETTE), DomaineFlechage::CORRESP_RECETTE);
        $depenses = $this->evaluerCategories($this->categoriesDuLot($lot, SensMontantCompte::DEPENSE), DomaineFlechage::CORRESP_DEPENSE);
        $sans = [];
        foreach ($recettes as $r) {
            if (!$r['trouve']) {
                $sans[] = ['sens' => 'RECETTE', 'categorie' => $r['categorie']];
            }
        }
        foreach ($depenses as $d) {
            if (!$d['trouve']) {
                $sans[] = ['sens' => 'DEPENSE', 'categorie' => $d['categorie']];
            }
        }

        return [
            'lot_id' => $lot->getId(),
            'lot_importe_le' => $lot->getImporteLe()->format('c'),
            'recettes' => $recettes,
            'depenses' => $depenses,
            'sans_regle' => $sans,
            'message' => null,
        ];
    }

    /**
     * @param list<string> $categories
     *
     * @return list<array{categorie: string, trouve: bool, code: ?string}>
     */
    private function evaluerCategories(array $categories, DomaineFlechage $domaine): array
    {
        sort($categories);
        $aujourdhui = new \DateTimeImmutable('today');
        $out = [];
        foreach ($categories as $cat) {
            $res = $this->flechageDeterministe->flecher($domaine, ['categorie' => $cat, 'compte' => ''], $aujourdhui);
            $trouve = $res['code'] !== '' && $res['code'] !== 'NONE';
            $out[] = [
                'categorie' => $cat,
                'trouve' => $trouve,
                'code' => $trouve ? $res['code'] : null,
            ];
        }

        return $out;
    }

    /**
     * @return list<string>
     */
    private function categoriesDuDernierLot(SensMontantCompte $sens): array
    {
        $lot = $this->dernierLotCorrespondants();

        return $lot instanceof LotImport ? $this->categoriesDuLot($lot, $sens) : [];
    }

    /**
     * @return list<string>
     */
    private function categoriesDuLot(LotImport $lot, SensMontantCompte $sens): array
    {
        if ($lot->getId() === null) {
            return [];
        }
        $cats = [];
        foreach ($this->correspondantMouvementRepository->listerParLot($lot->getId()) as $m) {
            $cat = trim((string) $m->getCategorie());
            if ($cat !== '' && $m->getSens() === $sens) {
                $cats[$cat] = true;
            }
        }

        return array_map('strval', array_keys($cats));
    }

    private function dernierLotCorrespondants(): ?LotImport
    {
        /** @var list<LotImport> $candidats */
        $candidats = $this->lotImportRepository->createQueryBuilder('l')
            ->andWhere('l.format = :format')
            ->andWhere('l.statut = :actif')
            ->setParameter('format', FormatImport::F10)
            ->setParameter('actif', StatutLotImport::ACTIF)
            ->orderBy('l.importeLe', 'DESC')
            ->setMaxResults(40)
            ->getQuery()
            ->getResult();

        foreach ($candidats as $lot) {
            $p = $lot->getParametres();
            if (($p['source'] ?? null) === 'srv-correspondants') {
                return $lot;
            }
        }

        return null;
    }

    /**
     * Date de référence : date saisie (AAAA-MM-JJ), sinon fin du mois de la période, sinon
     * aujourd'hui.
     */
    public function dateReference(?string $date, ?int $periodeId): \DateTimeImmutable
    {
        $saisie = $date !== null ? \DateTimeImmutable::createFromFormat('!Y-m-d', trim($date)) : false;
        if ($saisie instanceof \DateTimeImmutable) {
            return $saisie;
        }
        if ($periodeId !== null) {
            $periode = $this->periodeRepository->find($periodeId);
            if ($periode instanceof Periode) {
                return DateFlechage::finDeMois($periode->getExercice()->getAnnee(), $periode->getMois());
            }
        }

        return new \DateTimeImmutable('today');
    }

    private function sens(string $sens): string
    {
        $s = strtoupper(trim($sens));
        if ($s !== 'D' && $s !== 'R') {
            throw new DonneesInvalidesException('Le sens est D (dépenses) ou R (recettes).');
        }

        return $s;
    }

    private function parserDomaine(string $valeur): DomaineFlechage
    {
        $normalise = strtolower(str_replace([' ', '-'], '_', trim($valeur)));
        $domaine = DomaineFlechage::tryFrom($normalise);
        if ($domaine instanceof DomaineFlechage) {
            return $domaine;
        }

        throw new DonneesInvalidesException(
            'Domaine invalide (corresp_recette, corresp_depense, avance, reglement, credit_delegue).',
        );
    }
}
