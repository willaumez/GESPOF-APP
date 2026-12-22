<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Exception\AucuneVersionEnVigueurException;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\VarianteFlechageService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DepensesManuelles;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ResolutionCorrespondant;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Fléchage SOF via tables de décision publiées (lot 2).
 *
 * Les règles appliquées sont celles en vigueur à la date passée à flecher() : date de
 * l'opération (règlement, comptabilisation), à défaut fin de la période traitée. Sans date,
 * la ligne est datée par dateOperation(), puis à défaut aujourd'hui (testeur seulement).
 *
 * Correspondants : la ligne SROT vient du référentiel « Correspondants », qui n'est pas daté.
 */
class FlechageDeterministeService implements ResetInterface
{
    /** Motif d'un « NONE » quand aucune version d'une table n'est en vigueur à la date. */
    public const MOTIF_AUCUNE_VERSION = 'AUCUNE_VERSION';

    /** Correspondant : catégorie absente du référentiel (libellé exact), donc à traiter. */
    public const MOTIF_CATEGORIE_INCONNUE = 'CATEGORIE_SANS_REGLE';

    /** Correspondant : ligne « Hors SROT », jamais comptée ; le motif saisi est dans meta.motif_regle. */
    public const MOTIF_HORS_SROT = 'HORS_SROT';

    /** Crédit délégué : n° d'AD (C_REF1) sans ses 10 chiffres. */
    public const ANOMALIE_AD_FORMAT = 'AD_FORMAT_ANORMAL';

    /** Crédit délégué : C_REF2 vide, nature 0. */
    public const ANOMALIE_NATURE_ABSENTE = 'NATURE_ABSENTE';

    /** @var array<int, int> */
    private array $cacheNumeroVersion = [];

    /** @var array<string, ?int> */
    private array $cacheVersionParTableDate = [];

    /**
     * Étapes du dernier fléchage (testeur de la page « Règles de fléchage ») : gardées pour le
     * dernier appel seulement, pas sur chaque ligne d'un traitement.
     *
     * @var list<array<string, mixed>>
     */
    private array $derniereTrace = [];

    /** Étape appliquée avant la chaîne (CDEL_EXERCICE), pour la trace. */
    private ?array $etapePrealable = null;

    /**
     * Numéros des versions appliquées à la place de celles en vigueur (flecherAvec).
     *
     * @var array<string, int>
     */
    private array $numerosSurcharges = [];

    /** Référentiel « Correspondants », lu une fois par requête ou message. */
    private ?ResolutionCorrespondant $correspondants = null;

    public function __construct(
        private readonly FlechageParametrableService $flechageParametrable,
        private readonly ReferentielLecteur $lecteur,
        private readonly VarianteFlechageService $variantes,
        private readonly ReferentielCorrespondantsRepository $referentielCorrespondants,
    ) {
    }

    /** Variante « compatible Excel » en vigueur à la date (aujourd'hui par défaut). */
    public function compatExcel(?\DateTimeImmutable $date = null): bool
    {
        return $this->variantes->compatExcel($date);
    }

    public function reset(): void
    {
        $this->cacheNumeroVersion = [];
        $this->cacheVersionParTableDate = [];
        $this->derniereTrace = [];
        $this->etapePrealable = null;
        $this->correspondants = null;
    }

    public function correspondants(): ResolutionCorrespondant
    {
        return $this->correspondants ??= new ResolutionCorrespondant($this->referentielCorrespondants->referentielComplet());
    }

    /**
     * Trace du dernier appel à flecher() : par étape, table, version appliquée, priorité et motif
     * de la règle retenue, sorties ; étapes ignorées avec leur condition.
     *
     * @return list<array<string, mixed>>
     */
    public function derniereTrace(): array
    {
        return $this->derniereTrace;
    }

    /**
     * flecher() avec ces tables à la place des versions en vigueur (testeur sur le brouillon,
     * simulation d'une modification). $numeros : numéro de version à montrer dans la trace.
     *
     * @param array<string, TableDecision> $tables
     * @param array<string, int>           $numeros
     * @param array<string, mixed>         $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    public function flecherAvec(array $tables, array $numeros, DomaineFlechage $domaine, array $ligne, ?\DateTimeImmutable $date = null): array
    {
        if ($tables === []) {
            return $this->flecher($domaine, $ligne, $date);
        }
        $avant = $this->numerosSurcharges;
        $this->numerosSurcharges = $numeros + $avant;
        try {
            return $this->flechageParametrable->avecTables(
                $tables,
                fn (): array => $this->flecher($domaine, $ligne, $date),
            );
        } finally {
            $this->numerosSurcharges = $avant;
        }
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    public function flecher(DomaineFlechage $domaine, array $ligne, ?\DateTimeImmutable $date = null): array
    {
        $date ??= $this->dateOperation($ligne);
        $this->derniereTrace = [];
        $this->etapePrealable = null;

        try {
            $res = match ($domaine) {
                DomaineFlechage::REGLEMENT => $this->flecherReglement($ligne, $date),
                DomaineFlechage::AVANCE => $this->flecherAvance($ligne, $date),
                DomaineFlechage::CREDIT_DELEGUE => $this->flecherCreditDelegue($ligne, $date),
                DomaineFlechage::CORRESP_DEPENSE => $this->flecherCorrespondant('D', $ligne),
                DomaineFlechage::CORRESP_RECETTE => $this->flecherCorrespondant('R', $ligne),
            };
        } catch (AucuneVersionEnVigueurException $e) {
            // Opération antérieure à la première date d'effet : non fléchée, motivée, sans
            // interrompre le reste du traitement.
            $res = [
                'code' => 'NONE',
                'motif' => self::MOTIF_AUCUNE_VERSION,
                'titre' => null,
                'meta' => [
                    'table' => $e->table,
                    'version' => null,
                    'regle' => null,
                    'motif_regle' => null,
                ],
            ];
            $this->derniereTrace = [['table' => $e->table, 'version' => null, 'erreur' => $e->getMessage()]];
        }

        $res['meta']['variante'] = $this->variante($date)->value;
        $res['meta']['date_reference'] = $date->format('Y-m-d');

        return $res;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecherReglement(array $ligne, \DateTimeImmutable $date): array
    {
        $categ = (string) ($ligne['categorie'] ?? $ligne['CATEG'] ?? '');
        $type = (string) ($ligne['type_exercice'] ?? $ligne['type'] ?? $ligne['TYPE'] ?? '');
        if (isset($ligne['detail']) && is_array($ligne['detail']) && isset($ligne['detail']['type'])) {
            $type = (string) $ligne['detail']['type'];
        }
        if (str_contains(strtoupper($type), 'ANT')) {
            $type = 'ANT';
        }
        $titre = $ligne['titre'] ?? $ligne['TITRE'] ?? 0;
        $nat = $ligne['nature'] ?? $ligne['NAT'] ?? 0;
        $mdr = $ligne['mdr'] ?? $ligne['MDR'] ?? 0;

        $res = $this->flechageParametrable->executerChaine(
            'REGLEMENTS_ORDONNANCES',
            [
                'CATEG' => $categ,
                'TYPE' => $type,
                'TITRE' => $titre,
                'NAT' => $nat,
                'MDR' => $mdr,
            ],
            $date,
            $this->variante($date),
        );

        return $this->resultatDepuisChaine($res, (int) $titre, 'REGLEMENTS', $date);
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecherAvance(array $ligne, \DateTimeImmutable $date): array
    {
        $annee = (int) ($ligne['annee'] ?? $ligne['exercice_annee'] ?? $date->format('Y'));
        $cIt = isset($ligne['compte']) ? (string) $ligne['compte'] : (isset($ligne['C_IT']) ? (string) $ligne['C_IT'] : '');
        $cNop = isset($ligne['c_nop']) ? (string) $ligne['c_nop'] : (isset($ligne['C_NOP']) ? (string) $ligne['C_NOP'] : (isset($ligne['mdr']) ? (string) $ligne['mdr'] : ''));
        $cNat = $ligne['nature'] ?? $ligne['C_NAT'] ?? null;
        $exercice = (string) ($ligne['EXERCICE'] ?? $ligne['exercice'] ?? '');
        if ($exercice === '') {
            $suffixe = strlen(trim($cIt)) >= 2 ? substr(trim($cIt), -2) : '';
            $exercice = $suffixe === sprintf('%02d', $annee % 100) ? 'EX' : 'ANT';
        }

        $params = $this->flechageParametrable->parametresPourDate($date);
        $params['annee'] = $annee;
        $params['annee2'] = sprintf('%02d', $annee % 100);

        $res = $this->flechageParametrable->executerChaine(
            'AVANCES_BUDGET',
            [
                'C_IT' => $cIt,
                'C_NOP' => $cNop,
                'C_NAT' => $cNat,
                'EXERCICE' => $exercice,
            ],
            $date,
            $this->variante($date),
            $params,
        );

        $ctx = $res['contexte'];
        $code = Valeur::normaliser($ctx['CODE'] ?? '');
        $titreBud = isset($ctx['TITRE_BUD']) && $ctx['TITRE_BUD'] !== '' ? (int) $ctx['TITRE_BUD'] : null;
        $out = $this->resultatDepuisChaine($res, $titreBud, 'AVANCES_BUDGET', $date);
        $out['motif'] = $code === '' || $code === 'NONE' ? 'SANS_CODE' : $out['motif'];
        $out['meta']['titre_ab'] = isset($ctx['TITRE']) && $ctx['TITRE'] !== '' ? (int) $ctx['TITRE'] : null;
        $out['meta']['titre_bud'] = $titreBud;
        $out['meta']['exercice'] = $exercice;

        return $out;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecherCreditDelegue(array $ligne, \DateTimeImmutable $date): array
    {
        $detail = isset($ligne['detail']) && is_array($ligne['detail']) ? $ligne['detail'] : [];
        $cNop = isset($detail['mode']) ? (string) $detail['mode'] : (isset($ligne['c_nop']) ? (string) $ligne['c_nop'] : (isset($ligne['C_NOP']) ? (string) $ligne['C_NOP'] : (isset($ligne['mdr']) ? (string) $ligne['mdr'] : '')));

        if (strtoupper(trim($cNop)) === 'R') {
            return [
                'code' => 'NONE',
                'motif' => 'C_NOP_R',
                'titre' => null,
                'meta' => [
                    'table' => 'CDEL_CODE',
                    'version' => null,
                    'regle' => null,
                    'motif_regle' => 'C_NOP_R',
                    'type_exercice' => 'arriéré',
                    'nature' => 0,
                    'anomalie' => null,
                ],
            ];
        }

        $params = $this->flechageParametrable->parametresPourDate($date);
        if (isset($ligne['prefixe_ad']) && is_numeric($ligne['prefixe_ad'])) {
            $params['prefixe_ad'] = (int) $ligne['prefixe_ad'];
        }

        // Exercice (courant / arriéré) : une seule source, la table CDEL_EXERCICE sur le n° d'AD
        // (C_REF1) avec le préfixe d'AD de l'exercice. Un exercice déjà fourni (chaînes de
        // référence 2025) est repris tel quel.
        $exercice = (string) ($ligne['Exercice'] ?? $ligne['EXERCICE'] ?? $ligne['exercice'] ?? '');
        $cRef1 = trim((string) ($detail['exercice'] ?? $ligne['c_ref1'] ?? $ligne['C_REF1'] ?? ''));
        $anomalies = [];

        if ($exercice === '') {
            // Contrôle seulement : un n° d'AD qui n'a pas 10 chiffres est signalé (et classé
            // arriéré par la table, comme dans le Power Query).
            if (strlen(preg_replace('/\D+/', '', $cRef1) ?? '') !== 10) {
                $anomalies[] = self::ANOMALIE_AD_FORMAT;
            }
            $exercice = 'Arriéré';
            if ($cRef1 !== '') {
                $ex = $this->flechageParametrable->appliquer(
                    'CDEL_EXERCICE',
                    ['C_REF1' => $cRef1],
                    $date,
                    $this->variante($date),
                    $params,
                );
                $exercice = (string) ($ex->sorties['EXERCICE'] ?? 'Arriéré');
                $this->etapePrealable = [
                    'etape' => 0,
                    'table' => 'CDEL_EXERCICE',
                    'priorite' => $ex->priorite,
                    'motif' => $ex->motif,
                    'sorties' => $ex->sorties,
                ];
            }
        }

        // Nature (et donc titre via TITRE_AB) : uniquement les 6 derniers chiffres de C_REF2.
        // C_REF2 vide : nature 0 et anomalie, jamais de repli sur le n° d'AD (C_REF1).
        $cRef2 = trim((string) ($ligne['c_ref2'] ?? $ligne['C_REF2'] ?? ''));
        if (isset($ligne['NATURE']) && is_numeric($ligne['NATURE'])) {
            $nature = (int) $ligne['NATURE'];
        } elseif ($cRef2 !== '') {
            $nature = self::natureDepuisRef2($cRef2);
        } else {
            $nature = 0;
            $anomalies[] = self::ANOMALIE_NATURE_ABSENTE;
        }

        $res = $this->flechageParametrable->executerChaine(
            'CREDITS_DELEGUES',
            [
                'Exercice' => $exercice,
                'EXERCICE' => $exercice,
                'C_NOP' => $cNop,
                'NATURE' => $nature,
            ],
            $date,
            $this->variante($date),
            $params,
        );

        $ctx = $res['contexte'];
        $titre = isset($ctx['TITRE']) && $ctx['TITRE'] !== '' ? (int) $ctx['TITRE'] : null;
        $out = $this->resultatDepuisChaine($res, $titre, 'CREDITS_DELEGUES', $date);
        $out['meta']['type_exercice'] = mb_strtolower($exercice) === 'courant' ? 'courant' : 'arriéré';
        $out['meta']['nature'] = $nature;
        $out['meta']['anomalie'] = $anomalies[0] ?? null;
        $out['meta']['anomalies'] = $anomalies;
        if (($out['code'] === 'NONE' || $out['code'] === '') && $out['motif'] === null) {
            $out['motif'] = 'C_NOP_HORS_NB';
        }

        return $out;
    }

    /**
     * @param 'R'|'D'              $sens
     * @param array<string, mixed> $ligne
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function flecherCorrespondant(string $sens, array $ligne): array
    {
        $categorie = (string) ($ligne['categorie'] ?? $ligne['Catégorie'] ?? '');
        $compte = (string) ($ligne['compte'] ?? $ligne['C_IT'] ?? '');
        $resolution = $this->correspondants()->resoudre($sens, $compte, $categorie);
        $inconnue = $resolution['statut'] === ResolutionCorrespondant::INCONNU;

        $priorite = null;
        foreach ($inconnue ? [] : $this->correspondants()->regles($sens) as $regle) {
            $duCompte = $regle['comptes'] !== [];
            if ($resolution['exception']
                ? $duCompte && in_array($this->correspondants()->compte($compte)['compte'] ?? '', $regle['comptes'], true)
                : !$duCompte && $regle['categorie'] === $resolution['categorie']) {
                $priorite = $regle['priorite'];
                break;
            }
        }
        $table = $sens === 'R' ? 'CORR_RECETTES' : 'CORR_DEPENSES';
        $this->derniereTrace = [[
            'table' => $table,
            'version' => null,
            'priorite' => $priorite,
            'motif' => $resolution['motif'],
            // Vide : jamais comptée. NONE : à traiter.
            'sorties' => ['CODE' => $inconnue ? 'NONE' : (string) $resolution['ligne']],
        ]];

        return [
            'code' => $resolution['ligne'] ?? 'NONE',
            'motif' => match ($resolution['statut']) {
                ResolutionCorrespondant::INCONNU => self::MOTIF_CATEGORIE_INCONNUE,
                ResolutionCorrespondant::HORS_SROT => self::MOTIF_HORS_SROT,
                default => null,
            },
            'titre' => null,
            'meta' => [
                'table' => $table,
                'version' => null,
                'regle' => $priorite,
                'motif_regle' => $resolution['motif'],
                'table_code' => null,
                'regle_code' => null,
            ],
        ];
    }

    /**
     * Nature IG = 6 derniers chiffres de C_REF2 (équivalent CreditsDelegues::natureDepuisRef2).
     */
    public static function natureDepuisRef2(?string $cRef2): int
    {
        $brut = preg_replace('/\D+/', '', (string) $cRef2) ?? '';
        if ($brut === '') {
            return 0;
        }
        if (strlen($brut) > 6) {
            $brut = substr($brut, -6);
        }

        return (int) $brut;
    }

    /**
     * @param array{contexte: array<string, mixed>, trace: list<array<string, mixed>>} $res
     *
     * @return array{code: string, motif: ?string, titre: ?int, meta: array<string, mixed>}
     */
    private function resultatDepuisChaine(array $res, ?int $titre, string $tableDefaut, \DateTimeImmutable $date): array
    {
        $ctx = $res['contexte'];
        $code = Valeur::normaliser($ctx['CODE'] ?? '');
        if ($code === '' || $code === '(vide)') {
            $code = 'NONE';
        }

        $trace = $res['trace'];
        if ($this->etapePrealable !== null) {
            array_unshift($trace, $this->etapePrealable);
        }
        $this->derniereTrace = array_map(
            fn (array $e): array => $e + [
                'version' => empty($e['ignoree']) ? $this->numeroVersionTable((string) $e['table'], $date) : null,
            ],
            $trace,
        );

        $etape = $this->derniereEtapeUtile($res['trace']);
        $table = (string) ($etape['table'] ?? $tableDefaut);
        $priorite = isset($etape['priorite']) ? (int) $etape['priorite'] : null;
        $motifRegle = isset($etape['motif']) && is_string($etape['motif']) ? $etape['motif'] : null;
        $version = $this->numeroVersionTable($table, $date);
        // Étape qui a donné le code SROT (ABCD ou REGLEMENTS pour une avance, CDEL_CODE…).
        $etapeCode = $this->derniereEtapeUtile($res['trace'], 'CODE');

        return [
            'code' => $code,
            'motif' => $motifRegle,
            'titre' => $titre,
            'meta' => [
                'table' => $table,
                'version' => $version,
                'regle' => $priorite,
                'motif_regle' => $motifRegle,
                'table_code' => isset($etapeCode['table']) ? (string) $etapeCode['table'] : null,
                'regle_code' => isset($etapeCode['priorite']) ? (int) $etapeCode['priorite'] : null,
            ],
        ];
    }

    /**
     * @param list<array<string, mixed>> $trace
     *
     * @return array<string, mixed>
     */
    private function derniereEtapeUtile(array $trace, ?string $sortie = null): array
    {
        $utile = [];
        foreach ($trace as $etape) {
            if (!empty($etape['ignoree'])) {
                continue;
            }
            if ($sortie !== null && !\array_key_exists($sortie, (array) ($etape['sorties'] ?? []))) {
                continue;
            }
            $utile = $etape;
        }

        return $utile;
    }

    private function numeroVersionTable(string $table, \DateTimeImmutable $date): ?int
    {
        if (isset($this->numerosSurcharges[$table])) {
            return $this->numerosSurcharges[$table];
        }
        $cle = $table.'|'.$date->format('Y-m-d');
        if (\array_key_exists($cle, $this->cacheVersionParTableDate)) {
            return $this->cacheVersionParTableDate[$cle];
        }

        try {
            $version = $this->lecteur->versionEnVigueur($table, $date);
        } catch (\Throwable) {
            return $this->cacheVersionParTableDate[$cle] = null;
        }
        if ($version === null) {
            return $this->cacheVersionParTableDate[$cle] = null;
        }
        $id = $version->getId();
        if ($id === null) {
            return $this->cacheVersionParTableDate[$cle] = $version->getNumero();
        }
        if (!isset($this->cacheNumeroVersion[$id])) {
            $this->cacheNumeroVersion[$id] = $version->getNumero();
        }

        return $this->cacheVersionParTableDate[$cle] = $this->cacheNumeroVersion[$id];
    }

    private function variante(\DateTimeImmutable $date): VarianteRegle
    {
        return $this->variantes->variante($date);
    }

    /**
     * @param array<string, mixed> $ligne
     */
    private function dateOperation(array $ligne): \DateTimeImmutable
    {
        foreach (['DAT_REGL', 'dat_regl', 'dat_regl_obj', 'D_CPTA', 'd_cpta', 'date_situation', 'date'] as $cle) {
            if (!isset($ligne[$cle])) {
                continue;
            }
            $v = $ligne[$cle];
            if ($v instanceof \DateTimeInterface) {
                return \DateTimeImmutable::createFromInterface($v);
            }
            if (is_string($v) && trim($v) !== '') {
                try {
                    return new \DateTimeImmutable($v);
                } catch (\Exception) {
                    continue;
                }
            }
        }
        if (isset($ligne['detail']) && is_array($ligne['detail'])) {
            return $this->dateOperation($ligne['detail']);
        }

        return new \DateTimeImmutable('today');
    }

    /**
     * Lecture seule pour la page « Règles de fléchage » (lot 2 → lot 4).
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function tablesDecision(?\DateTimeImmutable $date = null): array
    {
        $date ??= new \DateTimeImmutable('today');
        $out = [];
        foreach (['R' => 'correspondants_r', 'D' => 'correspondants_d'] as $sens => $cle) {
            $out[$cle] = array_map(static fn (array $r): array => [
                'CATEGORIE' => $r['categorie'],
                ...($sens === 'D' ? ['C_IT' => implode('|', $r['comptes'])] : []),
                'CODE' => $r['ligne'] ?? 'NONE',
                'priorite' => $r['priorite'],
                'variante' => VarianteRegle::TOUTES->value,
                'motif' => $r['motif'],
            ], $this->correspondants()->regles($sens));
        }
        foreach (['CDEL_CODE' => 'credits_delegues', 'REGLEMENTS' => 'reglements'] as $code => $cle) {
            try {
                $lignes = $this->lecteur->lignes($code, $date);
            } catch (\Throwable) {
                $lignes = [];
            }
            $out[$cle] = [];
            foreach ($lignes as $ligne) {
                $row = $ligne->getValeurs();
                $row['priorite'] = $ligne->getPriorite();
                $row['variante'] = $ligne->getVariante()->value;
                $row['motif'] = $ligne->getMotif();
                $out[$cle][] = $row;
            }
        }
        $out['depenses_manuelles'] = DepensesManuelles::tableDecision();
        $out['compat_excel'] = [['valeur' => $this->compatExcel() ? 'true' : 'false']];

        return $out;
    }
}
