<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CodeBeac;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\SocieteTypePetrole;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeRecettePetroliere;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\TypeRecetteTransfert;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielPetroleRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\ComptesPetroleReferentiel;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Référentiel des recettes pétrolières : types de recettes, comptes (couples compte × nature),
 * sociétés et sociétés par type. Une méthode par action ; la ressource choisit la validation.
 *
 * Les colonnes historiques lues par les calculs existants (sof_compte_extraction.type,
 * sof_code_beac.type) sont tenues à jour depuis la ligne SROT du type.
 */
final class ReferentielPetroleService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 2000;

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'types' => [
            'code' => 'code',
            'libelle' => 'libelle', 'libelle_du_bloc' => 'libelle',
            'ligne_srot' => 'ligne_srot',
            'codes_op_beac' => 'codes_beac', 'codes_beac' => 'codes_beac',
            'ordre' => 'ordre',
            'statut' => 'actif', 'actif' => 'actif',
        ],
        'comptes' => [
            'type' => 'type',
            'compte' => 'compte',
            'nature' => 'nature',
            'fichier' => 'fichier', 'cle_fichier' => 'fichier',
            'libelle' => 'libelle',
            'valide_du' => 'valide_du',
            'valide_au' => 'valide_au',
            'statut' => 'actif', 'actif' => 'actif',
        ],
        'societes' => [
            'matricule' => 'matricule',
            // Clé NIF (suffixe) prioritaire sur la colonne NIF complète du classeur modèle.
            'cle_nif' => 'nif', 'champ_nif' => 'nif', 'nif' => 'nif',
            'nom' => 'nom',
            'rattachee_a' => 'societe_principale', 'societe_principale' => 'societe_principale',
            'liste_tva' => 'liste_tva',
            'statut' => 'actif', 'actif' => 'actif',
        ],
        'societes-types' => [
            'type' => 'type',
            'matricule' => 'societe', 'societe' => 'societe', 'societe_matricule' => 'societe',
            'ordre' => 'ordre',
            'valide_du' => 'valide_du',
            'valide_au' => 'valide_au',
        ],
    ];

    public function __construct(
        private readonly ReferentielPetroleRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<string, mixed> $requete paramètres de la liste (q, page, par_page, tri, ordre, filtres)
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, par_page: int, pages: int}
     */
    public function lister(string $ressource, array $requete): array
    {
        $criteres = $this->criteres($ressource, $requete);
        $resultat = $this->repository->paginer($ressource, $criteres);
        $parPage = (int) $criteres['par_page'];

        return [
            'items' => $resultat['items'],
            'total' => $resultat['total'],
            'page' => $resultat['page'],
            'par_page' => $parPage,
            'pages' => max(1, (int) ceil($resultat['total'] / $parPage)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $ressource, string $cle): array
    {
        $this->exigerRessource($ressource);

        return $this->repository->trouver($ressource, $cle)
            ?? throw new DonneesInvalidesException('Cet élément est introuvable (il a peut-être été retiré).');
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(string $ressource, array $donnees): array
    {
        $this->exigerRessource($ressource);
        // Une seule écriture (flush) par action : elle est atomique. La validation lève avant toute écriture.
        $cle = $this->enregistrer($ressource, null, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('CREER', $ressource, $cle, null, $apres);

        return $apres;
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function modifier(string $ressource, string $cle, array $donnees): array
    {
        $avant = $this->detail($ressource, $cle);
        $this->enregistrer($ressource, $cle, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('MODIFIER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Désactive sans supprimer : statut inactif (types, sociétés) ou fin de validité
     * (comptes, sociétés par type ; aujourd'hui par défaut, dernier jour inclus).
     *
     * @return array<string, mixed>
     */
    public function desactiver(string $ressource, string $cle, ?string $valideAu = null): array
    {
        $avant = $this->detail($ressource, $cle);
        $avecDate = $valideAu !== null && trim($valideAu) !== '';
        $date = $avecDate
            ? $this->date($valideAu, 'valide_au')
            : new \DateTimeImmutable('today');

        switch ($ressource) {
            case 'types':
                $this->type($cle)->setActif(false);
                break;
            case 'societes':
                $this->societe($cle)->setActif(false);
                break;
            case 'comptes':
                $compte = $this->compte($cle);
                if ($avecDate) {
                    $this->exigerFinApresDebut($compte->getValideDu(), $date);
                    $compte->setValideAu($date)
                        ->setActif($date >= new \DateTimeImmutable('today'))
                        ->setModifiePar($this->acteur());
                } else {
                    // Statut inactif (sans date) : le compte disparaît du filtre « Actifs ».
                    $compte->setActif(false)
                        ->setValideAu(null)
                        ->setModifiePar($this->acteur());
                }
                break;
            case 'societes-types':
                $ligne = $this->societeType($cle);
                $this->exigerFinApresDebut($ligne->getValideDu(), $date);
                $ligne->setValideAu($date);
                break;
        }
        $this->em->flush();

        $apres = $this->detail($ressource, $cle);
        $this->journaliser('DESACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Réactive une ligne : statut actif (types, sociétés, comptes) ou fin de validité levée.
     *
     * @return array<string, mixed>
     */
    public function reactiver(string $ressource, string $cle): array
    {
        $avant = $this->detail($ressource, $cle);

        switch ($ressource) {
            case 'types':
                $this->type($cle)->setActif(true);
                break;
            case 'societes':
                $this->societe($cle)->setActif(true);
                break;
            case 'comptes':
                $this->compte($cle)
                    ->setActif(true)
                    ->setValideAu(null)
                    ->setModifiePar($this->acteur());
                break;
            case 'societes-types':
                $this->societeType($cle)->setValideAu(null);
                break;
        }
        $this->em->flush();

        $apres = $this->detail($ressource, $cle);
        $this->journaliser('REACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Excel de la liste filtrée (toutes les pages).
     *
     * @param array<string, mixed> $requete
     *
     * @return array{nom: string, contenu: string}
     */
    public function exporter(string $ressource, array $requete): array
    {
        $criteres = $this->criteres($ressource, $requete);
        $criteres['par_page'] = null;
        $criteres['page'] = 1;
        $items = $this->repository->paginer($ressource, $criteres)['items'];
        [$titre, $entetes, $lignes] = $this->tableauExport($ressource, $items);

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle($titre);
        foreach ([$entetes, ...$lignes] as $i => $ligne) {
            foreach (array_values($ligne) as $j => $valeur) {
                $cellule = Coordinate::stringFromColumnIndex($j + 1).($i + 1);
                if (is_int($valeur)) {
                    $feuille->setCellValueExplicit($cellule, $valeur, DataType::TYPE_NUMERIC);
                } else {
                    $feuille->setCellValueExplicit($cellule, (string) ($valeur ?? ''), DataType::TYPE_STRING);
                }
            }
        }
        $derniere = Coordinate::stringFromColumnIndex(count($entetes));
        $style = $feuille->getStyle('A1:'.$derniere.'1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E6650');
        for ($j = 1; $j <= count($entetes); ++$j) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($j))->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_petrole_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('recettes-petrolieres-%s-%s.xlsx', $ressource, (new \DateTimeImmutable())->format('Ymd')),
            'contenu' => $contenu,
        ];
    }

    /**
     * Aperçu d'un import (lignes lues du fichier Excel, en-têtes normalisés) : rien n'est écrit.
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return array{crees: int, modifies: int, ignores: int, apercu: list<array<string, mixed>>}
     */
    public function apercuImport(string $ressource, array $lignes): array
    {
        $this->exigerRessource($ressource);
        $this->exigerTailleImport($lignes);
        $resultat = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'apercu' => []];

        foreach ($lignes as $ligne) {
            $donnees = $this->donneesImport($ressource, $ligne);
            $cle = $this->cleExistante($ressource, $donnees);
            $motif = null;
            try {
                $this->enregistrer($ressource, $cle, $donnees, true);
                $action = $cle === null ? 'creer' : 'modifier';
                ++$resultat[$cle === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException $e) {
                $action = 'erreur';
                $motif = $this->motif($e);
                ++$resultat['ignores'];
            }
            $resultat['apercu'][] = ['action' => $action]
                + $this->resumeImport($ressource, $donnees)
                + ($motif !== null ? ['motif' => $motif] : []);
        }

        return $resultat;
    }

    /**
     * Import : chaque ligne valide est créée ou modifiée ; les lignes en erreur sont ignorées.
     *
     * @param list<array<string, mixed>> $lignes
     *
     * @return array{crees: int, modifies: int, ignores: int, erreurs: list<array{ligne: int, motif: string}>}
     */
    public function importer(string $ressource, array $lignes): array
    {
        $this->exigerRessource($ressource);
        $this->exigerTailleImport($lignes);
        $resultat = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'erreurs' => []];

        foreach ($lignes as $i => $ligne) {
            $donnees = $this->donneesImport($ressource, $ligne);
            $cle = $this->cleExistante($ressource, $donnees);
            try {
                $avant = $cle !== null ? $this->detail($ressource, $cle) : null;
                $nouvelleCle = $this->enregistrer($ressource, $cle, $donnees, false);
                $this->journaliser('IMPORTER', $ressource, $nouvelleCle, $avant, $this->detail($ressource, $nouvelleCle));
                ++$resultat[$cle === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException $e) {
                ++$resultat['ignores'];
                // Ligne 1 = en-têtes du fichier.
                $resultat['erreurs'][] = ['ligne' => $i + 2, 'motif' => $this->motif($e)];
            }
        }

        return $resultat;
    }

    /**
     * Listes des formulaires et des filtres (types, lignes SROT, sociétés).
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->repository->options();
    }

    // ------------------------------------------------------------------
    // Critères de liste
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    private function criteres(string $ressource, array $requete): array
    {
        $this->exigerRessource($ressource);

        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);
        if (!in_array($parPage, self::PAR_PAGE_AUTORISES, true)) {
            $parPage = self::PAR_PAGE_DEFAUT;
        }
        $page = filter_var($requete['page'] ?? null, FILTER_VALIDATE_INT);

        $tri = trim((string) ($requete['tri'] ?? ''));
        if ($tri !== '' && !in_array($tri, $this->repository->trisAutorises($ressource), true)) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }

        $statut = (string) ($requete['statut'] ?? 'actifs');
        $type = trim((string) ($requete['type'] ?? ''));
        $role = mb_strtolower(trim((string) ($requete['role'] ?? '')));
        $societe = trim((string) ($requete['societe'] ?? ''));
        $valideAu = trim((string) ($requete['valide_au'] ?? ''));
        $listeTva = $requete['liste_tva'] ?? null;

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => $parPage,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'type' => $type !== '' ? mb_strtoupper($type) : null,
            'role' => in_array($role, ['transfert', 'recette'], true) ? $role : null,
            'societe' => $societe !== '' ? $societe : null,
            'valide_au' => $valideAu !== '' ? $this->date($valideAu, 'valide_au')->format('Y-m-d') : null,
            'liste_tva' => $listeTva === null || $listeTva === '' ? null : $this->booleen($listeTva),
        ];
    }

    // ------------------------------------------------------------------
    // Écritures (une méthode de validation par ressource)
    // ------------------------------------------------------------------

    /**
     * Valide puis, hors simulation, écrit. Renvoie la clé de la ligne.
     *
     * @param array<string, mixed> $donnees
     */
    private function enregistrer(string $ressource, ?string $cle, array $donnees, bool $simuler): string
    {
        return match ($ressource) {
            'types' => $this->enregistrerType($cle, $donnees, $simuler),
            'comptes' => $this->enregistrerCompte($cle, $donnees, $simuler),
            'societes' => $this->enregistrerSociete($cle, $donnees, $simuler),
            'societes-types' => $this->enregistrerSocieteType($cle, $donnees, $simuler),
            default => throw new DonneesInvalidesException('Liste inconnue.'),
        };
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerType(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->type($cle) : null;

        if ($entite === null) {
            $code = mb_strtoupper(trim((string) ($d['code'] ?? '')));
            if ($code === '') {
                $erreurs['code'] = 'Le code est obligatoire.';
            } elseif (preg_match('/^[A-Z][A-Z0-9_]{0,31}$/', $code) !== 1) {
                $erreurs['code'] = 'Le code s’écrit en majuscules, sans espace (lettres, chiffres, « _ »), 32 caractères au plus.';
            } elseif ($this->em->find(TypeRecettePetroliere::class, $code) instanceof TypeRecettePetroliere) {
                $erreurs['code'] = sprintf('Le type « %s » existe déjà.', $code);
            }
        } else {
            $code = $entite->getCode();
            $demande = mb_strtoupper(trim((string) ($d['code'] ?? '')));
            if ($demande !== '' && $demande !== $code) {
                $erreurs['code'] = 'Le code d’un type ne se modifie pas.';
            }
        }

        $libelle = $entite?->getLibelle() ?? '';
        if ($entite === null || array_key_exists('libelle', $d)) {
            $libelle = trim((string) ($d['libelle'] ?? ''));
            if ($libelle === '') {
                $erreurs['libelle'] = 'Le libellé du bloc est obligatoire.';
            } elseif (mb_strlen($libelle) > 255) {
                $erreurs['libelle'] = 'Le libellé ne doit pas dépasser 255 caractères.';
            }
        }

        $ligneSrot = $entite?->getLigneSrot();
        if (array_key_exists('ligne_srot', $d)) {
            $codeSrot = $this->premierMot($d['ligne_srot']);
            if ($codeSrot === '') {
                $ligneSrot = null;
            } elseif (!$this->repository->ligneSrotEstFeuilleActive($codeSrot)) {
                $erreurs['ligne_srot'] = 'Choisissez une ligne active de la Nomenclature SROT recettes (une ligne sans sous-ligne).';
            } else {
                $ligneSrot = $this->em->find(RubriqueRecette::class, $codeSrot);
            }
        }

        $codesActuels = $entite !== null ? $this->codesBeacDuType($entite) : [];
        $codesBeac = null;
        if (array_key_exists('codes_beac', $d)) {
            $codesBeac = $this->listeCodes($d['codes_beac']);
            foreach ($codesBeac as $codeBeac) {
                if (preg_match('/^[A-Z0-9_]{1,32}$/', $codeBeac) !== 1) {
                    $erreurs['codes_beac'] = sprintf('Code OP BEAC « %s » invalide (lettres, chiffres, « _ »).', $codeBeac);
                    break;
                }
                $existant = $this->em->find(CodeBeac::class, $codeBeac);
                $typeExistant = $existant?->getTypeRecette()?->getCode();
                if ($typeExistant !== null && $typeExistant !== $code) {
                    $erreurs['codes_beac'] = sprintf('Le code OP BEAC « %s » est déjà rattaché au type %s.', $codeBeac, $typeExistant);
                    break;
                }
            }
        }
        $qualification = $this->typeQualification($ligneSrot);
        if (($codesBeac ?? array_keys($codesActuels)) !== [] && !isset($erreurs['ligne_srot']) && $qualification === null) {
            $erreurs['codes_beac'] ??= sprintf(
                'Un code OP BEAC qualifie un transfert vers une ligne SROT pétrolière : choisissez d’abord une de ces lignes (%s).',
                implode(', ', $this->lignesQualifiables()),
            );
        }

        $ordre = $entite?->getOrdre();
        if (array_key_exists('ordre', $d) && trim((string) $d['ordre']) !== '') {
            $ordre = $this->entierPositif($d['ordre'], 'ordre', $erreurs);
        }
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);

        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        if ($simuler) {
            return $code;
        }

        $ancienneLigne = $entite?->getLigneSrot()?->getCode();
        if ($entite === null) {
            $entite = new TypeRecettePetroliere($code, $libelle);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setLigneSrot($ligneSrot)
            ->setOrdre($ordre ?? $this->repository->ordreSuivantType())
            ->setActif($actif);

        // Colonnes historiques lues par la qualification et la consolidation.
        $valeurQualification = $qualification?->value;
        if ($codesBeac !== null) {
            foreach ($codesActuels as $codeActuel => $codeBeac) {
                if (!in_array($codeActuel, $codesBeac, true)) {
                    $this->em->remove($codeBeac);
                }
            }
            foreach ($codesBeac as $codeBeac) {
                $entree = $codesActuels[$codeBeac] ?? $this->em->find(CodeBeac::class, $codeBeac);
                if (!$entree instanceof CodeBeac) {
                    $entree = new CodeBeac($codeBeac, (string) $valeurQualification);
                    $this->em->persist($entree);
                }
                $entree->setTypeRecette($entite)->setType((string) $valeurQualification);
            }
        }
        if ($ancienneLigne !== $ligneSrot?->getCode()) {
            foreach ($this->codesBeacDuType($entite) as $codeBeac) {
                $codeBeac->setType((string) $valeurQualification);
            }
            foreach ($this->comptesDuType($entite) as $compte) {
                $compte->setType($valeurQualification);
            }
        }
        $this->em->flush();

        return $code;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerCompte(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->compte($cle) : null;

        $type = $entite?->getTypeRecette();
        if ($entite === null || array_key_exists('type', $d)) {
            $codeType = mb_strtoupper($this->premierMot($d['type'] ?? ''));
            $type = $codeType !== '' ? $this->em->find(TypeRecettePetroliere::class, $codeType) : null;
            if ($codeType === '') {
                $erreurs['type'] = 'Le type de recette est obligatoire.';
            } elseif (!$type instanceof TypeRecettePetroliere) {
                $erreurs['type'] = sprintf('Type de recette « %s » inconnu.', $codeType);
            } elseif (!$type->isActif() && $type !== $entite?->getTypeRecette()) {
                $erreurs['type'] = sprintf('Le type %s est désactivé.', $type->getCode());
            }
        }

        $compte = $entite?->getCompte() ?? '';
        if ($entite === null || array_key_exists('compte', $d)) {
            $compte = trim((string) ($d['compte'] ?? ''));
            if ($compte === '') {
                $erreurs['compte'] = 'Le compte est obligatoire.';
            } elseif (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1) {
                $erreurs['compte'] = 'Le compte s’écrit au format 9999-999 (ex. 4783-51).';
            }
        }

        $nature = $entite?->getNature();
        if ($entite === null || array_key_exists('nature', $d)) {
            $nature = $this->nature($d['nature'] ?? null, $erreurs);
        }

        $libelle = $entite?->getLibelle() ?? '';
        if ($entite === null || array_key_exists('libelle', $d)) {
            $libelle = trim((string) ($d['libelle'] ?? ''));
            if ($libelle === '') {
                $erreurs['libelle'] = 'Le libellé est obligatoire.';
            } elseif (mb_strlen($libelle) > 255) {
                $erreurs['libelle'] = 'Le libellé ne doit pas dépasser 255 caractères.';
            }
        }

        $fichier = $entite?->getFichier();
        if ($entite === null || array_key_exists('fichier', $d) || array_key_exists('compte', $d) || array_key_exists('nature', $d)) {
            $fichierSaisi = array_key_exists('fichier', $d) ? trim((string) ($d['fichier'] ?? '')) : null;
            if ($fichierSaisi !== null && $fichierSaisi !== '') {
                $fichier = $fichierSaisi;
            } elseif (!isset($erreurs['compte']) && !isset($erreurs['nature'])) {
                $fichier = ComptesPetroleReferentiel::cleFichier($compte, $nature);
            }
            if ($fichier !== null && mb_strlen($fichier) > 128) {
                $erreurs['fichier'] = 'Le fichier ne doit pas dépasser 128 caractères.';
            }
        }

        [$valideDu, $valideAu] = $this->periode($d, $entite?->getValideDu(), $entite?->getValideAu(), $erreurs);

        if (!isset($erreurs['compte']) && !isset($erreurs['nature'])) {
            $doublons = $this->repository->comptesMemeCouple($compte, $nature, $entite?->getId());
            if ($doublons !== []) {
                $erreurs['compte'] = sprintf(
                    'Le couple %s × %s existe déjà%s : modifiez sa période plutôt que d’en créer un second.',
                    $compte,
                    $nature !== null ? 'nature '.$nature : 'toutes natures',
                    $this->libellePeriode($doublons[0]['valide_du'], $doublons[0]['valide_au']),
                );
            }
        }

        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        if ($simuler) {
            return (string) ($entite?->getId() ?? '');
        }

        $typeChange = $type !== $entite?->getTypeRecette();
        if ($entite === null) {
            $entite = new CompteExtraction(FamilleCompteExtraction::PETROLE, $compte, $libelle, $nature);
            $entite->setOrdre($this->repository->ordreSuivantCompte())->setCreePar($this->acteur());
            $this->em->persist($entite);
        } else {
            $entite->setModifiePar($this->acteur());
        }
        $actif = array_key_exists('actif', $d)
            ? $this->booleen($d['actif'])
            : ($valideAu === null || $valideAu >= new \DateTimeImmutable('today'));
        $entite->setCompte($compte)
            ->setNature($nature)
            ->setFichier($fichier)
            ->setLibelle($libelle)
            ->setTypeRecette($type)
            ->setValideDu($valideDu)
            ->setValideAu($valideAu)
            ->setActif($actif);
        if ($typeChange) {
            // Colonne historique lue par la consolidation : type de qualification de la ligne SROT.
            $entite->setType($this->typeQualification($type?->getLigneSrot())?->value);
        }
        $this->em->flush();

        return (string) $entite->getId();
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerSociete(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->societe($cle) : null;

        $nif = $entite?->getChampNif();
        if (array_key_exists('nif', $d)) {
            $nif = trim((string) $d['nif']);
            $nif = $nif !== '' ? $nif : null;
            if ($nif !== null && mb_strlen($nif) > 64) {
                $erreurs['nif'] = 'La clé_NIF ne doit pas dépasser 64 caractères.';
            }
        }

        if ($entite === null) {
            $matricule = trim((string) ($d['matricule'] ?? ''));
            if ($matricule === '') {
                $erreurs['matricule'] = 'Le matricule est obligatoire.';
            } elseif (preg_match('/^[0-9A-Za-z]{1,32}$/', $matricule) !== 1) {
                $erreurs['matricule'] = 'Le matricule ne contient que des chiffres et des lettres (32 au plus).';
            } elseif (($existante = $this->em->find(SocietePetroliere::class, $matricule)) instanceof SocietePetroliere) {
                $erreurs['matricule'] = sprintf('Le matricule %s existe déjà (%s).', $matricule, $existante->getNom());
            }
        } else {
            $matricule = $entite->getMatricule();
            $demande = trim((string) ($d['matricule'] ?? ''));
            if ($demande !== '' && $demande !== $matricule) {
                $erreurs['matricule'] = 'Le matricule d’une société ne se modifie pas.';
            }
        }

        $nom = $entite?->getNom() ?? '';
        if ($entite === null || array_key_exists('nom', $d)) {
            $nom = trim((string) ($d['nom'] ?? ''));
            if ($nom === '') {
                $erreurs['nom'] = 'Le nom est obligatoire.';
            } elseif (mb_strlen($nom) > 255) {
                $erreurs['nom'] = 'Le nom ne doit pas dépasser 255 caractères.';
            }
        }

        $principale = $entite?->getSocietePrincipale();
        if (array_key_exists('societe_principale', $d)) {
            $matriculePrincipale = $this->premierMot($d['societe_principale']);
            $principale = null;
            if ($matriculePrincipale !== '') {
                $principale = $this->em->find(SocietePetroliere::class, $matriculePrincipale);
                if (!$principale instanceof SocietePetroliere) {
                    $erreurs['societe_principale'] = sprintf('Aucune société de matricule %s.', $matriculePrincipale);
                } elseif ($matriculePrincipale === $matricule) {
                    $erreurs['societe_principale'] = 'Une société ne peut pas être rattachée à elle-même.';
                } elseif ($principale->getSocietePrincipale() !== null) {
                    $erreurs['societe_principale'] = sprintf(
                        '%s est elle-même rattachée à %s : choisissez la société principale.',
                        $principale->getNom(),
                        $principale->getSocietePrincipale()->getNom(),
                    );
                }
            }
        }

        $listeTva = array_key_exists('liste_tva', $d) ? $this->booleen($d['liste_tva']) : ($entite?->isListeTva() ?? false);
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);

        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        if ($simuler) {
            return $matricule;
        }

        if ($entite === null) {
            $entite = new SocietePetroliere($matricule, $nom, $nif);
            $this->em->persist($entite);
        }
        $entite->setNom($nom);
        $entite->setChampNif($nif);
        $entite->setSocietePrincipale($principale instanceof SocietePetroliere ? $principale : null)
            ->setListeTva($listeTva)
            ->setActif($actif);
        $this->em->flush();

        return $matricule;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerSocieteType(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->societeType($cle) : null;

        $type = $entite?->getType();
        if ($entite === null || array_key_exists('type', $d)) {
            $codeType = mb_strtoupper($this->premierMot($d['type'] ?? ''));
            $type = $codeType !== '' ? $this->em->find(TypeRecettePetroliere::class, $codeType) : null;
            if ($codeType === '') {
                $erreurs['type'] = 'Le type de recette est obligatoire.';
            } elseif (!$type instanceof TypeRecettePetroliere) {
                $erreurs['type'] = sprintf('Type de recette « %s » inconnu.', $codeType);
            }
        }

        $societe = $entite?->getSociete();
        if ($entite === null || array_key_exists('societe', $d)) {
            $matricule = $this->premierMot($d['societe'] ?? '');
            $societe = $matricule !== '' ? $this->em->find(SocietePetroliere::class, $matricule) : null;
            if ($matricule === '') {
                $erreurs['societe'] = 'La société est obligatoire.';
            } elseif (!$societe instanceof SocietePetroliere) {
                $erreurs['societe'] = sprintf('Aucune société de matricule %s : ajoutez-la d’abord dans l’onglet Sociétés.', $matricule);
            }
        }

        $ordre = $entite?->getOrdre();
        if (array_key_exists('ordre', $d) && trim((string) $d['ordre']) !== '') {
            $ordre = $this->entierPositif($d['ordre'], 'ordre', $erreurs);
        }

        [$valideDu, $valideAu] = $this->periode($d, $entite?->getValideDu(), $entite?->getValideAu(), $erreurs);

        if ($type instanceof TypeRecettePetroliere && $societe instanceof SocietePetroliere
            && !isset($erreurs['valide_du']) && !isset($erreurs['valide_au'])
        ) {
            foreach ($this->repository->societesTypesMemeCouple($type->getCode(), $societe->getMatricule(), $entite?->getId()) as $autre) {
                if ($this->periodesSeChevauchent($valideDu, $valideAu, $autre['valide_du'], $autre['valide_au'])) {
                    $erreurs['societe'] = sprintf(
                        '%s figure déjà dans le bloc %s%s.',
                        $societe->getNom(),
                        $type->getCode(),
                        $this->libellePeriode($autre['valide_du'], $autre['valide_au']),
                    );
                    break;
                }
            }
        }

        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        if ($simuler || !$type instanceof TypeRecettePetroliere || !$societe instanceof SocietePetroliere) {
            return (string) ($entite?->getId() ?? '');
        }

        if ($entite === null) {
            $entite = new SocieteTypePetrole($type, $societe);
            $this->em->persist($entite);
        }
        $entite->setType($type)
            ->setSociete($societe)
            ->setOrdre($ordre ?? $this->repository->ordreSuivantSocieteType($type->getCode()))
            ->setValideDu($valideDu)
            ->setValideAu($valideAu);
        $this->em->flush();

        return (string) $entite->getId();
    }

    // ------------------------------------------------------------------
    // Import : en-têtes du fichier → champs du formulaire
    // ------------------------------------------------------------------

    /**
     * Cellules non vides seulement : une cellule vide laisse la valeur actuelle.
     * La nature « Toutes » d'un compte est la nature vide.
     *
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function donneesImport(string $ressource, array $ligne): array
    {
        $donnees = [];
        foreach (self::COLONNES_IMPORT[$ressource] as $entete => $champ) {
            $valeur = trim((string) ($ligne[$entete] ?? ''));
            if ($valeur === '' || array_key_exists($champ, $donnees)) {
                continue;
            }
            $donnees[$champ] = $valeur;
        }
        if ($ressource === 'comptes' && isset($donnees['nature']) && mb_strtolower((string) $donnees['nature']) === 'toutes') {
            $donnees['nature'] = '';
        }

        return $donnees;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function cleExistante(string $ressource, array $d): ?string
    {
        switch ($ressource) {
            case 'types':
                $code = mb_strtoupper(trim((string) ($d['code'] ?? '')));

                return $code !== '' && $this->em->find(TypeRecettePetroliere::class, $code) instanceof TypeRecettePetroliere
                    ? $code
                    : null;
            case 'comptes':
                $compte = trim((string) ($d['compte'] ?? ''));
                $erreurs = [];
                $nature = $this->nature($d['nature'] ?? null, $erreurs);
                if ($compte === '' || $erreurs !== []) {
                    return null;
                }
                $existants = $this->repository->comptesMemeCouple($compte, $nature, null);

                return $existants !== [] ? (string) $existants[0]['id'] : null;
            case 'societes':
                $matricule = trim((string) ($d['matricule'] ?? ''));

                return $matricule !== '' && $this->em->find(SocietePetroliere::class, $matricule) instanceof SocietePetroliere
                    ? $matricule
                    : null;
            case 'societes-types':
                $type = mb_strtoupper($this->premierMot($d['type'] ?? ''));
                $matricule = $this->premierMot($d['societe'] ?? '');
                if ($type === '' || $matricule === '') {
                    return null;
                }
                $existants = $this->repository->societesTypesMemeCouple($type, $matricule, null);
                foreach ($existants as $e) {
                    if ($e['valide_au'] === null) {
                        return (string) $e['id'];
                    }
                }

                return $existants !== [] ? (string) $existants[0]['id'] : null;
        }

        return null;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>
     */
    private function resumeImport(string $ressource, array $d): array
    {
        // Clés = en-têtes du fichier (ceux de l'export), affichés tels quels dans l'aperçu.
        $champs = match ($ressource) {
            'types' => ['code' => 'Code', 'libelle' => 'Libellé du bloc', 'ligne_srot' => 'Ligne SROT', 'codes_beac' => 'Codes OP BEAC'],
            'comptes' => ['compte' => 'Compte', 'nature' => 'Nature', 'fichier' => 'Fichier', 'libelle' => 'Libellé', 'type' => 'Type'],
            'societes' => ['matricule' => 'Matricule', 'nif' => 'clé_NIF', 'nom' => 'Nom'],
            default => ['type' => 'Type', 'societe' => 'Matricule'],
        };
        $resume = [];
        foreach ($champs as $champ => $entete) {
            $resume[$entete] = (string) ($d[$champ] ?? '');
        }

        return $resume;
    }

    // ------------------------------------------------------------------
    // Export
    // ------------------------------------------------------------------

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{0: string, 1: list<string>, 2: list<list<int|string|null>>}
     */
    private function tableauExport(string $ressource, array $items): array
    {
        $date = static fn (?string $iso): string => $iso !== null
            ? (\DateTimeImmutable::createFromFormat('!Y-m-d', $iso) ?: new \DateTimeImmutable($iso))->format('d/m/Y')
            : '';
        $statut = static fn (bool $actif): string => $actif ? 'Actif' : 'Inactif';

        return match ($ressource) {
            'types' => [
                'Types de recettes',
                ['Code', 'Libellé du bloc', 'Ligne SROT', 'Libellé ligne SROT', 'Codes OP BEAC', 'Nb comptes', 'Nb sociétés', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['code'], $i['libelle'], $i['ligne_srot']['code'] ?? '', $i['ligne_srot']['libelle'] ?? '',
                    implode(', ', $i['codes_beac']), $i['nb_comptes'], $i['nb_societes'], $i['ordre'], $statut($i['actif']),
                ], $items),
            ],
            'comptes' => [
                'Comptes',
                ['Compte', 'Nature', 'Fichier', 'Libellé', 'Ligne SROT', 'Type', 'Libellé du type', 'Valide du', 'Valide au', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['compte'], $i['nature'] ?? 'Toutes', $i['fichier'] ?? '', $i['libelle'],
                    $i['ligne_srot'] !== null ? $i['ligne_srot']['code'].' · '.$i['ligne_srot']['libelle'] : '',
                    $i['type']['code'] ?? '', $i['type']['libelle'] ?? '',
                    $date($i['valide_du']), $date($i['valide_au']), $statut($i['actif']),
                ], $items),
            ],
            'societes' => [
                'Sociétés',
                ['Matricule', 'clé_NIF', 'Nom', 'Rattachée à', 'Types payés', 'Liste TVA', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['matricule'], $i['nif'] ?? '', $i['nom'], $i['societe_principale']['matricule'] ?? '',
                    implode(', ', array_column($i['types_payes'], 'code')), $i['liste_tva'] ? 'Oui' : 'Non', $statut($i['actif']),
                ], $items),
            ],
            default => [
                'Sociétés par type',
                ['Type', 'Matricule', 'Société', 'Ordre', 'Valide du', 'Valide au', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['type']['code'], $i['societe']['matricule'], $i['societe']['nom'],
                    $i['ordre'], $date($i['valide_du']), $date($i['valide_au']), $statut($i['actif']),
                ], $items),
            ],
        };
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    private function exigerRessource(string $ressource): void
    {
        if (!in_array($ressource, ReferentielPetroleRepository::RESSOURCES, true)) {
            throw new DonneesInvalidesException('Liste inconnue.');
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function exigerTailleImport(array $lignes): void
    {
        if ($lignes === []) {
            throw new DonneesInvalidesException('Le fichier ne contient aucune ligne.');
        }
        if (count($lignes) > self::MAX_LIGNES_IMPORT) {
            throw new DonneesInvalidesException(sprintf('Le fichier dépasse %d lignes : découpez-le.', self::MAX_LIGNES_IMPORT));
        }
    }

    private function type(string $code): TypeRecettePetroliere
    {
        return $this->em->find(TypeRecettePetroliere::class, mb_strtoupper(trim($code)))
            ?? throw new DonneesInvalidesException('Ce type de recette est introuvable.');
    }

    private function compte(string $id): CompteExtraction
    {
        $compte = ctype_digit($id) ? $this->em->find(CompteExtraction::class, (int) $id) : null;
        if (!$compte instanceof CompteExtraction || $compte->getFamille() !== FamilleCompteExtraction::PETROLE) {
            throw new DonneesInvalidesException('Ce compte est introuvable.');
        }

        return $compte;
    }

    private function societe(string $matricule): SocietePetroliere
    {
        return $this->em->find(SocietePetroliere::class, trim($matricule))
            ?? throw new DonneesInvalidesException('Cette société est introuvable.');
    }

    private function societeType(string $id): SocieteTypePetrole
    {
        $ligne = ctype_digit($id) ? $this->em->find(SocieteTypePetrole::class, (int) $id) : null;

        return $ligne instanceof SocieteTypePetrole
            ? $ligne
            : throw new DonneesInvalidesException('Cette ligne est introuvable.');
    }

    /**
     * @return array<string, CodeBeac> par code
     */
    private function codesBeacDuType(TypeRecettePetroliere $type): array
    {
        $out = [];
        foreach ($this->em->getRepository(CodeBeac::class)->findBy(['typeRecette' => $type]) as $codeBeac) {
            $out[$codeBeac->getCode()] = $codeBeac;
        }

        return $out;
    }

    /**
     * @return list<CompteExtraction>
     */
    private function comptesDuType(TypeRecettePetroliere $type): array
    {
        /** @var list<CompteExtraction> $comptes */
        $comptes = $this->em->getRepository(CompteExtraction::class)->findBy([
            'typeRecette' => $type,
            'famille' => FamilleCompteExtraction::PETROLE,
        ]);

        return $comptes;
    }

    /**
     * Type de qualification des transferts (colonnes historiques) correspondant à une ligne SROT.
     */
    private function typeQualification(?RubriqueRecette $ligneSrot): ?TypeRecetteTransfert
    {
        if (!$ligneSrot instanceof RubriqueRecette) {
            return null;
        }
        foreach (TypeRecetteTransfert::cases() as $type) {
            if ($type->rubriqueCode() === $ligneSrot->getCode()) {
                return $type;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function lignesQualifiables(): array
    {
        $codes = [];
        foreach (TypeRecetteTransfert::cases() as $type) {
            $code = $type->rubriqueCode();
            if ($code !== null && !in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }
        sort($codes);

        return $codes;
    }

    /**
     * @return list<string>
     */
    private function listeCodes(mixed $valeur): array
    {
        $brut = is_array($valeur) ? $valeur : preg_split('/[\s,;]+/', (string) $valeur);
        $codes = [];
        foreach ($brut ?: [] as $code) {
            $c = mb_strtoupper(trim((string) $code));
            if ($c !== '' && !in_array($c, $codes, true)) {
                $codes[] = $c;
            }
        }

        return $codes;
    }

    /**
     * @param array<string, string> $erreurs
     */
    private function nature(mixed $valeur, array &$erreurs): ?string
    {
        $nature = trim((string) ($valeur ?? ''));
        if ($nature === '' || mb_strtolower($nature) === 'toutes') {
            return null;
        }
        if (preg_match('/^\d{1,4}$/', $nature) !== 1) {
            $erreurs['nature'] = 'La nature est un nombre de 1 à 4 chiffres (vide = toutes les natures).';

            return $nature;
        }
        $sansZeros = ltrim($nature, '0');

        return $sansZeros !== '' ? $sansZeros : '0';
    }

    /**
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?\DateTimeImmutable}
     */
    private function periode(array $d, ?\DateTimeImmutable $du, ?\DateTimeImmutable $au, array &$erreurs): array
    {
        foreach (['valide_du' => 'du', 'valide_au' => 'au'] as $champ => $borne) {
            if (!array_key_exists($champ, $d)) {
                continue;
            }
            $texte = trim((string) $d[$champ]);
            try {
                $valeur = $texte === '' ? null : $this->date($texte, $champ);
            } catch (DonneesInvalidesException $e) {
                $erreurs[$champ] = $e->getMessage();
                continue;
            }
            if ($borne === 'du') {
                $du = $valeur;
            } else {
                $au = $valeur;
            }
        }
        if ($du !== null && $au !== null && $au < $du && !isset($erreurs['valide_du']) && !isset($erreurs['valide_au'])) {
            $erreurs['valide_au'] = '« Valide au » doit suivre « Valide du ».';
        }

        return [$du, $au];
    }

    private function exigerFinApresDebut(?\DateTimeImmutable $du, \DateTimeImmutable $au): void
    {
        if ($du !== null && $au < $du) {
            throw DonneesInvalidesException::pourChamps([
                'valide_au' => sprintf('La fin de validité doit suivre le début (%s).', $du->format('d/m/Y')),
            ]);
        }
    }

    private function periodesSeChevauchent(?\DateTimeImmutable $du, ?\DateTimeImmutable $au, ?string $autreDu, ?string $autreAu): bool
    {
        $autreDebut = $autreDu !== null ? new \DateTimeImmutable($autreDu) : null;
        $autreFin = $autreAu !== null ? new \DateTimeImmutable($autreAu) : null;

        return ($du === null || $autreFin === null || $du <= $autreFin)
            && ($autreDebut === null || $au === null || $autreDebut <= $au);
    }

    private function libellePeriode(?string $du, ?string $au): string
    {
        $f = static fn (string $iso): string => (new \DateTimeImmutable($iso))->format('d/m/Y');
        if ($du === null && $au === null) {
            return '';
        }
        if ($du === null) {
            return ' (valide jusqu’au '.$f((string) $au).')';
        }
        if ($au === null) {
            return ' (valide depuis le '.$f($du).')';
        }

        return sprintf(' (valide du %s au %s)', $f($du), $f($au));
    }

    /**
     * Date saisie : AAAA-MM-JJ, JJ/MM/AAAA ou numéro de jour Excel.
     */
    private function date(string $texte, string $champ): \DateTimeImmutable
    {
        $texte = trim($texte);
        foreach (['!Y-m-d', '!d/m/Y', '!d/m/y', '!d-m-Y', '!d.m.Y'] as $format) {
            $date = \DateTimeImmutable::createFromFormat($format, $texte);
            if ($date instanceof \DateTimeImmutable && $date->format(ltrim($format, '!')) === $texte) {
                return $date;
            }
        }
        if (preg_match('/^\d{5}$/', $texte) === 1) {
            return (new \DateTimeImmutable('1899-12-30'))->modify(sprintf('+%d days', (int) $texte));
        }

        throw DonneesInvalidesException::pourChamps([
            $champ => sprintf('Date « %s » non reconnue (attendu JJ/MM/AAAA).', $texte),
        ]);
    }

    /**
     * @param array<string, string> $erreurs
     */
    private function entierPositif(mixed $valeur, string $champ, array &$erreurs): ?int
    {
        $entier = filter_var(trim((string) $valeur), FILTER_VALIDATE_INT);
        if (!is_int($entier) || $entier < 0) {
            $erreurs[$champ] = 'Saisissez un nombre entier positif.';

            return null;
        }

        return $entier;
    }

    private function booleen(mixed $valeur): bool
    {
        if (is_bool($valeur)) {
            return $valeur;
        }
        $texte = mb_strtolower(trim((string) $valeur));

        return in_array($texte, ['1', 'oui', 'o', 'true', 'vrai', 'actif', 'active', 'yes', 'x'], true);
    }

    /** Premier mot d'une cellule (« IS — IS PÉTROLE » → IS ; « 103 · I.S. » → 103). */
    private function premierMot(mixed $valeur): string
    {
        $texte = trim((string) ($valeur ?? ''));
        if ($texte === '') {
            return '';
        }
        $mots = preg_split('/[\s·—–]+/u', $texte);

        return trim((string) ($mots[0] ?? ''));
    }

    private function motif(DonneesInvalidesException $e): string
    {
        $erreurs = $e->getErreurs();

        return $erreurs !== [] ? implode(' ', array_values($erreurs)) : $e->getMessage();
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $ressource, string $cle, ?array $avant, ?array $apres): void
    {
        $this->journalAuditService->enregistrer($action, 'referentiel_petrole_'.$ressource, $cle, $this->acteur(), $avant, $apres);
    }

    private function acteur(): ?Utilisateur
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Utilisateur ? $utilisateur : null;
    }
}
