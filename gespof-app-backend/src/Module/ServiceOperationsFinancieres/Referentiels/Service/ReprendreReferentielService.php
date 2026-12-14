<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeTofe;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteSuivi;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\PosteComptable;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RubriqueDepense;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeRecettePetroliere;
use App\Module\ServiceOperationsFinancieres\Enum\CategoriePosteComptable;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteSuivi;
use App\Module\ServiceOperationsFinancieres\Enum\NatureDepense;
use App\Module\ServiceOperationsFinancieres\Enum\SectionRecette;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeTofeRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteSuiviRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\PosteComptableRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueDepenseRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\RubriqueRecetteRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\SocietePetroliereRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\CodesSrotProvisoires;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Reprises idempotentes des référentiels SOF depuis CSV de référence.
 */
class ReprendreReferentielService
{
    private const CODES_TOFE = [
        '4' => 'IS',
        '7' => 'dont TVA brute',
        '9' => 'Autres Taxes sur les Biens et Services',
        '10' => 'Douanes',
        '11' => 'Impôt sur les Sociétés',
        '12' => 'Impôt sur les personnes physiques',
        '13' => 'Autres Recettes Fiscales',
        '16' => 'RMP',
        '17' => 'Autres',
        '19' => 'Hors pétrolières',
        '20' => 'Recettes comptes de correspondants',
    ];

    /** NIF attendus dans RD Model › Pétrole (24/25). */
    private const NIF_ABSENT_PETROLE = '739969U';

    /** Postes du dépôt absents du référentiel Oracle — à conserver. */
    private const POSTES_HORS_ORACLE = ['0', '4207', '4221', '4229', '4230', '4369', '4610', '4667', '4669', '4847', '4867', '4872'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CodeTofeRepository $codeTofeRepository,
        private readonly RubriqueRecetteRepository $rubriqueRecetteRepository,
        private readonly RubriqueDepenseRepository $rubriqueDepenseRepository,
        private readonly CompteSuiviRepository $compteSuiviRepository,
        private readonly CompteExtractionRepository $compteExtractionRepository,
        private readonly SocietePetroliereRepository $societePetroliereRepository,
        private readonly PosteComptableRepository $posteComptableRepository,
    ) {
    }

    /**
     * @return array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>}
     */
    public function reprendre(string $nom, string $fichier, bool $dryRun): array
    {
        $chemin = $this->resoudreFichier($fichier);
        $rapport = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'details' => [], 'warnings' => []];

        match ($nom) {
            'codes-tofe' => $this->reprendreCodesTofe($rapport, $dryRun),
            'nomenclature-recettes' => $this->reprendreNomenclatureRecettes($chemin, $rapport, $dryRun),
            'nomenclature-depenses' => $this->reprendreNomenclatureDepenses($chemin, $rapport, $dryRun),
            'comptes' => $this->reprendreComptes($chemin, $rapport, $dryRun),
            'comptes-petrole' => $this->reprendreComptesPetrole($chemin, $rapport, $dryRun),
            'societes-petrolieres' => $this->reprendreSocietes($chemin, $rapport, $dryRun),
            'postes-comptables' => $this->reprendrePostes($chemin, $rapport, $dryRun),
            default => throw new DonneesInvalidesException(
                'Référentiel inconnu. Attendu : codes-tofe, nomenclature-recettes, nomenclature-depenses, comptes, comptes-petrole, societes-petrolieres, postes-comptables.',
            ),
        };

        if (!$dryRun) {
            $this->em->flush();
        }

        return $rapport;
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreCodesTofe(array &$rapport, bool $dryRun): void
    {
        foreach (self::CODES_TOFE as $codeCle => $libelle) {
            // Les clés « 4 », « 7 »… sont castées en int par PHP — forcer string.
            $code = (string) $codeCle;
            $existant = $this->codeTofeRepository->findByCode($code);
            if ($existant instanceof CodeTofe) {
                if ($existant->getLibelle() === $libelle) {
                    ++$rapport['ignores'];
                    $rapport['details'][] = "ignore {$code}";
                    continue;
                }
                ++$rapport['modifies'];
                $rapport['details'][] = "modifie {$code}";
                if (!$dryRun) {
                    $existant->setLibelle($libelle);
                }
                continue;
            }
            ++$rapport['crees'];
            $rapport['details'][] = "cree {$code}";
            if (!$dryRun) {
                $this->em->persist(new CodeTofe($code, $libelle));
            }
        }
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreNomenclatureRecettes(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $formatSrot = isset($lignes[0]['ligne_rd']);

        if (!$dryRun) {
            $this->viderRubriquesRecettes();
        }

        if (!$formatSrot) {
            $this->reprendreNomenclatureRecettesLegacy($lignes, $rapport, $dryRun);

            return;
        }

        /** @var array<int, RubriqueRecette> $parLigne */
        $parLigne = [];
        $section = SectionRecette::PETROLE;

        foreach ($lignes as $ligne) {
            $ligneRd = (int) ($ligne['ligne_rd'] ?? 0);
            $libelle = $this->nettoyerLibelle((string) ($ligne['libelle'] ?? ''));
            $typeLigne = strtoupper(trim((string) ($ligne['type'] ?? '')));
            $codeBrut = trim((string) ($ligne['code'] ?? ''));
            $codeTofe = $this->extraireCodeTofe(
                $ligne['code_tofe_corrige'] ?? $ligne['code_tofe'] ?? null,
                $ligne['rubrique_tofe'] ?? $ligne['anomalie'] ?? null,
            );

            if ($ligneRd < 1 || $libelle === '') {
                continue;
            }
            // Note « En millions » : ne pas reprendre
            if (str_contains(mb_strtoupper($libelle), 'EN MILLIONS')) {
                continue;
            }

            $synthetique = $codeBrut === '';
            $code = $synthetique ? sprintf('R%03d', $ligneRd) : $codeBrut;
            $section = $this->sectionDepuisSource(
                (string) ($ligne['source'] ?? ''),
                $libelle,
                $code,
                $section,
            );
            $estControle = $typeLigne === 'CONTROLE';
            $estAgrege = in_array($typeLigne, ['AGREGAT', 'TITRE', 'DONT', 'CONTROLE'], true);

            ++$rapport['crees'];
            $rapport['details'][] = sprintf('cree %s · L%d · %s', $code, $ligneRd, $libelle);
            if ($codeTofe !== null && !isset(self::CODES_TOFE[$codeTofe])) {
                $rapport['warnings'][] = sprintf('code TOFE %s absent pour %s', $codeTofe, $code);
            }

            if (!$dryRun) {
                $rubrique = new RubriqueRecette(
                    $code,
                    $libelle,
                    $section,
                    null,
                    $synthetique || $estAgrege,
                    $ligneRd,
                    $codeTofe,
                    !$estControle,
                );
                $this->em->persist($rubrique);
                $parLigne[$ligneRd] = $rubrique;
            }
        }

        if (!$dryRun) {
            foreach ($lignes as $ligne) {
                $ligneRd = (int) ($ligne['ligne_rd'] ?? 0);
                $rubrique = $parLigne[$ligneRd] ?? null;
                if (!$rubrique instanceof RubriqueRecette) {
                    continue;
                }
                $parentRd = $this->premierParentLigne((string) ($ligne['parent_ligne_rd'] ?? ''));
                if ($parentRd !== null && isset($parLigne[$parentRd])) {
                    $rubrique->setParent($parLigne[$parentRd]);
                }
            }
        }
    }

    /**
     * @param list<array<string, string>>                                                                                                                                          $lignes
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreNomenclatureRecettesLegacy(array $lignes, array &$rapport, bool $dryRun): void
    {
        $gen = 0;
        $parentCourant = null;
        $section = SectionRecette::PETROLE;

        foreach ($lignes as $ligne) {
            $ordre = (int) ($ligne['ordre'] ?? 0);
            $codeBrut = trim((string) ($ligne['code'] ?? ''));
            $libelle = $this->nettoyerLibelle((string) ($ligne['libelle'] ?? ''));
            $codeTofe = $this->extraireCodeTofe($ligne['code_tofe'] ?? null, $ligne['note'] ?? null);
            if ($libelle === '') {
                continue;
            }
            $estTotal = $this->estLigneTotaleRecette($libelle);
            $synthetique = $codeBrut === '';
            $code = $synthetique ? sprintf('REC-G%02d', ++$gen) : $codeBrut;
            $section = $this->infererSectionRecette($libelle, $code, $section);
            if ($this->estRacineRecette($libelle, $codeBrut)) {
                $parentCourant = null;
            }
            $parent = $parentCourant;
            if ($synthetique && $this->estRacineRecette($libelle, '')) {
                $parent = null;
            }
            ++$rapport['crees'];
            $rapport['details'][] = sprintf('cree %s · %s', $code, $libelle);
            if (!$dryRun) {
                $rubrique = new RubriqueRecette(
                    $code,
                    $libelle,
                    $section,
                    $parent,
                    $synthetique || $estTotal,
                    $ordre,
                    $codeTofe,
                    !$estTotal,
                );
                $this->em->persist($rubrique);
                if ($synthetique || $this->estGroupeRecette($libelle)) {
                    $parentCourant = $rubrique;
                }
            }
        }
        $rapport['warnings'][] = 'Format CSV legacy : parents déduits.';
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreNomenclatureDepenses(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $formatSrot = isset($lignes[0]['ligne_rd']);

        if (!$dryRun) {
            $this->viderRubriquesDepenses();
        }

        if (!$formatSrot) {
            $this->reprendreNomenclatureDepensesLegacy($lignes, $rapport, $dryRun);

            return;
        }

        /** @var array<int, RubriqueDepense> $parLigne */
        $parLigne = [];

        foreach ($lignes as $ligne) {
            $ligneRd = (int) ($ligne['ligne_rd'] ?? 0);
            $libelle = $this->nettoyerLibelle((string) ($ligne['libelle'] ?? ''));
            $typeLigne = strtoupper(trim((string) ($ligne['type'] ?? '')));
            $codeBrut = trim((string) ($ligne['code'] ?? ''));
            $codeSynthese = trim((string) ($ligne['code_synthese'] ?? ''));
            $codeSynthese = $codeSynthese !== '' ? $codeSynthese : null;

            if ($ligneRd < 1 || $libelle === '') {
                continue;
            }

            $synthetique = false;
            if ($codeBrut !== '') {
                $code = $codeBrut;
            } elseif (isset(CodesSrotProvisoires::CODES_DEPENSE_PROPOSES[$ligneRd])) {
                $code = CodesSrotProvisoires::CODES_DEPENSE_PROPOSES[$ligneRd];
                $rapport['warnings'][] = sprintf(
                    'L%d « %s » : code proposé %s (à valider SOF)',
                    $ligneRd,
                    $libelle,
                    $code,
                );
            } else {
                $synthetique = true;
                $code = sprintf('D%03d', $ligneRd);
            }

            $nature = $this->natureDepuisLibelleDepense($libelle);
            $estDont = $typeLigne === 'DONT';
            $estAgrege = in_array($typeLigne, ['AGREGAT', 'TITRE', 'DONT', 'CONTROLE'], true);

            ++$rapport['crees'];
            $rapport['details'][] = sprintf('cree %s · L%d · %s', $code, $ligneRd, $libelle);

            if (!$dryRun) {
                $rubrique = new RubriqueDepense(
                    $code,
                    $libelle,
                    $nature,
                    null,
                    $synthetique || $estAgrege,
                    $ligneRd,
                    null,
                    !$estDont,
                    $codeSynthese,
                );
                $this->em->persist($rubrique);
                $parLigne[$ligneRd] = $rubrique;
            }
        }

        if (!$dryRun) {
            foreach ($lignes as $ligne) {
                $ligneRd = (int) ($ligne['ligne_rd'] ?? 0);
                $rubrique = $parLigne[$ligneRd] ?? null;
                if (!$rubrique instanceof RubriqueDepense) {
                    continue;
                }
                $parentRd = $this->premierParentLigne((string) ($ligne['parent_ligne_rd'] ?? ''));
                if ($parentRd !== null && isset($parLigne[$parentRd])) {
                    $rubrique->setParent($parLigne[$parentRd]);
                }
            }
            if (!isset($parLigne[28])) {
                $rapport['warnings'][] = 'L28 F. Agences comptables hors de tout total (comme le classeur) — à confirmer SOF.';
            } elseif ($parLigne[28]->getParent() === null) {
                $rapport['warnings'][] = 'L28 F. Agences comptables : aucun parent (hors totaux classeur) — à confirmer SOF.';
            }
        }
    }

    /**
     * @param list<array<string, string>>                                                                                                                                          $lignes
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreNomenclatureDepensesLegacy(array $lignes, array &$rapport, bool $dryRun): void
    {
        $gen = 0;
        $parentCourant = null;

        foreach ($lignes as $ligne) {
            $ordre = (int) ($ligne['ordre'] ?? 0);
            $codeBrut = trim((string) ($ligne['code'] ?? ''));
            $libelle = $this->nettoyerLibelle((string) ($ligne['libelle'] ?? ''));
            $section = trim((string) ($ligne['section'] ?? 'exercice_courant'));
            $exclusion = trim((string) ($ligne['exclusions_brut'] ?? ''));
            $exclusion = $exclusion !== '' ? $exclusion : null;
            if ($libelle === '') {
                continue;
            }
            $nature = NatureDepense::tryFrom($section) ?? NatureDepense::EXERCICE_COURANT;
            $estTotal = str_contains(mb_strtoupper($libelle), 'TOTAL DES');
            $synthetique = $codeBrut === '';
            $code = $synthetique ? sprintf('DEP-G%02d', ++$gen) : $codeBrut;
            if ($this->estRacineDepense($libelle, $codeBrut)) {
                $parentCourant = null;
            }
            ++$rapport['crees'];
            $rapport['details'][] = sprintf('cree %s · %s', $code, $libelle);
            if (!$dryRun) {
                $rubrique = new RubriqueDepense(
                    $code,
                    $libelle,
                    $nature,
                    $parentCourant,
                    $synthetique || $estTotal,
                    $ordre,
                    null,
                    !$estTotal,
                    $exclusion,
                );
                $this->em->persist($rubrique);
                if ($synthetique || preg_match('/^[A-Z]\./', $libelle) === 1) {
                    $parentCourant = $rubrique;
                }
            }
        }
    }

    /**
     * Douanes (23-comptes-douanes-rd-model) ou ancien comptes-douanes-petrole.
     *
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreComptes(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $formatRdModel = isset($lignes[0]['nature_ligne']) || isset($lignes[0]['ligne']);

        if ($formatRdModel) {
            $this->reprendreComptesDouanesRdModel($lignes, $rapport, $dryRun);

            return;
        }

        $vus = [];
        foreach ($lignes as $ligne) {
            $compte = trim((string) ($ligne['compte'] ?? ''));
            $nature = trim((string) ($ligne['nature'] ?? ''));
            if ($compte === '') {
                continue;
            }
            $cle = $compte.'|'.$nature;
            $vus[$cle] = true;
            $libelle = trim((string) ($ligne['libelle'] ?? ''));
            $famille = FamilleCompteSuivi::tryFrom(strtoupper(trim((string) ($ligne['famille'] ?? ''))))
                ?? FamilleCompteSuivi::DOUANE;
            $type = trim((string) ($ligne['type'] ?? ''));
            $bancaire = $this->parserOui($ligne['bancaire_seulement'] ?? false);
            $ordre = (int) ($ligne['ordre'] ?? 0);
            $fichier = trim((string) ($ligne['fichier'] ?? ''));
            $fichier = $fichier !== '' ? $fichier : null;

            $existant = $this->compteSuiviRepository->trouver($compte, $nature);
            if ($existant instanceof CompteSuivi) {
                $identique = $existant->getLibelle() === $libelle
                    && $existant->getType() === $type
                    && $existant->isBancaireSeulement() === $bancaire
                    && $existant->getOrdre() === $ordre
                    && $existant->getFichier() === $fichier
                    && $existant->getFamille() === $famille;
                if ($identique) {
                    ++$rapport['ignores'];
                    continue;
                }
                ++$rapport['modifies'];
                $rapport['details'][] = "modifie {$cle}";
                if (!$dryRun) {
                    $existant->setLibelle($libelle);
                    $existant->setType($type);
                    $existant->setBancaireSeulement($bancaire);
                    $existant->setOrdre($ordre);
                    $existant->setFichier($fichier);
                    $existant->setFamille($famille);
                }
                continue;
            }

            ++$rapport['crees'];
            $rapport['details'][] = "cree {$cle}";
            if (!$dryRun) {
                $this->em->persist(new CompteSuivi(
                    $compte,
                    $nature,
                    $libelle,
                    $famille,
                    $type,
                    $ordre,
                    $bancaire,
                    $fichier,
                ));
            }
        }

        if (!$dryRun) {
            foreach ($this->compteSuiviRepository->findAll() as $c) {
                $cle = $c->getCompte().'|'.$c->getNature();
                if (!isset($vus[$cle])) {
                    $this->em->remove($c);
                    $rapport['details'][] = "supprime {$cle}";
                }
            }
        }
    }

    /**
     * @param list<array<string, string>>                                                                                                                                          $lignes
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreComptesDouanesRdModel(array $lignes, array &$rapport, bool $dryRun): void
    {
        $vus = [];
        foreach ($lignes as $ligne) {
            $natureLigne = strtoupper(trim((string) ($ligne['nature_ligne'] ?? '')));
            $compte = trim((string) ($ligne['compte'] ?? ''));
            if ($compte === '' || $natureLigne !== 'COMPTE') {
                continue;
            }
            $libelle = trim((string) ($ligne['libelle'] ?? ''));
            $type = trim((string) ($ligne['type'] ?? ''));
            $ordre = (int) ($ligne['ligne'] ?? 0);
            $bancaire = str_starts_with($compte, '4784-1');
            $nature = '';
            $cle = $compte.'|'.$nature;
            $vus[$cle] = true;

            $existantExt = $this->compteExtractionRepository->trouver(
                FamilleCompteExtraction::DOUANE,
                $compte,
                null,
            );
            if ($existantExt instanceof CompteExtraction) {
                $identique = $existantExt->getLibelle() === $libelle
                    && $existantExt->getType() === $type
                    && $existantExt->isBancaireSeulement() === $bancaire
                    && $existantExt->getOrdre() === $ordre
                    && $existantExt->isActif();
                if ($identique) {
                    ++$rapport['ignores'];
                } else {
                    ++$rapport['modifies'];
                    $rapport['details'][] = "modifie extraction {$compte}";
                    if (!$dryRun) {
                        $existantExt->setLibelle($libelle);
                        $existantExt->setType($type !== '' ? $type : null);
                        $existantExt->setBancaireSeulement($bancaire);
                        $existantExt->setOrdre($ordre);
                        $existantExt->setCodeSrot('300');
                        $existantExt->setActif(true);
                    }
                }
            } else {
                ++$rapport['crees'];
                $rapport['details'][] = "cree extraction {$compte}";
                if (!$dryRun) {
                    $entite = new CompteExtraction(FamilleCompteExtraction::DOUANE, $compte, $libelle, null);
                    $entite->setType($type !== '' ? $type : null);
                    $entite->setBancaireSeulement($bancaire);
                    $entite->setOrdre($ordre);
                    $entite->setCodeSrot('300');
                    $entite->setActif(true);
                    $this->em->persist($entite);
                }
            }

            // Miroir CompteSuivi (services historiques)
            $existant = $this->compteSuiviRepository->trouver($compte, $nature);
            if ($existant instanceof CompteSuivi) {
                if (!$dryRun) {
                    $existant->setLibelle($libelle);
                    $existant->setType($type);
                    $existant->setBancaireSeulement($bancaire);
                    $existant->setOrdre($ordre);
                    $existant->setFamille(FamilleCompteSuivi::DOUANE);
                }
            } elseif (!$dryRun) {
                $this->em->persist(new CompteSuivi(
                    $compte,
                    $nature,
                    $libelle,
                    FamilleCompteSuivi::DOUANE,
                    $type,
                    $ordre,
                    $bancaire,
                    null,
                ));
            }
        }
        $rapport['details'][] = sprintf('douanes COMPTE : %d', count($vus));
    }

    /**
     * 15 couples pétrole (20-comptes-petrole-suivis) → sof_compte_extraction.
     *
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreComptesPetrole(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $vus = [];

        foreach ($lignes as $ligne) {
            $compte = trim((string) ($ligne['compte'] ?? ''));
            if ($compte === '') {
                continue;
            }
            $natureBrut = trim((string) ($ligne['nature'] ?? ''));
            $nature = $natureBrut !== '' ? $natureBrut : null;
            $libelle = trim((string) ($ligne['libelle'] ?? ''));
            $typeCsv = trim((string) ($ligne['type'] ?? ''));
            $actif = $this->parserOui($ligne['actif'] ?? true);
            $ordre = (int) ($ligne['ordre'] ?? 0);
            $typeEnum = ComptesPetroleReferentiel::typePourTypeCsv($typeCsv);
            $type = $typeEnum?->value ?? ($typeCsv !== '' ? $typeCsv : null);
            $codeSrot = ComptesPetroleReferentiel::codeSrotPourTypeCsv($typeCsv);
            $fichierCsv = trim((string) ($ligne['cle_fichier'] ?? $ligne['fichier'] ?? ''));
            $fichier = $fichierCsv !== ''
                ? $fichierCsv
                : ComptesPetroleReferentiel::cleFichier($compte, $nature);
            $codeTypeRecette = ComptesPetroleReferentiel::codeTypeRecettePourTypeCsv($typeCsv);
            $cle = $compte.'|'.($nature ?? '');
            $vus[$cle] = true;

            $existant = $this->compteExtractionRepository->trouver(
                FamilleCompteExtraction::PETROLE,
                $compte,
                $nature,
            );
            if ($existant instanceof CompteExtraction) {
                $typeRecetteActuel = $existant->getTypeRecette()?->getCode();
                $identique = $existant->getLibelle() === $libelle
                    && $existant->getType() === $type
                    && $existant->getCodeSrot() === $codeSrot
                    && $existant->getFichier() === $fichier
                    && $typeRecetteActuel === $codeTypeRecette
                    && $existant->isActif() === $actif
                    && $existant->getOrdre() === $ordre;
                if ($identique) {
                    ++$rapport['ignores'];
                    continue;
                }
                ++$rapport['modifies'];
                $rapport['details'][] = "modifie {$cle}";
                if (!$dryRun) {
                    $existant->setLibelle($libelle);
                    $existant->setType($type);
                    $existant->setCodeSrot($codeSrot);
                    $existant->setFichier($fichier);
                    $existant->setActif($actif);
                    $existant->setOrdre($ordre);
                    if ($codeTypeRecette !== null) {
                        $typeRecette = $this->em->find(TypeRecettePetroliere::class, $codeTypeRecette);
                        if ($typeRecette instanceof TypeRecettePetroliere) {
                            $existant->setTypeRecette($typeRecette);
                        }
                    }
                }
                continue;
            }

            ++$rapport['crees'];
            $rapport['details'][] = "cree {$cle}".($actif ? '' : ' (inactif)');
            if (!$dryRun) {
                $entite = new CompteExtraction(FamilleCompteExtraction::PETROLE, $compte, $libelle, $nature);
                $entite->setType($type);
                $entite->setCodeSrot($codeSrot);
                $entite->setFichier($fichier);
                $entite->setActif($actif);
                $entite->setOrdre($ordre);
                if ($codeTypeRecette !== null) {
                    $typeRecette = $this->em->find(TypeRecettePetroliere::class, $codeTypeRecette);
                    if ($typeRecette instanceof TypeRecettePetroliere) {
                        $entite->setTypeRecette($typeRecette);
                    }
                }
                $this->em->persist($entite);
            }
        }

        if (count($vus) !== 15) {
            $rapport['warnings'][] = sprintf('Attendu 15 couples pétrole, lu %d', count($vus));
        }
    }

    /**
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendreSocietes(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $vus = [];
        $trouveAbsent = false;
        $formatUnion = isset($lignes[0]['liste_suivi_petrole']) || isset($lignes[0]['nom_suivi']);

        foreach ($lignes as $ligne) {
            $matricule = trim((string) ($ligne['matricule'] ?? ''));
            if ($matricule === '') {
                continue;
            }

            if ($formatUnion) {
                $nomSuivi = trim((string) ($ligne['nom_suivi'] ?? ''));
                $nomTva = trim((string) ($ligne['nom_tva'] ?? ''));
                $nom = $nomSuivi !== '' ? $nomSuivi : $nomTva;
                $nif = $this->normaliserNif((string) ($ligne['nif'] ?? ''));
                $usagePetrole = $this->parserOui($ligne['liste_suivi_petrole'] ?? false);
                $usageTva = $this->parserOui($ligne['liste_tva'] ?? false);
                if (!$usageTva && in_array($matricule, ['739565', '796937', '9999'], true)) {
                    $rapport['warnings'][] = sprintf(
                        'Matricule %s hors liste TVA (ne pas activer usage_tva sans accord SOF)',
                        $matricule,
                    );
                }
            } else {
                $nom = trim((string) ($ligne['nom'] ?? ''));
                $nif = $this->normaliserNif((string) ($ligne['nif'] ?? ''));
                $usagePetrole = true;
                $usageTva = null;
            }

            if ($nom === '') {
                continue;
            }
            $vus[$matricule] = true;
            if ($nif !== null && strcasecmp($nif, self::NIF_ABSENT_PETROLE) === 0) {
                $trouveAbsent = true;
            }

            $existant = $this->societePetroliereRepository->trouverParMatricule($matricule);
            if ($existant instanceof SocietePetroliere) {
                $identique = $existant->getNom() === $nom
                    && $existant->getChampNif() === $nif
                    && $existant->isPetrole() === $usagePetrole
                    && ($usageTva === null || $existant->isListeTva() === $usageTva)
                    && $existant->getRedevanceSupMin() === null;
                if ($identique) {
                    ++$rapport['ignores'];
                    continue;
                }
                ++$rapport['modifies'];
                $rapport['details'][] = "modifie {$matricule}";
                if (!$dryRun) {
                    $existant->setNom($nom);
                    $existant->setChampNif($nif);
                    $existant->setRedevanceSupMin(null);
                    $existant->setPetrole($usagePetrole);
                    if ($usageTva !== null) {
                        $existant->setListeTva($usageTva);
                    }
                }
                continue;
            }

            ++$rapport['crees'];
            $rapport['details'][] = "cree {$matricule}";
            if (!$dryRun) {
                $nouvelle = new SocietePetroliere(
                    $matricule,
                    $nom,
                    $nif,
                    null,
                    $usagePetrole,
                );
                $nouvelle->setListeTva($usageTva ?? false);
                $this->em->persist($nouvelle);
            }
        }

        if ($trouveAbsent) {
            $rapport['warnings'][] = 'NIF 739969U absent de la feuille Pétrole RD Model (24/25) — avertissement non bloquant.';
        }

        if (!$dryRun) {
            foreach ($this->societePetroliereRepository->findAll() as $s) {
                if (!isset($vus[$s->getMatricule()])) {
                    // Société utilisée par le référentiel pétrolier (bloc RD Model, rattachement) : conservée.
                    $utilisee = (bool) $this->em->getConnection()->fetchOne(
                        'SELECT 1 FROM sof_societe_type_petrole WHERE societe_matricule = :m
                         UNION ALL SELECT 1 FROM sof_societe_petroliere WHERE societe_principale_matricule = :m
                         LIMIT 1',
                        ['m' => $s->getMatricule()],
                    );
                    if ($utilisee) {
                        $rapport['warnings'][] = sprintf(
                            'Société %s absente du fichier mais utilisée dans le référentiel des recettes pétrolières : conservée.',
                            $s->getMatricule(),
                        );
                        continue;
                    }
                    $this->em->remove($s);
                    $rapport['details'][] = 'supprime '.$s->getMatricule();
                }
            }
        }
    }

    /**
     * Oracle 324 postes (+ conservation des 12 hors référentiel si déjà en base / CSV legacy).
     *
     * @param array{crees: int, modifies: int, ignores: int, details: list<string>, warnings: list<string>} $rapport
     */
    private function reprendrePostes(string $chemin, array &$rapport, bool $dryRun): void
    {
        $lignes = $this->lireCsv($chemin);
        $formatOracle = isset($lignes[0]['c_pc']);
        $categoriesConnues = $this->chargerCategoriesPostesObserves();
        $vus = [];

        foreach ($lignes as $ligne) {
            if ($formatOracle) {
                $code = trim((string) ($ligne['c_pc'] ?? ''));
                $libelle = trim((string) ($ligne['l_pc'] ?? ''));
                $observees = null;
                $cat = $categoriesConnues[$code]['categorie'] ?? CategoriePosteComptable::TPG;
                $observees = $categoriesConnues[$code]['observees'] ?? null;
            } else {
                $code = trim((string) ($ligne['code'] ?? ''));
                $libelle = trim((string) ($ligne['libelle'] ?? ''));
                $cat = CategoriePosteComptable::tryFrom(strtoupper(trim((string) ($ligne['categorie_defaut'] ?? 'TPG'))))
                    ?? CategoriePosteComptable::TPG;
                $observees = trim((string) ($ligne['categories_observees'] ?? ''));
                $observees = $observees !== '' ? $observees : null;
            }

            if ($code === '' || $libelle === '') {
                continue;
            }
            $vus[$code] = true;

            $existant = $this->posteComptableRepository->trouverParCode($code);
            if ($existant instanceof PosteComptable) {
                $identique = $existant->getLibelle() === $libelle
                    && $existant->getCategorieDefaut() === $cat
                    && $existant->getCategoriesObservees() === $observees;
                if ($identique) {
                    ++$rapport['ignores'];
                    continue;
                }
                ++$rapport['modifies'];
                $rapport['details'][] = "modifie {$code}";
                if (!$dryRun) {
                    $existant->setLibelle($libelle);
                    $existant->setCategorieDefaut($cat);
                    $existant->setCategoriesObservees($observees);
                }
                continue;
            }

            ++$rapport['crees'];
            $rapport['details'][] = "cree {$code}";
            if (!$dryRun) {
                $this->em->persist(new PosteComptable($code, $libelle, $cat, $observees));
            }
        }

        // Conserver les 12 postes hors Oracle déjà présents
        if ($formatOracle && !$dryRun) {
            foreach (self::POSTES_HORS_ORACLE as $codeHors) {
                if (isset($vus[$codeHors])) {
                    continue;
                }
                $existant = $this->posteComptableRepository->trouverParCode($codeHors);
                if ($existant instanceof PosteComptable) {
                    $vus[$codeHors] = true;
                    ++$rapport['ignores'];
                    $rapport['details'][] = "conserve hors-oracle {$codeHors}";
                } elseif (isset($categoriesConnues[$codeHors])) {
                    $info = $categoriesConnues[$codeHors];
                    $this->em->persist(new PosteComptable(
                        $codeHors,
                        $info['libelle'],
                        $info['categorie'],
                        $info['observees'],
                    ));
                    $vus[$codeHors] = true;
                    ++$rapport['crees'];
                    $rapport['details'][] = "cree hors-oracle {$codeHors}";
                }
            }
        }

        if (!$dryRun && !$formatOracle) {
            foreach ($this->posteComptableRepository->findAll() as $p) {
                if (!isset($vus[$p->getCode()])) {
                    $this->em->remove($p);
                    $rapport['details'][] = 'supprime '.$p->getCode();
                }
            }
        }
    }

    /**
     * @return array<string, array{libelle: string, categorie: CategoriePosteComptable, observees: ?string}>
     */
    private function chargerCategoriesPostesObserves(): array
    {
        $chemin = dirname(__DIR__, 5).'/resources/sof/referentiel/postes-comptables.csv';
        if (!is_file($chemin)) {
            return [];
        }
        $out = [];
        foreach ($this->lireCsv($chemin) as $ligne) {
            $code = trim((string) ($ligne['code'] ?? ''));
            if ($code === '') {
                continue;
            }
            $out[$code] = [
                'libelle' => trim((string) ($ligne['libelle'] ?? $code)),
                'categorie' => CategoriePosteComptable::tryFrom(strtoupper(trim((string) ($ligne['categorie_defaut'] ?? 'TPG'))))
                    ?? CategoriePosteComptable::TPG,
                'observees' => ($o = trim((string) ($ligne['categories_observees'] ?? ''))) !== '' ? $o : null,
            ];
        }

        return $out;
    }

    private function viderRubriquesRecettes(): void
    {
        // Ordre enfants → parents
        $codes = $this->em->createQuery('SELECT r.code FROM '.RubriqueRecette::class.' r ORDER BY r.niveau DESC')
            ->getSingleColumnResult();
        foreach ($codes as $code) {
            $r = $this->rubriqueRecetteRepository->findByCode((string) $code);
            if ($r instanceof RubriqueRecette) {
                $this->em->remove($r);
            }
        }
        $this->em->flush();
    }

    private function viderRubriquesDepenses(): void
    {
        $codes = $this->em->createQuery('SELECT r.code FROM '.RubriqueDepense::class.' r ORDER BY r.niveau DESC')
            ->getSingleColumnResult();
        foreach ($codes as $code) {
            $r = $this->rubriqueDepenseRepository->findByCode((string) $code);
            if ($r instanceof RubriqueDepense) {
                $this->em->remove($r);
            }
        }
        $this->em->flush();
    }

    private function resoudreFichier(string $fichier): string
    {
        if (is_file($fichier)) {
            return $fichier;
        }
        $local = dirname(__DIR__, 5).'/resources/sof/referentiel/'.basename($fichier);
        if (is_file($local)) {
            return $local;
        }
        throw new DonneesInvalidesException(sprintf('Fichier CSV introuvable : %s', $fichier));
    }

    /**
     * @return list<array<string, string>>
     */
    private function lireCsv(string $chemin): array
    {
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            throw new DonneesInvalidesException('Impossible de lire le CSV.');
        }
        $entetes = fgetcsv($fh, 0, ';');
        if (!is_array($entetes)) {
            fclose($fh);
            throw new DonneesInvalidesException('CSV vide.');
        }
        $entetes = array_map(static fn ($h) => strtolower(trim((string) $h)), $entetes);
        $lignes = [];
        while (($row = fgetcsv($fh, 0, ';')) !== false) {
            $assoc = [];
            foreach ($entetes as $i => $cle) {
                $assoc[$cle] = (string) ($row[$i] ?? '');
            }
            $lignes[] = $assoc;
        }
        fclose($fh);

        return $lignes;
    }

    private function nettoyerLibelle(string $libelle): string
    {
        $t = preg_replace('/^\.+\s*/', '', trim($libelle)) ?? trim($libelle);
        $t = preg_replace('/^\s*-\s*/', '', $t) ?? $t;

        return trim($t);
    }

    private function extraireCodeTofe(mixed $brut, mixed $note): ?string
    {
        $s = trim((string) $brut);
        if ($s === '' || !ctype_digit($s) || (int) $s < 1 || (int) $s > 99) {
            // Montants erronés rejetés ; tenter préfixe note « 11.… »
            if (is_string($note) && preg_match('/(\d{1,2})\./', $note, $m) === 1) {
                return (string) (int) $m[1];
            }

            return null;
        }

        return (string) (int) $s;
    }

    private function infererSectionRecette(string $libelle, string $code, SectionRecette $courante): SectionRecette
    {
        $u = mb_strtoupper($libelle);
        if (str_contains($u, 'PETROLE') && !str_contains($u, 'HORS')) {
            return SectionRecette::PETROLE;
        }
        if (str_contains($u, 'EMPRUNT') || in_array($code, ['AUU', 'AV', 'AW', 'AX', 'AY', 'AY2', 'AY3'], true)) {
            return SectionRecette::EMPRUNT;
        }
        if (str_contains($u, 'NON BUDGET') || str_starts_with($code, 'AA')) {
            return SectionRecette::NON_BUDGETAIRE;
        }
        if (str_contains($u, 'AFFECT')) {
            return SectionRecette::RECETTES_AFFECTEES;
        }
        if (str_contains($u, 'NON FISCAL')) {
            return SectionRecette::RECETTES_NON_FISCALES;
        }
        if (str_contains($u, 'FISCAL') || str_contains($u, 'DOUANE') || str_contains($u, 'IMPOT') || str_contains($u, 'TAXE')) {
            return SectionRecette::RECETTES_FISCALES;
        }

        return $courante;
    }

    private function estRacineRecette(string $libelle, string $codeBrut): bool
    {
        $u = mb_strtoupper($libelle);

        return $codeBrut === '' && (
            $u === 'PETROLE'
            || str_contains($u, 'RECETTES HORS')
            || str_starts_with($u, 'TOTAL')
            || $u === 'EMPRUNTS'
            || str_contains($u, 'NON BUDGET')
        );
    }

    private function estGroupeRecette(string $libelle): bool
    {
        $u = mb_strtoupper($libelle);

        return (bool) preg_match('/^(PETROLE|RECETTES |[A-G]\.|Emprunts|Recettes non)/u', $libelle)
            || str_contains($u, 'TAXES SUR')
            || str_contains($u, 'IMPOTS SUR')
            || str_contains($u, 'T.V.A');
    }

    private function estLigneTotaleRecette(string $libelle): bool
    {
        $u = mb_strtoupper($libelle);

        return str_starts_with($u, 'TOTAL')
            || str_contains($u, 'EN MILLIONS')
            || str_contains($u, 'MONTANT IMPOT')
            || str_contains($u, 'TVA BRUTE');
    }

    private function estRacineDepense(string $libelle, string $codeBrut): bool
    {
        $u = mb_strtoupper($libelle);

        return $codeBrut === '' && (
            str_contains($u, 'DEPENSES SUR')
            || str_contains($u, 'SANS ORDONNANCEMENT')
            || str_starts_with($u, 'TOTAL')
        );
    }

    private function parserOui(mixed $v): bool
    {
        if (is_bool($v)) {
            return $v;
        }
        $s = strtolower(trim((string) $v));

        return in_array($s, ['1', 'true', 'oui', 'yes', 'o'], true);
    }

    private function premierParentLigne(string $parentLigneRd): ?int
    {
        $parts = preg_split('/[,\s]+/', trim($parentLigneRd)) ?: [];
        foreach ($parts as $p) {
            if ($p !== '' && ctype_digit($p)) {
                return (int) $p;
            }
        }

        return null;
    }

    private function sectionDepuisSource(
        string $source,
        string $libelle,
        string $code,
        SectionRecette $courante,
    ): SectionRecette {
        $s = strtoupper(trim($source));
        if ($s === 'PETROLE') {
            return SectionRecette::PETROLE;
        }
        if (in_array($s, ['DOUANES', 'IMPOTS', 'TVA_DC'], true)) {
            return SectionRecette::RECETTES_FISCALES;
        }
        if ($s === 'AAE' || str_starts_with($s, 'CORR')) {
            return SectionRecette::RECETTES_NON_FISCALES;
        }
        if ($s === 'MANUELLES') {
            return SectionRecette::RECETTES_AFFECTEES;
        }

        return $this->infererSectionRecette($libelle, $code, $courante);
    }

    private function natureDepuisLibelleDepense(string $libelle): NatureDepense
    {
        $u = mb_strtoupper($libelle);
        if (str_contains($u, 'ANTÉRIEUR') || str_contains($u, 'ANTERIEUR') || str_contains($u, 'EX ANT')) {
            return NatureDepense::EX_ANTERIEUR;
        }
        if (str_contains($u, 'SANS ORDONNANCEMENT')) {
            return NatureDepense::SANS_ORDONNANCEMENT;
        }

        return NatureDepense::EXERCICE_COURANT;
    }

    private function normaliserNif(string $nif): ?string
    {
        $t = trim($nif);
        if ($t === '' || str_ends_with($t, '_')) {
            return null;
        }
        // NIF de remplacement RD Model (739565_, 784052_) déjà filtrés ; espaces internes retirés
        $compact = preg_replace('/\s+/', '', $t) ?? $t;

        return $compact !== '' ? $compact : null;
    }
}
