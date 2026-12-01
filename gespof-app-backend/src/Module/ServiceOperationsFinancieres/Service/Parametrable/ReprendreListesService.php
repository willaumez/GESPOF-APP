<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service\Parametrable;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Support\ComptesExtractionSeed;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\CatalogueListesSof;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\CompositionNomenclature;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reprise idempotente des référentiels LISTE / MODELE_GRILLE (lot 3).
 */
class ReprendreListesService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connection,
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielVersionService $versionService,
    ) {
    }

    /**
     * @return array{crees: int, modifies: int, ignores: int, details: list<string>, referentiels: array<string, array{lignes: int}>}
     */
    public function reprendre(string $dossierListes, bool $sansPublication = false): array
    {
        $this->resyncSequences();

        $rapport = [
            'crees' => 0,
            'modifies' => 0,
            'ignores' => 0,
            'details' => [],
            'referentiels' => [],
        ];

        foreach (CatalogueListesSof::tous() as $def) {
            $ref = $this->assurerReferentiel($def, $rapport);
            $this->assurerColonnes($ref, $def, $rapport);
            $lignes = $this->construireLignes($def, $dossierListes);
            $nb = $this->assurerVersion($ref, $lignes, $sansPublication, $rapport);
            $rapport['referentiels'][$def['code']] = ['lignes' => $nb];
        }

        $this->em->flush();

        return $rapport;
    }

    /**
     * @param array<string, mixed> $def
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>} $rapport
     */
    private function assurerReferentiel(array $def, array &$rapport): Referentiel
    {
        $code = (string) $def['code'];
        $existant = $this->referentielRepository->findOneByCode($code);
        if ($existant instanceof Referentiel) {
            $mod = false;
            if ($existant->getLibelle() !== $def['libelle']) {
                $existant->setLibelle((string) $def['libelle']);
                $mod = true;
            }
            if ($existant->getColonnesCle() !== $def['colonnes_cle']) {
                $existant->setColonnesCle($def['colonnes_cle']);
                $mod = true;
            }
            $parEx = (bool) ($def['par_exercice'] ?? false);
            if ($existant->isParExercice() !== $parEx) {
                $existant->setParExercice($parEx);
                $mod = true;
            }
            if ($mod) {
                ++$rapport['modifies'];
                $rapport['details'][] = "referentiel modifie $code";
            } else {
                ++$rapport['ignores'];
            }

            return $existant;
        }

        /** @var NatureReferentiel $nature */
        $nature = $def['nature'];
        $ref = new Referentiel($code, (string) $def['libelle'], $nature);
        $ref->setColonnesCle($def['colonnes_cle']);
        $ref->setParExercice((bool) ($def['par_exercice'] ?? false));
        $ref->setSourceOrigine('listes/lot3');
        $this->em->persist($ref);
        ++$rapport['crees'];
        $rapport['details'][] = "referentiel cree $code";

        return $ref;
    }

    /**
     * @param array<string, mixed> $def
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>} $rapport
     */
    private function assurerColonnes(Referentiel $ref, array $def, array &$rapport): void
    {
        foreach ($def['colonnes'] as $c) {
            $col = $this->colonneRepository->findOneParCode($ref, $c['code']);
            if ($col === null) {
                $col = new ReferentielColonne($ref, $c['code'], $c['libelle'], $c['type'], $c['role']);
                $col->setSysteme((bool) ($c['systeme'] ?? false));
                $col->setObligatoire((bool) ($c['obligatoire'] ?? false));
                $col->setValeursAutorisees($c['valeurs_autorisees'] ?? null);
                $this->em->persist($col);
                ++$rapport['crees'];
                $rapport['details'][] = sprintf('colonne cree %s.%s', $ref->getCode(), $c['code']);
                continue;
            }
            $mod = false;
            if ($col->getLibelle() !== $c['libelle'] && !$col->isSysteme()) {
                $col->setLibelle($c['libelle']);
                $mod = true;
            } elseif ($col->isSysteme() && $col->getLibelle() !== $c['libelle']) {
                $col->setLibelle($c['libelle']);
                $mod = true;
            }
            if ($mod) {
                ++$rapport['modifies'];
            } else {
                ++$rapport['ignores'];
            }
        }
        $this->em->flush();
    }

    /**
     * @param array<string, mixed> $def
     *
     * @return list<array{cle: string, valeurs: array<string, mixed>, libelle?: ?string}>
     */
    private function construireLignes(array $def, string $dossier): array
    {
        return match ($def['code']) {
            'PARAMETRES_EXERCICE' => $this->lignesParametres(),
            'SOURCES_ATTENDUES' => $this->lignesSources(),
            'CODES_TOFE' => $this->lignesCodesTofe($dossier),
            'COMPTES_EXTRACTION' => $this->lignesComptesExtraction($dossier),
            'TYPES_RECETTE_PETROLIERE' => $this->lignesTypesPetrole(),
            'EXCLUSIONS_RAP' => $this->lignesExclusionsRap(),
            'NOMENCLATURE_RECETTES' => $this->lignesNomenclatureRecettes($dossier, (string) $def['fichier']),
            'NOMENCLATURE_DEPENSES' => $this->lignesNomenclatureDepenses($dossier, (string) $def['fichier']),
            'SOCIETES_PETROLIERES' => $this->lignesSocietes($dossier, (string) $def['fichier']),
            'POSTES_COMPTABLES' => $this->lignesPostes($dossier, (string) $def['fichier']),
            'FICHE_DEPOTS_LIGNES' => $this->lignesFicheDepots($dossier, (string) $def['fichier']),
            'TAUX_AFFECTATION' => $this->lignesTaux($dossier, (string) $def['fichier']),
            'IMPUTATIONS_DEPENSES_MANUELLES' => $this->lignesImputations($dossier, (string) $def['fichier']),
            'PREVISIONS_RECETTES_LIGNES' => $this->lignesPrevisions($dossier, (string) $def['fichier']),
            'PLANS_EXERCICE_LIGNES' => $this->lignesPlans($dossier, (string) $def['fichier']),
            'NATURES_LF_RECETTES' => $this->lignesNaturesLf($dossier, (string) $def['fichier']),
            'LF_FINANCEMENT_STRUCTURE' => $this->lignesLfFinancement($dossier, (string) $def['fichier']),
            'POINTS_ATTENTION' => $this->lignesCsvCatalogue($dossier, (string) $def['fichier'], $def['colonnes_cle'], $def['colonnes']),
            'EXEC_TITRES',
            'EXEC_GRANDES_NATURES',
            'EXEC_MISSIONS',
            'EXEC_IMPUTATIONS_MANUELLES',
            'EXEC_BLOCS',
            'EXEC_NATURES_REGLES',
            'EXEC_CATEGORIES_REGLES' => $this->lignesCsvCatalogue(
                $dossier,
                (string) $def['fichier'],
                $def['colonnes_cle'],
                $def['colonnes'],
            ),
            default => [],
        };
    }

    /**
     * @param list<array{cle: string, valeurs: array<string, mixed>, libelle?: ?string}> $lignes
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>} $rapport
     */
    private function assurerVersion(Referentiel $ref, array $lignes, bool $sansPublication, array &$rapport): int
    {
        $dateEffet = new \DateTimeImmutable('2025-01-01');
        $lignesTmp = [];
        foreach ($lignes as $i => $row) {
            $tmp = new ReferentielLigne(
                new ReferentielVersion($ref, 0, $dateEffet),
                $row['cle'],
                $row['valeurs'],
            );
            $tmp->setOrdre($i);
            $tmp->setLibelle($row['libelle'] ?? null);
            $lignesTmp[] = $tmp;
        }
        $empreinte = ReferentielLecteur::calculerEmpreinte(
            new ReferentielVersion($ref, 0, $dateEffet),
            $lignesTmp,
        );

        $derniere = $this->versionRepository->dernierePubliee($ref);
        if ($derniere !== null && $derniere->getEmpreinte() === $empreinte) {
            ++$rapport['ignores'];
            $rapport['details'][] = sprintf('version identique %s', $ref->getCode());

            return \count($lignes);
        }

        $brouillon = $this->versionRepository->findBrouillon($ref);
        if ($brouillon !== null) {
            $this->em->remove($brouillon);
            $this->em->flush();
        }

        $version = new ReferentielVersion(
            $ref,
            $this->versionRepository->prochainNumero($ref),
            $derniere === null ? $dateEffet : new \DateTimeImmutable('today'),
            StatutVersionReferentiel::BROUILLON,
        );
        if ($ref->isParExercice()) {
            $version->setExerciceAnnee(2025);
        }
        $this->em->persist($version);
        ++$rapport['crees'];

        foreach ($lignes as $i => $row) {
            $ligne = new ReferentielLigne($version, $row['cle'], $row['valeurs']);
            $ligne->setLibelle($row['libelle'] ?? null);
            $ligne->setOrdre($i);
            $version->addLigne($ligne);
        }
        $this->em->flush();

        if ($sansPublication) {
            $rapport['details'][] = sprintf('version brouillon %s #%d', $ref->getCode(), $version->getNumero());

            return \count($lignes);
        }

        if ($ref->getCode() === 'TAUX_AFFECTATION') {
            $this->assertTauxSommeUn($lignes, $rapport);
        }
        $publiee = $this->versionService->publier($version, null, 'Reprise listes lot 3');
        $rapport['details'][] = sprintf(
            'version publiee %s #%d empreinte %s',
            $ref->getCode(),
            $publiee->getNumero(),
            $publiee->getEmpreinte(),
        );
        ++$rapport['modifies'];

        return \count($lignes);
    }

    /**
     * @param list<array{cle: string, valeurs: array<string, mixed>}> $lignes
     * @param array{details: list<string>} $rapport
     */
    private function assertTauxSommeUn(array $lignes, array &$rapport): void
    {
        $parCode = [];
        foreach ($lignes as $row) {
            $role = (string) ($row['valeurs']['ROLE'] ?? '');
            if (str_contains(mb_strtoupper($role), 'SOUS')) {
                continue;
            }
            $code = trim((string) ($row['valeurs']['CODE_RECETTE'] ?? ''));
            if ($code === '') {
                $rapport['details'][] = 'taux: ligne sans code_recette (signalé)';
                continue;
            }
            $taux = CompositionNomenclature::normaliserMontant($row['valeurs']['TAUX'] ?? '0');
            $parCode[$code] = bcadd($parCode[$code] ?? '0', $taux, 6);
        }
        foreach ($parCode as $code => $somme) {
            if (\in_array($code, ['313', '314'], true)) {
                $rapport['details'][] = "taux: code $code sans contrainte (signalé)";
                continue;
            }
            if (bccomp($somme, '1.000000', 6) !== 0) {
                // À la reprise initiale on signale ; la publication de brouillon métier refusera.
                $rapport['details'][] = sprintf('taux: somme code %s = %s (attendu 1)', $code, $somme);
            }
        }
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesParametres(): array
    {
        $rows = [
            ['PARAMETRE' => 'compat_excel', 'VALEUR' => 'true', 'TYPE' => 'booleen'],
            ['PARAMETRE' => 'jour_fictif_interets', 'VALEUR' => '15', 'TYPE' => 'entier'],
            ['PARAMETRE' => 'jour_fictif_solde', 'VALEUR' => '25', 'TYPE' => 'entier'],
            ['PARAMETRE' => 'jour_fictif_pensions', 'VALEUR' => '28', 'TYPE' => 'entier'],
            ['PARAMETRE' => 'rmp_assala_usd', 'VALEUR' => '3000000', 'TYPE' => 'entier'],
            ['PARAMETRE' => 'exec_categ_reglement', 'VALEUR' => 'REG', 'TYPE' => 'texte'],
            ['PARAMETRE' => 'exec_titre2_courant', 'VALEUR' => 'classeur', 'TYPE' => 'texte'],
            ['PARAMETRE' => 'exec_titre2_natures_conservees', 'VALEUR' => '669,663,661103,661107', 'TYPE' => 'texte'],
            ['PARAMETRE' => 'exec_tri_missions', 'VALEUR' => 'texte', 'TYPE' => 'texte'],
            ['PARAMETRE' => 'exec_missions_sans_activite', 'VALEUR' => 'false', 'TYPE' => 'booleen'],
            ['PARAMETRE' => 'exec_grouper_par_budget', 'VALEUR' => 'false', 'TYPE' => 'booleen'],
            ['PARAMETRE' => 'exec_taille_page', 'VALEUR' => '50', 'TYPE' => 'entier'],
            ['PARAMETRE' => 'exec_unite_affichage', 'VALEUR' => '1', 'TYPE' => 'entier'],
        ];

        return array_map(static fn (array $v): array => ['cle' => $v['PARAMETRE'], 'valeurs' => $v], $rows);
    }

    /**
     * Charge un CSV catalogue : en-têtes = codes colonnes (insensible à la casse).
     *
     * @param list<string>             $colonnesCle
     * @param list<array<string, mixed>> $colonnesDef
     *
     * @return list<array{cle: string, valeurs: array<string, mixed>, libelle?: ?string}>
     */
    private function lignesCsvCatalogue(
        string $dossier,
        string $fichier,
        array $colonnesCle,
        array $colonnesDef,
    ): array {
        $codes = [];
        foreach ($colonnesDef as $col) {
            $codes[] = (string) $col['code'];
        }
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $valeurs = [];
            $vide = true;
            foreach ($codes as $code) {
                $brut = $row[mb_strtolower($code)] ?? null;
                if ($brut === null || trim((string) $brut) === '') {
                    $valeurs[$code] = '';
                    continue;
                }
                $vide = false;
                $valeurs[$code] = trim((string) $brut);
            }
            if ($vide) {
                continue;
            }
            $parts = [];
            foreach ($colonnesCle as $cleCol) {
                $parts[] = (string) ($valeurs[$cleCol] ?? '');
            }
            $cle = implode('|', $parts);
            if ($cle === '' || $cle === '|') {
                continue;
            }
            $item = ['cle' => $cle, 'valeurs' => $valeurs];
            if (isset($valeurs['LIBELLE']) && $valeurs['LIBELLE'] !== '') {
                $item['libelle'] = $valeurs['LIBELLE'];
            }
            $out[] = $item;
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesSources(): array
    {
        // PAGE = id page cycle mensuel ; MODE_CUMUL = CUMUL_EXERCICE | MENSUEL (lot 5 / E-03).
        $sources = [
            ['SOURCE' => 'DC_REGLEMENTS', 'FORMAT' => 'F2', 'PAGE' => 'depenses-reglements', 'MODE_CUMUL' => 'CUMUL_EXERCICE', 'SERVICE_FOURNISSEUR' => 'DC', 'OBLIGATOIRE' => 'vrai', 'PERIODICITE' => 'mensuelle'],
            ['SOURCE' => 'IG_AVANCES', 'FORMAT' => 'F1', 'PAGE' => 'depenses-avances', 'MODE_CUMUL' => 'CUMUL_EXERCICE', 'SERVICE_FOURNISSEUR' => 'IG', 'OBLIGATOIRE' => 'vrai', 'PERIODICITE' => 'mensuelle'],
            ['SOURCE' => 'IG_CREDITS_DELEGUES', 'FORMAT' => 'F1', 'PAGE' => 'depenses-credits-delegues', 'MODE_CUMUL' => 'CUMUL_EXERCICE', 'SERVICE_FOURNISSEUR' => 'IG', 'OBLIGATOIRE' => 'vrai', 'PERIODICITE' => 'mensuelle'],
            ['SOURCE' => 'CORRESPONDANTS', 'FORMAT' => 'F10', 'PAGE' => 'correspondants', 'MODE_CUMUL' => 'MENSUEL', 'SERVICE_FOURNISSEUR' => 'DSI', 'OBLIGATOIRE' => 'faux', 'PERIODICITE' => 'mensuelle'],
            ['SOURCE' => 'DOUANES', 'FORMAT' => 'F1', 'PAGE' => 'recettes-douanieres', 'MODE_CUMUL' => 'MENSUEL', 'SERVICE_FOURNISSEUR' => 'IG', 'OBLIGATOIRE' => 'vrai', 'PERIODICITE' => 'mensuelle'],
            ['SOURCE' => 'PETROLE', 'FORMAT' => 'F1', 'PAGE' => 'recettes-petrolieres', 'MODE_CUMUL' => 'MENSUEL', 'SERVICE_FOURNISSEUR' => 'IG', 'OBLIGATOIRE' => 'vrai', 'PERIODICITE' => 'mensuelle'],
        ];

        return array_map(static fn (array $v): array => ['cle' => $v['SOURCE'], 'valeurs' => $v], $sources);
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesCodesTofe(string $dossier): array
    {
        $libelles = [];
        foreach ($this->lireCsv($dossier.'/10-nomenclature-srot-recettes.csv') as $row) {
            $code = trim((string) ($row['code_tofe_corrige'] ?? $row['code_tofe'] ?? ''));
            if ($code === '' || $code === '0') {
                continue;
            }
            $libelles[$code] = trim((string) ($row['rubrique_tofe'] ?? $code));
        }
        $out = [];
        foreach (CatalogueListesSof::CODES_TOFE as $code) {
            $out[] = [
                'cle' => $code,
                'valeurs' => ['CODE' => $code, 'LIBELLE' => $libelles[$code] ?? $code],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesComptesExtraction(string $dossier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/23-comptes-douanes-rd-model.csv') as $row) {
            if (mb_strtoupper((string) ($row['nature_ligne'] ?? '')) !== 'COMPTE') {
                continue;
            }
            $compte = trim((string) ($row['compte'] ?? ''));
            if ($compte === '') {
                continue;
            }
            $nature = '';
            $valeurs = [
                'FAMILLE' => 'DOUANE',
                'COMPTE' => $compte,
                'NATURE' => $nature,
                'TYPE' => trim((string) ($row['type'] ?? '')),
                'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                'ACTIF' => 'vrai',
                'BANCAIRE_SEULEMENT' => 'faux',
                'CODE_SROT' => trim((string) ($row['code'] ?? '')),
            ];
            $out[] = ['cle' => implode('|', ['DOUANE', $compte, $nature]), 'valeurs' => $valeurs];
        }
        foreach ($this->lireCsv($dossier.'/20-comptes-petrole-suivis.csv') as $row) {
            $compte = trim((string) ($row['compte'] ?? ''));
            $nature = trim((string) ($row['nature'] ?? ''));
            if ($compte === '') {
                continue;
            }
            $actif = $this->boolCsv($row['actif'] ?? 'oui');
            $valeurs = [
                'FAMILLE' => 'PETROLE',
                'COMPTE' => $compte,
                'NATURE' => $nature,
                'TYPE' => trim((string) ($row['type'] ?? '')),
                'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                'ACTIF' => $actif ? 'vrai' : 'faux',
                'BANCAIRE_SEULEMENT' => 'faux',
                'CODE_SROT' => '',
            ];
            $out[] = ['cle' => implode('|', ['PETROLE', $compte, $nature]), 'valeurs' => $valeurs];
        }
        foreach (ComptesExtractionSeed::toutes() as $seed) {
            $famille = $seed['famille']->value;
            if (\in_array($famille, ['PETROLE', 'DOUANE'], true)) {
                continue;
            }
            $compte = $seed['compte'];
            $nature = (string) ($seed['nature'] ?? '');
            $valeurs = [
                'FAMILLE' => $famille,
                'COMPTE' => $compte,
                'NATURE' => $nature,
                'TYPE' => (string) ($seed['type'] ?? ''),
                'LIBELLE' => $seed['libelle'],
                'ACTIF' => ($seed['actif'] ?? true) ? 'vrai' : 'faux',
                'BANCAIRE_SEULEMENT' => !empty($seed['bancaire_seulement']) ? 'vrai' : 'faux',
                'CODE_SROT' => (string) ($seed['code_srot'] ?? ''),
            ];
            $out[] = ['cle' => implode('|', [$famille, $compte, $nature]), 'valeurs' => $valeurs];
        }
        // RETENUES (spec §6.1)
        foreach ([
            ['4311-1', '', 'Pensions 4311-1', '410'],
            ['4311-2', '', 'Pensions 4311-2', '410'],
            ['7251-3', '', 'Pensions 7251-3', '410'],
            ['4663-317', '', 'Assurance maladie', '420'],
        ] as [$compte, $nature, $lib, $code]) {
            $out[] = [
                'cle' => implode('|', ['RETENUES', $compte, $nature]),
                'valeurs' => [
                    'FAMILLE' => 'RETENUES',
                    'COMPTE' => $compte,
                    'NATURE' => $nature,
                    'TYPE' => '',
                    'LIBELLE' => $lib,
                    'ACTIF' => 'vrai',
                    'BANCAIRE_SEULEMENT' => 'faux',
                    'CODE_SROT' => $code,
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesTypesPetrole(): array
    {
        return array_map(
            static fn (array $v): array => ['cle' => $v['TYPE'], 'valeurs' => $v],
            CatalogueListesSof::TYPES_RECETTE_PETROLIERE,
        );
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesExclusionsRap(): array
    {
        $out = [];
        foreach (CatalogueListesSof::EXCLUSIONS_RAP_MDR as $code) {
            $out[] = [
                'cle' => 'MDR|'.$code,
                'valeurs' => ['TYPE' => 'MDR', 'CODE' => $code, 'LIBELLE' => 'MDR '.$code],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>, libelle?: ?string}> */
    private function lignesNomenclatureRecettes(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $type = mb_strtoupper(trim((string) ($row['type'] ?? '')));
            if ($type === 'NOTE') {
                continue;
            }
            $ligneRd = (int) ($row['ligne_rd'] ?? 0);
            if ($ligneRd < 1) {
                continue;
            }
            $valeurs = [
                'LIGNE_RD' => $ligneRd,
                'CODE' => trim((string) ($row['code'] ?? '')),
                'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                'TYPE' => $type,
                'COMPOSITION' => trim((string) ($row['composition'] ?? '')),
                'SOURCE' => trim((string) ($row['source'] ?? '')),
                'CODE_TOFE' => trim((string) ($row['code_tofe_corrige'] ?? $row['code_tofe'] ?? '')),
                'PARENT_LIGNE_RD' => trim((string) ($row['parent_ligne_rd'] ?? '')),
                'STATUT' => '',
            ];
            $out[] = ['cle' => (string) $ligneRd, 'valeurs' => $valeurs, 'libelle' => $valeurs['LIBELLE']];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>, libelle?: ?string}> */
    private function lignesNomenclatureDepenses(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligneRd = (int) ($row['ligne_rd'] ?? 0);
            if ($ligneRd < 1) {
                continue;
            }
            $code = trim((string) ($row['code'] ?? ''));
            $statut = '';
            $ajustement = '';
            if ($code === '' && isset(CatalogueListesSof::CODES_DEPENSES_PROPOSES[$ligneRd])) {
                $code = CatalogueListesSof::CODES_DEPENSES_PROPOSES[$ligneRd]['code'];
                $ajustement = CatalogueListesSof::CODES_DEPENSES_PROPOSES[$ligneRd]['ajustement'];
                $statut = 'a_valider_sof';
            }
            if ($ligneRd === 28) {
                $statut = 'a_confirmer';
            }
            $valeurs = [
                'LIGNE_RD' => $ligneRd,
                'CODE' => $code,
                'CODE_SYNTHESE' => trim((string) ($row['code_synthese'] ?? '')),
                'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                'TYPE' => mb_strtoupper(trim((string) ($row['type'] ?? ''))),
                'COMPOSITION' => trim((string) ($row['composition'] ?? '')),
                'SOURCE' => trim((string) ($row['source'] ?? '')),
                'PARENT_LIGNE_RD' => trim((string) ($row['parent_ligne_rd'] ?? '')),
                'CODE_AJUSTEMENT' => $ajustement,
                'STATUT' => $statut,
            ];
            $out[] = ['cle' => (string) $ligneRd, 'valeurs' => $valeurs, 'libelle' => $valeurs['LIBELLE']];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesSocietes(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $mat = trim((string) ($row['matricule'] ?? ''));
            if ($mat === '') {
                continue;
            }
            $nif = preg_replace('/\s+/', '', (string) ($row['nif'] ?? '')) ?? '';
            if (str_ends_with($nif, '_')) {
                $nif = '';
            }
            $valeurs = [
                'MATRICULE' => $mat,
                'NIF' => $nif,
                'NOM_TVA' => trim((string) ($row['nom_tva'] ?? '')),
                'NOM_SUIVI' => trim((string) ($row['nom_suivi'] ?? '')),
                'USAGE_TVA' => $this->boolCsv($row['liste_tva'] ?? 'non') ? 'vrai' : 'faux',
                'USAGE_PETROLE' => $this->boolCsv($row['liste_suivi_petrole'] ?? 'non') ? 'vrai' : 'faux',
            ];
            $out[] = ['cle' => $mat, 'valeurs' => $valeurs];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesPostes(string $dossier, string $fichier): array
    {
        $out = [];
        $vus = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $cpc = trim((string) ($row['c_pc'] ?? ''));
            if ($cpc === '') {
                continue;
            }
            $vus[$cpc] = true;
            $out[] = [
                'cle' => $cpc,
                'valeurs' => [
                    'C_PC' => $cpc,
                    'L_PC' => trim((string) ($row['l_pc'] ?? '')),
                    'C_TYP' => trim((string) ($row['c_typ'] ?? '')),
                    'CATEGORIE_DEFAUT' => trim((string) ($row['c_typ'] ?? 'DIVERS')),
                    'HORS_ORACLE' => 'faux',
                ],
            ];
        }
        foreach (CatalogueListesSof::POSTES_HORS_ORACLE as $cpc) {
            if (isset($vus[$cpc])) {
                continue;
            }
            $out[] = [
                'cle' => $cpc,
                'valeurs' => [
                    'C_PC' => $cpc,
                    'L_PC' => 'Poste hors Oracle',
                    'C_TYP' => '',
                    'CATEGORIE_DEFAUT' => 'DIVERS',
                    'HORS_ORACLE' => 'vrai',
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesFicheDepots(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ordre = (int) ($row['ordre'] ?? 0);
            if ($ordre < 1) {
                continue;
            }
            $out[] = [
                'cle' => (string) $ordre,
                'valeurs' => [
                    'ORDRE' => $ordre,
                    'SECTION' => trim((string) ($row['section'] ?? '')),
                    'ROLE' => trim((string) ($row['role'] ?? '')),
                    'DOMICILIATION' => trim((string) ($row['domiciliation'] ?? '')),
                    'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                    'DEVISE' => trim((string) ($row['devise'] ?? 'XAF')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesTaux(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligne = (int) ($row['ligne'] ?? 0);
            if ($ligne < 1) {
                continue;
            }
            $out[] = [
                'cle' => (string) $ligne,
                'valeurs' => [
                    'LIGNE' => $ligne,
                    'CODE_RECETTE' => trim((string) ($row['code_recette'] ?? '')),
                    'TAUX' => trim((string) ($row['taux'] ?? '')),
                    'BENEFICIAIRE' => trim((string) ($row['beneficiaire'] ?? '')),
                    'NATURE_RECETTE' => trim((string) ($row['nature_recette'] ?? '')),
                    'ROLE' => trim((string) ($row['role'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesImputations(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligne = (int) ($row['ligne'] ?? 0);
            if ($ligne < 1) {
                continue;
            }
            $out[] = [
                'cle' => (string) $ligne,
                'valeurs' => [
                    'LIGNE' => $ligne,
                    'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                    'ROLE' => trim((string) ($row['role'] ?? '')),
                    'CODE_SROT' => trim((string) ($row['code_srot'] ?? '')),
                    'FORMULE' => trim((string) ($row['formule_janvier'] ?? $row['formule'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesPrevisions(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligne = (int) ($row['ligne'] ?? 0);
            if ($ligne < 1) {
                continue;
            }
            $out[] = [
                'cle' => (string) $ligne,
                'valeurs' => [
                    'LIGNE' => $ligne,
                    'BLOC' => trim((string) ($row['bloc'] ?? '')),
                    'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                    'CODE' => trim((string) ($row['code'] ?? '')),
                    'SOURCE' => trim((string) ($row['source'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesPlans(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $feuille = trim((string) ($row['feuille'] ?? ''));
            $ligne = (int) ($row['ligne'] ?? 0);
            if ($feuille === '' || $ligne < 1) {
                continue;
            }
            $out[] = [
                'cle' => $feuille.'|'.$ligne,
                'valeurs' => [
                    'FEUILLE' => $feuille,
                    'LIGNE' => $ligne,
                    'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                    'ROLE' => trim((string) ($row['role'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesNaturesLf(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligne = (int) ($row['ligne'] ?? 0);
            if ($ligne < 1) {
                continue;
            }
            $out[] = [
                'cle' => (string) $ligne,
                'valeurs' => [
                    'LIGNE' => $ligne,
                    'NATURE' => trim((string) ($row['nature'] ?? '')),
                    'LIBELLE' => trim((string) ($row['libelle'] ?? '')),
                    'TYPE' => trim((string) ($row['type'] ?? '')),
                    'LIGNES_RD_EXECUTION' => trim((string) ($row['lignes_rd_execution'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /** @return list<array{cle: string, valeurs: array<string, mixed>}> */
    private function lignesLfFinancement(string $dossier, string $fichier): array
    {
        $out = [];
        foreach ($this->lireCsv($dossier.'/'.$fichier) as $row) {
            $ligne = (int) ($row['ligne'] ?? 0);
            $libelle = trim((string) ($row['libelle'] ?? ''));
            if ($ligne < 1 || mb_strtoupper($libelle) === 'TOTAL') {
                continue;
            }
            $out[] = [
                'cle' => (string) $ligne,
                'valeurs' => [
                    'LIGNE' => $ligne,
                    'LIBELLE' => $libelle,
                    'NIVEAU_INDICATIF' => trim((string) ($row['niveau_indicatif'] ?? '')),
                    'LFI_2025' => trim((string) ($row['lfi_2025'] ?? '')),
                    'LFR_2025' => trim((string) ($row['lfr_2025'] ?? '')),
                ],
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, string|null>>
     */
    private function lireCsv(string $chemin): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        $entetes = fgetcsv($fh, 0, ';', '"', '\\');
        if (!\is_array($entetes)) {
            fclose($fh);

            return [];
        }
        $entetes = array_map(static fn ($h) => mb_strtolower(trim((string) $h)), $entetes);
        $out = [];
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if ($row === [null] || $row === false) {
                continue;
            }
            $assoc = [];
            foreach ($entetes as $i => $h) {
                $assoc[$h] = isset($row[$i]) ? (string) $row[$i] : null;
            }
            $out[] = $assoc;
        }
        fclose($fh);

        return $out;
    }

    private function boolCsv(mixed $v): bool
    {
        $s = mb_strtolower(trim((string) $v));

        return \in_array($s, ['1', 'oui', 'true', 'vrai', 'yes', 'o'], true);
    }

    /** Aligne les séquences IDENTITY après imports / reprises antérieures. */
    private function resyncSequences(): void
    {
        foreach ([
            'sof_referentiel',
            'sof_referentiel_colonne',
            'sof_referentiel_version',
            'sof_referentiel_ligne',
        ] as $table) {
            $max = (int) $this->connection->fetchOne(sprintf('SELECT COALESCE(MAX(id), 1) FROM %s', $table));
            foreach ([$table.'_id_seq', $table.'_id_seq1'] as $seq) {
                $exists = $this->connection->fetchOne(
                    'SELECT 1 FROM pg_class WHERE relkind = \'S\' AND relname = ?',
                    [$seq],
                );
                if ($exists) {
                    $this->connection->executeStatement(
                        sprintf('SELECT setval(%s, ?)', $this->connection->quote($seq)),
                        [$max],
                    );
                }
            }
        }
    }

}
