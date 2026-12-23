<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DiffBrouillonCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OrdreReglesCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\PhraseRegleCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SaisieRegleTraduction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\VocabulaireFlechage;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Éditeur guidé de la page « Règles de fléchage » (Chef SOF) : écrit les règles dans le
 * brouillon des tables de décision (créé au besoin), à partir d'une saisie métier ; liste les
 * modifications en phrases ; abandonne ou publie tous les brouillons ensemble.
 */
final class RegleFlechageEditeurService
{
    public function __construct(
        private readonly TablesFlechageLecteur $tables,
        private readonly NomenclatureFlechageLecteur $nomenclature,
        private readonly ReferentielLecteur $lecteur,
        private readonly ReferentielVersionService $versions,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly SimulationFlechageService $simulation,
    ) {
    }

    /**
     * Applique une saisie (ou un changement de ligne) sans l'enregistrer : sa phrase, la règle
     * avant laquelle elle se place et, si demandé, son effet sur les cas de test et les
     * opérations réelles. Sans saisie ni changement : effet de tout le brouillon.
     *
     * @param array<string, mixed> $donnees {saisie?, modification?: {table, cle, code?, titre?}, effet?}
     *
     * @return array<string, mixed>
     */
    public function simuler(array $donnees, \DateTimeImmutable $date): array
    {
        $avecEffet = (bool) ($donnees['effet'] ?? true);
        $saisie = \is_array($donnees['saisie'] ?? null) ? $donnees['saisie'] : null;
        $modification = \is_array($donnees['modification'] ?? null) ? $donnees['modification'] : null;

        $out = $saisie !== null ? $this->apercu($saisie, $date) : [];
        if (!$avecEffet) {
            return $out;
        }

        $brouillons = [];
        foreach ($this->tables->brouillons() as $code => $b) {
            $brouillons[$code] = $this->tables->compilerBrouillon($b);
        }

        if ($saisie !== null) {
            $t = self::traduire($saisie);
            $this->nomenclature->validerDestination(VocabulaireFlechage::TYPES[$t['table']]['sens'], $t['code']);
            $base = $brouillons[$t['table']] ?? $this->tables->vue($t['table'], $date, false)['table'];
            if (!$base instanceof TableDecision) {
                throw new DonneesInvalidesException('Aucune règle en vigueur pour ce type d\'opération.');
            }
            $modifiees = [$t['table'] => self::avecRegle($base, $t['cellules'], $t['note'])];
            $avant = $brouillons;
        } elseif ($modification !== null) {
            $code = $this->tableModifiable((string) ($modification['table'] ?? ''));
            $base = $brouillons[$code] ?? $this->tables->vue($code, $date, false)['table'];
            if (!$base instanceof TableDecision) {
                throw new DonneesInvalidesException('Aucune règle en vigueur pour ce type d\'opération.');
            }
            $sortie = $code === 'TITRE_AB'
                ? (string) (int) ($modification['titre'] ?? 0)
                : trim((string) ($modification['code'] ?? ''));
            if ($code !== 'TITRE_AB') {
                $this->nomenclature->validerDestination(VocabulaireFlechage::TYPES[$code]['sens'] ?? 'D', $sortie);
            }
            $modifiees = [$code => self::avecSortie($base, (string) ($modification['cle'] ?? ''), $sortie)];
            $avant = $brouillons;
        } else {
            $modifiees = $brouillons;
            $avant = [];
        }

        $out['effet'] = $modifiees === []
            ? ['par_type' => [], 'operations' => null, 'sans_effet' => true]
            : $this->simulation->effet($avant, $modifiees, $date);

        return $out;
    }

    /**
     * Place une saisie sans rien écrire : sa phrase et la règle avant laquelle elle se range.
     * Le placement se fait sur le brouillon s'il existe, sinon sur la version en vigueur.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, mixed>
     */
    public function apercu(array $saisie, \DateTimeImmutable $date): array
    {
        // Aperçu possible avant le choix de la ligne SROT.
        $sansLigne = trim((string) ($saisie['code'] ?? '')) === '';
        $t = self::traduire($sansLigne ? ['code' => '?'] + $saisie : $saisie);
        if ($sansLigne) {
            $t['code'] = '';
        }
        $sens = VocabulaireFlechage::TYPES[$t['table']]['sens'];
        $table = $this->tableDeTravail($t['table'], $date);
        $place = $table instanceof TableDecision
            ? OrdreReglesCalcul::placer($table, self::sansSortie($t['cellules']))
            : ['priorite' => null, 'avant' => null, 'plus_generale' => false];

        return [
            'table' => $t['table'],
            'phrase' => $this->phraseSaisie($t['table'], $t['cellules'], $table),
            'code' => $t['code'],
            'libelle_code' => $t['code'] !== '' ? $this->nomenclature->libelle($sens, $t['code']) : null,
            'placee_avant' => $this->placeeAvant($table, $place),
        ];
    }

    /**
     * Table « après » : la règle saisie ajoutée à sa place (en mémoire).
     *
     * @param array<string, string> $cellules
     */
    public static function avecRegle(TableDecision $table, array $cellules, ?string $note): TableDecision
    {
        $conditions = self::sansSortie($cellules);
        $place = OrdreReglesCalcul::placer($table, $conditions);
        if ($place['priorite'] === null) {
            $nouvelles = OrdreReglesCalcul::renumeroter($table->regles);
            $regles = array_map(
                static fn (RegleDecision $r): RegleDecision => isset($nouvelles[(string) $r->cle])
                    ? new RegleDecision($nouvelles[(string) $r->cle], $r->variante, $r->cellules, $r->motif, sprintf('%05d', $nouvelles[(string) $r->cle]))
                    : $r,
                $table->regles,
            );
            $table = new TableDecision($table->code, $table->colonnes, $regles, $table->versionId);
            $place = OrdreReglesCalcul::placer($table, $conditions);
        }
        $priorite = (int) $place['priorite'];

        return new TableDecision(
            $table->code,
            $table->colonnes,
            [...$table->regles, new RegleDecision($priorite, VarianteRegle::TOUTES, $cellules, $note, sprintf('%05d', $priorite))],
            $table->versionId,
        );
    }

    /**
     * Table « après » : la sortie d'une règle (et de sa sœur de variante) remplacée (en mémoire).
     */
    public static function avecSortie(TableDecision $table, string $cle, string $sortie): TableDecision
    {
        $colonne = SegmentsFlechage::colonneSortie($table);
        $cible = null;
        foreach ($table->regles as $r) {
            if ((string) $r->cle === $cle) {
                $cible = $r;
            }
        }
        if (!$cible instanceof RegleDecision) {
            throw new DonneesInvalidesException('Cette règle n\'existe plus : rechargez la page.');
        }
        $regles = [];
        foreach ($table->regles as $r) {
            $soeur = $r !== $cible && $cible->variante !== VarianteRegle::TOUTES && $r->variante !== VarianteRegle::TOUTES
                && $r->variante !== $cible->variante && abs($r->priorite - $cible->priorite) < 10;
            if ($r === $cible || $soeur) {
                $cellules = $r->cellules;
                $cellules[$colonne] = $sortie;
                $r = new RegleDecision($r->priorite, $r->variante, $cellules, $r->motif, $r->cle);
            }
            $regles[] = $r;
        }

        return new TableDecision($table->code, $table->colonnes, $regles, $table->versionId);
    }

    /**
     * Ajoute une règle au brouillon de la table du type d'opération.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, mixed>
     */
    public function ajouter(array $saisie, \DateTimeImmutable $date, ?Utilisateur $auteur): array
    {
        $t = self::traduire($saisie);
        $sens = VocabulaireFlechage::TYPES[$t['table']]['sens'];
        $this->nomenclature->validerDestination($sens, $t['code']);

        $brouillon = $this->brouillonDe($t['table'], $date, $auteur);
        $table = $this->tables->compilerBrouillon($brouillon);
        $conditions = self::sansSortie($t['cellules']);
        $signature = DiffBrouillonCalcul::signature($table, new RegleDecision(0, VarianteRegle::TOUTES, $conditions));
        foreach ($table->regles as $r) {
            if (DiffBrouillonCalcul::signature($table, $r) === $signature) {
                throw new DonneesInvalidesException(sprintf(
                    'Une règle existe déjà pour ces opérations : « %s ». Changez plutôt sa ligne SROT.',
                    PhraseRegleCalcul::phrase($table, $r, SegmentsFlechage::segmentNouvelle($t['table'], $conditions)),
                ));
            }
        }

        $place = OrdreReglesCalcul::placer($table, $conditions);
        if ($place['priorite'] === null) {
            $this->renumeroter($brouillon, $table);
            $table = $this->tables->compilerBrouillon($brouillon);
            $place = OrdreReglesCalcul::placer($table, $conditions);
        }

        $ligne = $this->versions->enregistrerLigne($brouillon, [
            'priorite' => (int) $place['priorite'],
            'variante' => VarianteRegle::TOUTES->value,
            'valeurs' => $this->cellulesCompletes($brouillon, $t['cellules']),
            'motif' => $t['note'],
        ]);

        $table = $this->tables->compilerBrouillon($brouillon);

        return [
            'regle' => $this->decrire($table, $ligne->getCle(), $sens),
            'placee_avant' => $this->placeeAvant($table, $place),
            'etat' => $this->tables->etat($date),
        ];
    }

    /**
     * Change la ligne SROT (ou le titre pour TITRE_AB) et la note d'une règle, dans le
     * brouillon (créé au besoin). La règle sœur d'une paire de variantes suit.
     *
     * @param array<string, mixed> $donnees {code?, titre?, note?}
     *
     * @return array<string, mixed>
     */
    public function modifier(string $code, string $cle, array $donnees, \DateTimeImmutable $date, ?Utilisateur $auteur): array
    {
        $code = $this->tableModifiable($code);
        $sens = VocabulaireFlechage::TYPES[$code]['sens'] ?? 'D';
        $nouveauCode = isset($donnees['code']) ? trim((string) $donnees['code']) : null;
        $titre = isset($donnees['titre']) && $donnees['titre'] !== '' ? (int) $donnees['titre'] : null;
        if ($code === 'TITRE_AB') {
            if ($titre === null || ($titre !== 0 && !isset(VocabulaireFlechage::TITRES[$titre]))) {
                throw new DonneesInvalidesException('Choisissez le titre budgétaire (1 à 6, ou sans titre).');
            }
        } elseif ($nouveauCode !== null && $nouveauCode !== '') {
            $this->nomenclature->validerDestination($sens, $nouveauCode);
        } elseif (!\array_key_exists('note', $donnees)) {
            throw new DonneesInvalidesException('Choisissez la ligne SROT.');
        }

        $brouillon = $this->brouillonDe($code, $date, $auteur);
        $ligne = $this->ligneRepository->findOneParCle($brouillon, $cle)
            ?? throw new DonneesInvalidesException('Cette règle n\'existe plus dans le brouillon : rechargez la page.');

        $table = $this->tables->compilerBrouillon($brouillon);
        $colonneSortie = SegmentsFlechage::colonneSortie($table);
        $cibles = [$ligne, ...$this->soeurs($brouillon, $ligne)];
        foreach ($cibles as $cible) {
            $valeurs = $cible->getValeurs();
            if ($code === 'TITRE_AB') {
                $valeurs[$colonneSortie] = (string) $titre;
            } elseif ($nouveauCode !== null && $nouveauCode !== '') {
                $valeurs[$colonneSortie] = $nouveauCode;
            }
            $modif = ['valeurs' => $valeurs, 'priorite' => $cible->getPriorite()];
            if ($cible === $ligne && \array_key_exists('note', $donnees)) {
                $modif['motif'] = (string) ($donnees['note'] ?? '');
            }
            $this->versions->modifierLigne($brouillon, $cible->getCle(), $modif);
        }

        $table = $this->tables->compilerBrouillon($brouillon);

        return [
            'regle' => $this->decrire($table, $cle, $sens),
            'etat' => $this->tables->etat($date),
        ];
    }

    /**
     * Retire une règle ajoutée dans le brouillon. Un brouillon redevenu identique à la version
     * publiée est abandonné.
     *
     * @return array<string, mixed>
     */
    public function retirer(string $code, string $cle, \DateTimeImmutable $date, ?Utilisateur $auteur): array
    {
        $code = $this->tableModifiable($code);
        $brouillon = $this->tables->brouillons()[$code]
            ?? throw new DonneesInvalidesException('Aucun brouillon pour ce type d\'opération.');
        $table = $this->tables->compilerBrouillon($brouillon);
        $base = $this->versionRepository->dernierePubliee($brouillon->getReferentiel());
        $etats = DiffBrouillonCalcul::etats($base instanceof ReferentielVersion ? $this->lecteur->compiler($base) : null, $table);
        if (($etats[$cle] ?? null) !== 'ajoutee') {
            throw new DonneesInvalidesException('Seules les règles ajoutées dans le brouillon peuvent être retirées.');
        }

        $this->versions->retirerLigne($brouillon, $cle);
        $table = $this->tables->compilerBrouillon($brouillon);
        if (DiffBrouillonCalcul::diff($base instanceof ReferentielVersion ? $this->lecteur->compiler($base) : null, $table) === []) {
            $this->versions->supprimerBrouillon($brouillon, $auteur);
        }

        return ['etat' => $this->tables->etat($date)];
    }

    /**
     * Modifications des brouillons, en phrases.
     *
     * @return array<string, mixed>
     */
    public function lister(\DateTimeImmutable $date): array
    {
        $brouillons = $this->tables->brouillons();
        if ($brouillons === []) {
            return ['brouillon' => null];
        }

        $tables = [];
        $modifications = [];
        foreach ($brouillons as $code => $b) {
            $table = $this->tables->compilerBrouillon($b);
            $base = $this->versionRepository->dernierePubliee($b->getReferentiel());
            $tableBase = $base instanceof ReferentielVersion ? $this->lecteur->compiler($base) : null;
            $sens = VocabulaireFlechage::TYPES[$code]['sens'] ?? 'D';
            foreach (DiffBrouillonCalcul::diff($tableBase, $table) as $d) {
                $modifications[] = $this->modification($code, $sens, $d, $tableBase, $table);
            }
            $tables[] = [
                'table' => $code,
                'libelle' => VocabulaireFlechage::libelleTable($code),
                'numero' => $b->getNumero(),
                'date_effet' => $b->getDateEffet()->format('Y-m-d'),
                'base' => $base instanceof ReferentielVersion ? $base->getNumero() : null,
            ];
        }

        return [
            'brouillon' => [
                'tables' => $tables,
                'modifications' => $modifications,
                'nombre' => \count($modifications),
                'date_effet_proposee' => self::datePropose($date)->format('Y-m-d'),
            ],
        ];
    }

    /**
     * « Tout annuler » : supprime les brouillons des 8 tables de fléchage.
     */
    public function annuler(?Utilisateur $auteur): int
    {
        $n = 0;
        foreach ($this->tables->brouillons() as $b) {
            $this->versions->supprimerBrouillon($b, $auteur);
            ++$n;
        }

        return $n;
    }

    /**
     * Publie tous les brouillons ensemble, à la même date d'effet, avec le motif.
     *
     * @return array<string, mixed>
     */
    public function publier(string $dateEffet, string $motif, ?Utilisateur $auteur): array
    {
        $motif = trim($motif);
        if ($motif === '') {
            throw new DonneesInvalidesException('Indiquez le motif de la modification.');
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', trim($dateEffet));
        if (!$date instanceof \DateTimeImmutable) {
            throw new DonneesInvalidesException('Indiquez la date à partir de laquelle les règles s\'appliquent.');
        }
        $brouillons = $this->tables->brouillons();
        if ($brouillons === []) {
            throw new DonneesInvalidesException('Aucune modification à publier.');
        }
        foreach ($brouillons as $b) {
            $derniere = $this->versionRepository->dernierePubliee($b->getReferentiel());
            if ($derniere instanceof ReferentielVersion && $date < $derniere->getDateEffet()) {
                throw new DonneesInvalidesException(sprintf(
                    'La date doit être au %s ou après : les règles « %s » en vigueur datent de ce jour.',
                    $derniere->getDateEffet()->format('d/m/Y'),
                    VocabulaireFlechage::libelleTable($b->getReferentiel()->getCode()),
                ));
            }
        }

        $versions = array_values($brouillons);
        $publiees = $this->versions->publierEnsemble(
            $versions,
            $date,
            $auteur,
            $motif,
            function () use ($versions): void {
                foreach ($versions as $b) {
                    $this->renumeroter($b, $this->tables->compilerBrouillon($b));
                }
            },
        );
        $this->lecteur->viderCache();

        return [
            'date_effet' => $date->format('Y-m-d'),
            'publie' => array_map(
                static fn (ReferentielVersion $v): array => ['table' => $v->getReferentiel()->getCode(), 'numero' => $v->getNumero()],
                $publiees,
            ),
        ];
    }

    /** Date d'effet proposée : le 1er jour du mois qui suit la date de référence. */
    public static function datePropose(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->modify('first day of next month')->setTime(0, 0);
    }

    /**
     * Brouillon de la table : celui en cours, sinon un nouveau, copié de la dernière version
     * publiée.
     */
    private function brouillonDe(string $code, \DateTimeImmutable $date, ?Utilisateur $auteur): ReferentielVersion
    {
        $brouillon = $this->tables->brouillons()[$code] ?? null;
        if ($brouillon instanceof ReferentielVersion) {
            return $brouillon;
        }

        return $this->versions->creerBrouillon(
            $this->lecteur->referentiel($code),
            self::datePropose($date),
            null,
            null,
            $auteur,
        );
    }

    /** Table où placer une saisie : brouillon s'il existe, sinon version en vigueur. */
    private function tableDeTravail(string $code, \DateTimeImmutable $date): ?TableDecision
    {
        $brouillon = $this->tables->brouillons()[$code] ?? null;
        if ($brouillon instanceof ReferentielVersion) {
            return $this->tables->compilerBrouillon($brouillon);
        }
        $vue = $this->tables->vue($code, $date, false);

        return $vue['table'];
    }

    private function renumeroter(ReferentielVersion $brouillon, TableDecision $table): void
    {
        foreach (OrdreReglesCalcul::renumeroter($table->regles) as $cle => $priorite) {
            $ligne = $this->ligneRepository->findOneParCle($brouillon, $cle);
            if ($ligne instanceof ReferentielLigne) {
                $this->versions->modifierLigne($brouillon, $cle, ['valeurs' => $ligne->getValeurs(), 'priorite' => $priorite]);
            }
        }
        $this->lecteur->viderCache();
    }

    /**
     * Règles de variante qui partagent la place d'une règle (COMPAT 340 / CORRIGEE 341).
     *
     * @return list<ReferentielLigne>
     */
    private function soeurs(ReferentielVersion $brouillon, ReferentielLigne $ligne): array
    {
        if ($ligne->getVariante() === VarianteRegle::TOUTES) {
            return [];
        }
        $out = [];
        foreach ($this->ligneRepository->listerPourVersion($brouillon, false) as $autre) {
            if ($autre !== $ligne
                && $autre->getVariante() !== VarianteRegle::TOUTES
                && $autre->getVariante() !== $ligne->getVariante()
                && abs(($autre->getPriorite() ?? 0) - ($ligne->getPriorite() ?? 0)) < 10) {
                $out[] = $autre;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{table: string, cellules: array<string, string>, code: string, note: ?string}
     */
    private static function traduire(array $saisie): array
    {
        self::refuserTableRemplacee((string) ($saisie['type'] ?? ''));

        return SaisieRegleTraduction::traduire($saisie);
    }

    private static function refuserTableRemplacee(string $code): void
    {
        $code = strtoupper(trim($code));
        if (\in_array($code, OngletsFlechage::TABLES_REMPLACEES, true)) {
            throw new DonneesInvalidesException(sprintf('Ces règles se modifient dans %s.', OngletsFlechage::REFERENTIEL_DES_TABLES_REMPLACEES[$code]));
        }
    }

    private function tableModifiable(string $code): string
    {
        $code = strtoupper(trim($code));
        self::refuserTableRemplacee($code);
        if (!\in_array($code, OngletsFlechage::TABLES, true)
            || (!VocabulaireFlechage::estTypeOperation($code) && $code !== 'TITRE_AB')) {
            throw new DonneesInvalidesException('Cette table ne se modifie pas depuis cette page.');
        }

        return $code;
    }

    /**
     * Cellules de toutes les colonnes de la table (vides hors saisie).
     *
     * @param array<string, string> $cellules
     *
     * @return array<string, string>
     */
    private function cellulesCompletes(ReferentielVersion $version, array $cellules): array
    {
        $out = [];
        foreach ($this->colonneRepository->listerPourReferentiel($version->getReferentiel(), $version->getDateEffet()) as $col) {
            $out[$col->getCode()] = $cellules[$col->getCode()] ?? '';
        }

        return $out;
    }

    /**
     * @param array<string, string> $cellules
     *
     * @return array<string, string>
     */
    private static function sansSortie(array $cellules): array
    {
        unset($cellules['CODE']);

        return array_filter($cellules, static fn (string $v): bool => $v !== '');
    }

    /**
     * @param array<string, string> $cellules
     */
    private function phraseSaisie(string $code, array $cellules, ?TableDecision $table): string
    {
        $colonnes = $table?->colonnes ?? [];
        $tableSeule = new TableDecision($code, $colonnes, []);
        $conditions = self::sansSortie($cellules);
        $regle = new RegleDecision(0, VarianteRegle::TOUTES, $conditions);

        return PhraseRegleCalcul::phrase($tableSeule, $regle, SegmentsFlechage::segmentNouvelle($code, $conditions));
    }

    /**
     * @param array{priorite: ?int, avant: ?RegleDecision, plus_generale: bool} $place
     *
     * @return array{phrase: string, plus_generale: bool}|null
     */
    private function placeeAvant(?TableDecision $table, array $place): ?array
    {
        if (!$table instanceof TableDecision || !$place['avant'] instanceof RegleDecision) {
            return null;
        }
        $segments = SegmentsFlechage::segments($table);
        foreach ($table->regles as $i => $r) {
            if ($r->priorite === $place['avant']->priorite) {
                return [
                    'phrase' => PhraseRegleCalcul::phrase($table, $r, $segments[$i]),
                    'plus_generale' => $place['plus_generale'],
                ];
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decrire(TableDecision $table, string $cle, string $sens): ?array
    {
        $segments = SegmentsFlechage::segments($table);
        foreach ($table->regles as $i => $r) {
            if ((string) $r->cle !== $cle) {
                continue;
            }
            $sortie = SegmentsFlechage::sortie($table, $r);

            return [
                'table' => $table->code,
                'cle' => $cle,
                'priorite' => $r->priorite,
                'phrase' => PhraseRegleCalcul::phrase($table, $r, $segments[$i]),
                'note' => PhraseRegleCalcul::note($r),
                'code' => $sortie,
                'sortie' => PhraseRegleCalcul::sortieEnMots($table->code, $sortie),
                'libelle_code' => VocabulaireFlechage::estTypeOperation($table->code)
                    ? $this->nomenclature->libelle($sens, $sortie)
                    : null,
            ];
        }

        return null;
    }

    /**
     * @param array{nature: string, avant: ?RegleDecision, apres: ?RegleDecision} $d
     *
     * @return array<string, mixed>
     */
    private function modification(string $code, string $sens, array $d, ?TableDecision $base, TableDecision $brouillon): array
    {
        $regle = $d['apres'] ?? $d['avant'];
        $table = $d['apres'] !== null ? $brouillon : ($base ?? $brouillon);
        $segment = $this->segmentDe($table, $regle);
        $phrase = PhraseRegleCalcul::phrase($table, $regle, $segment);
        $sortieApres = $d['apres'] !== null ? SegmentsFlechage::sortie($brouillon, $d['apres']) : null;
        $sortieAvant = $d['avant'] !== null && $base !== null ? SegmentsFlechage::sortie($base, $d['avant']) : null;

        $texte = match ($d['nature']) {
            DiffBrouillonCalcul::AJOUT => sprintf('Ajout : %s → %s', $phrase, $this->sortieLisible($code, $sens, (string) $sortieApres)),
            DiffBrouillonCalcul::RETRAIT => sprintf('Retrait : %s → %s', $phrase, $this->sortieLisible($code, $sens, (string) $sortieAvant)),
            DiffBrouillonCalcul::CHANGEMENT => sprintf(
                'Changement : %s : %s → %s',
                $phrase,
                $this->sortieLisible($code, $sens, (string) $sortieAvant),
                $this->sortieLisible($code, $sens, (string) $sortieApres),
            ),
            default => sprintf('Note modifiée : %s', $phrase),
        };

        return [
            'table' => $code,
            'type' => VocabulaireFlechage::libelleTable($code),
            'nature' => $d['nature'],
            'cle' => $d['apres']?->cle,
            'phrase' => $texte,
        ];
    }

    private function sortieLisible(string $code, string $sens, string $sortie): string
    {
        $mots = PhraseRegleCalcul::sortieEnMots($code, $sortie);
        if (!VocabulaireFlechage::estTypeOperation($code) || SegmentsFlechage::sortieExclue($sortie)) {
            return $mots;
        }
        $libelle = $this->nomenclature->libelle($sens, $sortie);

        return $libelle !== null ? $mots.' · '.$libelle : $mots;
    }

    private function segmentDe(TableDecision $table, RegleDecision $regle): string
    {
        $segments = SegmentsFlechage::segments($table);
        foreach ($table->regles as $i => $r) {
            if ($r === $regle) {
                return $segments[$i];
            }
        }

        return SegmentsFlechage::PRINCIPAL;
    }
}
