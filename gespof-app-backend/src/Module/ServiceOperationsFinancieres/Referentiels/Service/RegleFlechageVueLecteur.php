<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RegleReglementOrdonnance;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\VarianteFlechageService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielReglementsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotCorrespondants;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\PhraseRegleCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\VocabulaireFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableReglementsCalcul;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Page « Règles de fléchage » simple : la Nomenclature SROT avec, par ligne, les règles qui y
 * mènent ; les règles par type d'opération ; les réglages avancés ; les phrases d'une version.
 * Tout est en phrases, aucune syntaxe de cellule.
 */
final class RegleFlechageVueLecteur
{
    private const RAISON_A_TRAITER = 'listées dans « À traiter » pour être rangées';
    private const RAISON_DEFAUT = 'aucune autre règle ne les range';
    private const NOTE_RECETTES = 'Les autres lignes de recettes (pétrole, douanes, fiscales, emprunts) sont alimentées par les rapprochements, pas par des règles de fléchage.';

    public function __construct(
        private readonly TablesFlechageLecteur $tables,
        private readonly NomenclatureFlechageLecteur $nomenclature,
        private readonly VarianteFlechageService $variantes,
        private readonly ExerciceRepository $exerciceRepository,
        private readonly ReferentielLecteur $lecteur,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly FlechageDeterministeService $flechage,
        private readonly ReferentielReglementsRepository $reglesReglements,
    ) {
    }

    /**
     * Arbre de la nomenclature du sens, avec les règles qui mènent à chaque ligne.
     *
     * @return array<string, mixed>
     */
    public function arbre(string $sens, \DateTimeImmutable $date, bool $avecBrouillon): array
    {
        $sens = strtoupper($sens);
        $parCode = [];
        foreach (VocabulaireFlechage::tablesDuSens($sens) as $code) {
            foreach ($this->reglesAffichees($code, $date, $avecBrouillon, $sens) as $r) {
                if (!$r['exclusion']) {
                    $parCode[(string) $r['code']][] = $r;
                }
            }
        }

        $arbre = $this->avecRegles($this->nomenclature->arbre($sens), $parCode);
        if ($sens === 'R') {
            $concernees = array_values(array_filter($arbre, fn (array $n): bool => $this->contientRegle($n)));
            $arbre = $concernees !== [] ? $concernees : $arbre;
        }

        $connus = [];
        $this->codesArbre($arbre, $connus);
        $horsArbre = [];
        foreach ($parCode as $code => $regles) {
            if (!isset($connus[$code])) {
                array_push($horsArbre, ...$regles);
            }
        }

        return [
            'sens' => $sens,
            'etat' => $this->tables->etat($date),
            'avec_brouillon' => $avecBrouillon,
            'noeuds' => $arbre,
            'regles_hors_nomenclature' => $horsArbre,
            'note' => $sens === 'R' ? self::NOTE_RECETTES : null,
        ];
    }

    /**
     * Par type d'opération : règles « jamais comptées », puis règles dans l'ordre d'application ;
     * en dépenses, les réglages avancés.
     *
     * @return array<string, mixed>
     */
    public function parType(string $sens, \DateTimeImmutable $date, bool $avecBrouillon): array
    {
        $sens = strtoupper($sens);
        $types = [];
        foreach (VocabulaireFlechage::tablesDuSens($sens) as $code) {
            $vue = \in_array($code, OngletsFlechage::TABLES_REMPLACEES, true)
                ? ['en_vigueur' => null, 'brouillon' => null]
                : $this->tables->vue($code, $date, $avecBrouillon);
            $regles = $this->reglesAffichees($code, $date, $avecBrouillon, $sens, $vue);
            $exclusions = [];
            $comptees = [];
            foreach ($regles as $r) {
                if ($r['exclusion']) {
                    $r['raison'] = match (true) {
                        strtoupper((string) $r['code']) === 'NONE' => self::RAISON_A_TRAITER,
                        $r['segment'] === SegmentsFlechage::DEFAUT && ($r['note'] === null || $r['note'] === 'Défaut') => self::RAISON_DEFAUT,
                        default => $r['note'],
                    };
                    $exclusions[] = $r;
                } else {
                    $r['ordre'] = \count($comptees) + 1;
                    $comptees[] = $r;
                }
            }
            $info = VocabulaireFlechage::TYPES[$code];
            $types[] = [
                'type' => $code,
                'libelle' => $info['libelle'],
                'court' => $info['court'],
                'description' => $info['description'],
                'ajout' => $info['ajout'],
                'version' => $this->version($vue['en_vigueur']),
                'brouillon' => $vue['brouillon'] instanceof ReferentielVersion ? ['numero' => $vue['brouillon']->getNumero()] : null,
                'exclusions' => $exclusions,
                'regles' => $comptees,
            ];
        }

        return [
            'sens' => $sens,
            'etat' => $this->tables->etat($date),
            'avec_brouillon' => $avecBrouillon,
            'types' => $types,
            'titres' => array_map(
                static fn (int $t): array => ['valeur' => $t, 'libelle' => VocabulaireFlechage::libelleTitre($t)],
                array_keys(VocabulaireFlechage::TITRES),
            ),
            'reglages' => $sens === 'D' ? $this->reglages($date, $avecBrouillon) : null,
        ];
    }

    /**
     * Phrases d'une version d'une table de fléchage (page des référentiels paramétrables) ;
     * sans numéro : la version en vigueur à la date, sinon le brouillon.
     *
     * @return array<string, mixed>
     */
    public function phrases(string $table, ?int $numero, \DateTimeImmutable $date): array
    {
        $table = strtoupper(trim($table));
        if (!\in_array($table, [...OngletsFlechage::TABLES, ...OngletsFlechage::TABLES_REMPLACEES], true)) {
            throw new DonneesInvalidesException(sprintf('« %s » n\'est pas une table de fléchage.', $table));
        }
        $ref = $this->lecteur->referentiel($table);
        $version = $numero !== null
            ? $this->versionRepository->findByReferentielAndNumero($ref, $numero)
            : ($this->lecteur->versionEnVigueur($table, $date) ?? $this->versionRepository->findBrouillon($ref));
        if (!$version instanceof ReferentielVersion) {
            throw new DonneesInvalidesException('Version introuvable.');
        }

        $compilee = $this->lecteur->compiler($version);
        $sens = (VocabulaireFlechage::TYPES[$table]['sens'] ?? 'D');

        return [
            'table' => $table,
            'libelle' => VocabulaireFlechage::libelleTable($table),
            'type_operation' => VocabulaireFlechage::estTypeOperation($table),
            'version' => [
                'numero' => $version->getNumero(),
                'statut' => $version->getStatut()->value,
                'date_effet' => $version->getDateEffet()->format('Y-m-d'),
                'publie_le' => $version->getPublieLe()?->format(\DateTimeInterface::ATOM),
            ],
            'regles' => $this->regles($compilee, $sens, [], null),
        ];
    }

    /**
     * Règles d'une table telles qu'affichées : variante active seulement, en phrases.
     *
     * @param array<string, mixed>|null $vue
     *
     * @return list<array<string, mixed>>
     */
    public function reglesAffichees(string $code, \DateTimeImmutable $date, bool $avecBrouillon, string $sens, ?array $vue = null): array
    {
        if ($code === TableReglementsCalcul::CODE_TABLE) {
            return $this->reglesReglements($sens);
        }
        if (\in_array($code, OngletsFlechage::TABLES_REMPLACEES, true)) {
            return str_starts_with($code, 'CORR_')
                ? $this->reglesCorrespondants($code, $sens)
                : $this->regles($this->lecteur->compilerPourDate($code, $date), $sens, [], null);
        }
        $vue ??= $this->tables->vue($code, $date, $avecBrouillon);
        if (!$vue['table'] instanceof TableDecision) {
            return [];
        }

        return $this->regles($vue['table'], $sens, $vue['etats'], $this->variantes->variante($date));
    }

    /**
     * Règlements sur ordonnances : règles actives du référentiel, dans la même forme que celles d'une
     * table (lecture seule : elles se modifient dans le référentiel).
     *
     * @return list<array<string, mixed>>
     */
    private function reglesReglements(string $sens): array
    {
        $code = TableReglementsCalcul::CODE_TABLE;
        $regles = array_values(array_filter($this->reglesReglements->dansLOrdre(), static fn (RegleReglementOrdonnance $r): bool => $r->isActif()));

        return array_map(function (RegleReglementOrdonnance $r) use ($code, $sens): array {
            $ligne = $r->getCodeSrot();
            $exclusion = $ligne === null;
            $libelle = $exclusion ? null : $this->nomenclature->libelle($sens, $ligne);

            return [
                'table' => $code,
                'type' => $code,
                'court' => VocabulaireFlechage::TYPES[$code]['court'],
                'cle' => (string) $r->getId(),
                'priorite' => $r->getOrdre(),
                'variante' => VarianteRegle::TOUTES->value,
                'segment' => match (true) {
                    $exclusion => SegmentsFlechage::EXCLUSION,
                    $r->getExercice() === RegleReglementOrdonnance::EXERCICE_ANTERIEUR => SegmentsFlechage::ANTERIEUR,
                    default => SegmentsFlechage::EXERCICE,
                },
                'phrase' => TableReglementsCalcul::phrase($r),
                'note' => $exclusion ? $r->getMotifHors() : ($r->getNote() !== '' ? $r->getNote() : null),
                'code' => $ligne ?? '',
                'sortie' => PhraseRegleCalcul::sortieEnMots($code, $ligne ?? TableReglementsCalcul::SORTIE_VIDE),
                'libelle_code' => $libelle,
                'exclusion' => $exclusion,
                'etat' => 'en_vigueur',
            ];
        }, $regles);
    }

    /**
     * Correspondants : règles tirées du référentiel, dans la même forme que celles d'une table.
     *
     * @return list<array<string, mixed>>
     */
    private function reglesCorrespondants(string $code, string $sens): array
    {
        $lignes = LignesSrotCorrespondants::libelles($sens);

        return array_map(static function (array $r) use ($code, $lignes): array {
            $comptes = $r['comptes'];
            $exclusion = $r['ligne'] === null;

            return [
                'table' => $code,
                'type' => $code,
                'court' => VocabulaireFlechage::TYPES[$code]['court'],
                'cle' => sprintf('%05d', $r['priorite']),
                'priorite' => $r['priorite'],
                'variante' => VarianteRegle::TOUTES->value,
                'segment' => $exclusion ? SegmentsFlechage::EXCLUSION : SegmentsFlechage::PRINCIPAL,
                'phrase' => sprintf('Correspondants catégorie « %s »', $r['categorie'])
                    .($comptes !== [] ? sprintf(', %s %s', \count($comptes) > 1 ? 'comptes' : 'compte', implode(', ', $comptes)) : ''),
                'note' => $r['motif'],
                'code' => $r['ligne'] ?? '',
                'sortie' => PhraseRegleCalcul::sortieEnMots($code, $r['ligne'] ?? ''),
                'libelle_code' => $exclusion ? null : ($lignes[$r['ligne']] ?? null),
                'exclusion' => $exclusion,
                'etat' => 'en_vigueur',
            ];
        }, $this->flechage->correspondants()->regles($sens === 'R' ? 'R' : 'D'));
    }

    /**
     * @param array<string, string> $etats
     *
     * @return list<array<string, mixed>>
     */
    private function regles(TableDecision $table, string $sens, array $etats, ?VarianteRegle $variante): array
    {
        $segments = SegmentsFlechage::segments($table);
        $lignes = [];
        foreach ($table->regles as $i => $r) {
            if ($variante !== null && $r->variante !== VarianteRegle::TOUTES && $r->variante !== $variante) {
                continue;
            }
            $lignes[] = $this->regle($table, $r, $segments[$i], $sens, $etats);
        }
        usort($lignes, static fn (array $a, array $b): int => $a['priorite'] <=> $b['priorite']);

        return $lignes;
    }

    /**
     * @param array<string, string> $etats
     *
     * @return array<string, mixed>
     */
    private function regle(TableDecision $table, RegleDecision $r, string $segment, string $sens, array $etats): array
    {
        $sortie = SegmentsFlechage::sortie($table, $r);
        $typeOperation = VocabulaireFlechage::estTypeOperation($table->code);
        $exclusion = $typeOperation && SegmentsFlechage::sortieExclue($sortie);
        $code = $sortie === '(vide)' ? '' : $sortie;

        return [
            'table' => $table->code,
            'type' => $table->code,
            'court' => VocabulaireFlechage::TYPES[$table->code]['court'] ?? VocabulaireFlechage::libelleTable($table->code),
            'cle' => (string) ($r->cle ?? sprintf('%05d', $r->priorite)),
            'priorite' => $r->priorite,
            'variante' => $r->variante->value,
            'segment' => $segment,
            'phrase' => PhraseRegleCalcul::phrase($table, $r, $segment),
            'note' => PhraseRegleCalcul::note($r),
            'code' => $code,
            'sortie' => PhraseRegleCalcul::sortieEnMots($table->code, $sortie),
            'libelle_code' => $typeOperation && !$exclusion ? $this->nomenclature->libelle($sens, $code) : null,
            'exclusion' => $exclusion,
            'etat' => $etats[(string) $r->cle] ?? 'en_vigueur',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reglages(\DateTimeImmutable $date, bool $avecBrouillon): array
    {
        $tables = [];
        foreach (array_keys(VocabulaireFlechage::REGLAGES) as $code) {
            // Table tenue par un référentiel : ses règles, sans version paramétrable.
            $vue = \in_array($code, OngletsFlechage::TABLES_REMPLACEES, true)
                ? ['table' => $this->lecteur->compilerPourDate($code, $date), 'etats' => [], 'en_vigueur' => null]
                : $this->tables->vue($code, $date, $avecBrouillon);
            $regles = [];
            if ($vue['table'] instanceof TableDecision) {
                foreach ($this->regles($vue['table'], 'D', $vue['etats'], $this->variantes->variante($date)) as $r) {
                    $r['titre'] = \in_array($code, ['TITRE_AB', 'TITRE_AVANCES'], true) ? $r['code'] : null;
                    $regles[] = $r;
                }
            }
            $tables[] = [
                'table' => $code,
                'libelle' => VocabulaireFlechage::REGLAGES[$code],
                // Tenue par le référentiel « Avances au budget » (grille des titres) : lecture seule ici.
                'modifiable' => false,
                'version' => $this->version($vue['en_vigueur']),
                'regles' => $regles,
            ];
        }

        $annee = (int) $date->format('Y');
        $exercice = $this->exerciceRepository->findByAnnee($annee);

        return [
            'tables' => $tables,
            'prefixe_ad' => [
                'annee' => $annee,
                'valeur' => $exercice instanceof Exercice ? $exercice->getPrefixeAd() : $annee % 100,
                'exercice_existe' => $exercice instanceof Exercice,
            ],
            'compat_excel' => $this->variantes->description($date),
        ];
    }

    /**
     * @return array{numero: int, date_effet: string}|null
     */
    private function version(?ReferentielVersion $v): ?array
    {
        return $v instanceof ReferentielVersion
            ? ['numero' => $v->getNumero(), 'date_effet' => $v->getDateEffet()->format('Y-m-d')]
            : null;
    }

    /**
     * @param list<array<string, mixed>>                $noeuds
     * @param array<string, list<array<string, mixed>>> $parCode
     *
     * @return list<array<string, mixed>>
     */
    private function avecRegles(array $noeuds, array $parCode): array
    {
        $out = [];
        foreach ($noeuds as $n) {
            $n['enfants'] = $this->avecRegles($n['enfants'], $parCode);
            $n['regles'] = $n['groupe'] ? [] : ($parCode[(string) $n['code']] ?? []);
            $out[] = $n;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $noeud
     */
    private function contientRegle(array $noeud): bool
    {
        if (($noeud['regles'] ?? []) !== []) {
            return true;
        }
        foreach ($noeud['enfants'] as $e) {
            if ($this->contientRegle($e)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $noeuds
     * @param array<string, true>        $codes
     */
    private function codesArbre(array $noeuds, array &$codes): void
    {
        foreach ($noeuds as $n) {
            $codes[(string) $n['code']] = true;
            $this->codesArbre($n['enfants'], $codes);
        }
    }
}
