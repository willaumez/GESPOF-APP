<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\TypeCompteDouanier;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielDouaneRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\ConflitMetierException;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Référentiel des recettes douanes : types de comptes et comptes. Une méthode par action ;
 * la ressource choisit la validation. Toute écriture est journalisée.
 *
 * Un compte ou un type qui n'a jamais servi se supprime ; sinon la suppression est refusée et
 * on le désactive (un compte inactif n'est extrait sur aucune période : pas de dates de validité).
 * La colonne historique sof_compte_extraction.code_srot suit la ligne SROT du type.
 */
final class ReferentielDouaneService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 2000;

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'types' => [
            'code' => 'code',
            'libelle' => 'libelle',
            'libelle_du_total' => 'libelle_total', 'libelle_total' => 'libelle_total',
            'nature' => 'nature', 'nature_mode_de_recuperation' => 'nature',
            'bancaire_seulement' => 'bancaire_seulement', 'operations_bancaires_seulement' => 'bancaire_seulement',
            'ligne_srot' => 'ligne_srot',
            'prefixe_de_controle' => 'prefixe_controle', 'prefixe_controle' => 'prefixe_controle',
            'ordre' => 'ordre',
            'statut' => 'actif', 'actif' => 'actif',
        ],
        'comptes' => [
            'compte' => 'compte',
            'libelle' => 'libelle',
            'type' => 'type',
            'bancaire_seulement' => 'bancaire_seulement', 'operations_bancaires_seulement' => 'bancaire_seulement',
            'ordre' => 'ordre',
            'statut' => 'actif', 'actif' => 'actif',
        ],
    ];

    public function __construct(
        private readonly ReferentielDouaneRepository $repository,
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

        return $this->repository->trouver($ressource, $this->normaliserCle($ressource, $cle))
            ?? throw new DonneesInvalidesException('Cet élément est introuvable (il a peut-être été supprimé).');
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(string $ressource, array $donnees): array
    {
        $this->exigerRessource($ressource);
        // Une seule écriture (flush) par action. La validation lève avant toute écriture.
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
        $cle = $this->enregistrer($ressource, $this->normaliserCle($ressource, $cle), $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('MODIFIER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Supprime un compte jamais utilisé, ou un type sans compte. Sinon : refus (409) avec le motif,
     * l'écran propose alors de désactiver.
     *
     * @return array{supprime: true}
     */
    public function supprimer(string $ressource, string $cle): array
    {
        $avant = $this->detail($ressource, $cle);
        $cle = $this->normaliserCle($ressource, $cle);

        if ($ressource === 'types') {
            $comptes = $this->repository->comptesDuType($cle);
            if ($comptes['total'] > 0) {
                throw new ConflitMetierException(sprintf(
                    'Ce type a %d compte%s%s : supprimez ou déplacez %s d’abord, ou désactivez le type.',
                    $comptes['total'],
                    $comptes['total'] > 1 ? 's' : '',
                    $comptes['inactifs'] > 0 ? sprintf(' (dont %d inactif%s)', $comptes['inactifs'], $comptes['inactifs'] > 1 ? 's' : '') : '',
                    $comptes['total'] > 1 ? 'ces comptes' : 'ce compte',
                ));
            }
            $this->em->remove($this->type($cle));
        } else {
            $usages = $this->repository->usagesCompte($cle);
            $motifs = [];
            if ($usages['operations'] > 0) {
                $motifs[] = sprintf('%d opération%s', $usages['operations'], $usages['operations'] > 1 ? 's' : '');
            }
            if ($usages['rapprochements'] > 0) {
                $motifs[] = sprintf('%d ligne%s de rapprochement', $usages['rapprochements'], $usages['rapprochements'] > 1 ? 's' : '');
            }
            if ($usages['valeurs'] > 0) {
                $motifs[] = sprintf('%d valeur%s du RD Model', $usages['valeurs'], $usages['valeurs'] > 1 ? 's' : '');
            }
            if ($motifs !== []) {
                throw new ConflitMetierException(sprintf(
                    'Ce compte a des opérations (%s) : désactivez-le.',
                    implode(', ', $motifs),
                ));
            }
            $this->em->remove($this->compte($cle));
        }
        $this->em->flush();
        $this->journaliser('SUPPRIMER', $ressource, $cle, $avant, null);

        return ['supprime' => true];
    }

    /**
     * Statut inactif : le compte (ou les comptes du type) ne sont plus extraits, sur aucune période.
     *
     * @return array<string, mixed>
     */
    public function desactiver(string $ressource, string $cle): array
    {
        return $this->changerStatut($ressource, $cle, false);
    }

    /**
     * @return array<string, mixed>
     */
    public function reactiver(string $ressource, string $cle): array
    {
        return $this->changerStatut($ressource, $cle, true);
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

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_douane_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('recettes-douanes-%s-%s.xlsx', $ressource, (new \DateTimeImmutable())->format('Ymd')),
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
     * Listes des formulaires et des filtres (types, natures, lignes SROT).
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
        $type = mb_strtoupper(trim((string) ($requete['type'] ?? '')));
        $nature = mb_strtoupper(trim((string) ($requete['nature'] ?? '')));

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => $parPage,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'type' => $type !== '' ? $type : null,
            'nature' => array_key_exists($nature, TypeCompteDouanier::NATURES) ? $nature : null,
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
            } elseif ($this->em->find(TypeCompteDouanier::class, $code) instanceof TypeCompteDouanier) {
                $erreurs['code'] = sprintf('Le type « %s » existe déjà.', $code);
            }
        } else {
            $code = $entite->getCode();
            $demande = mb_strtoupper(trim((string) ($d['code'] ?? '')));
            if ($demande !== '' && $demande !== $code) {
                $erreurs['code'] = 'Le code d’un type ne se modifie pas.';
            }
        }

        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);
        $libelleTotal = $this->texteObligatoire($d, 'libelle_total', $entite?->getLibelleTotal(), 'Le libellé du total est obligatoire.', $erreurs);

        $nature = $entite?->getNature();
        if ($entite === null || array_key_exists('nature', $d)) {
            $nature = $this->nature($d['nature'] ?? null);
            if ($nature === null) {
                $erreurs['nature'] = 'Choisissez la nature : RUSID ou Hors RUSID.';
            }
        }

        $bancaire = array_key_exists('bancaire_seulement', $d)
            ? $this->booleen($d['bancaire_seulement'])
            : ($entite?->isBancaireSeulement() ?? false);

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

        $prefixe = $entite?->getPrefixeControle();
        if (array_key_exists('prefixe_controle', $d)) {
            $prefixe = trim((string) ($d['prefixe_controle'] ?? ''));
            if ($prefixe !== '' && preg_match('/^\d{1,4}(-\d{0,3})?$/', $prefixe) !== 1) {
                $erreurs['prefixe_controle'] = 'Le préfixe est le début d’un numéro de compte (ex. 4784-1 ou 1812-1).';
            }
            $prefixe = $prefixe !== '' ? $prefixe : null;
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
            $entite = new TypeCompteDouanier($code, $libelle, $libelleTotal, (string) $nature);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setLibelleTotal($libelleTotal)
            ->setNature((string) $nature)
            ->setBancaireSeulement($bancaire)
            ->setLigneSrot($ligneSrot)
            ->setPrefixeControle($prefixe)
            ->setOrdre($ordre ?? $this->repository->ordreSuivantType())
            ->setActif($actif);

        // Colonne historique des comptes : ligne SROT du type.
        if ($ancienneLigne !== $ligneSrot?->getCode()) {
            foreach ($this->comptesDuType($code) as $compte) {
                $compte->setCodeSrot($ligneSrot?->getCode())->setModifiePar($this->acteur());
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

        if ($entite === null) {
            $numero = trim((string) ($d['compte'] ?? ''));
            if ($numero === '') {
                $erreurs['compte'] = 'Le compte est obligatoire.';
            } elseif (preg_match('/^\d{4}-\d{1,3}$/', $numero) !== 1) {
                $erreurs['compte'] = 'Le compte s’écrit au format 9999-999 (ex. 4784-101).';
            } elseif ($this->repository->compteExiste($numero)) {
                $erreurs['compte'] = sprintf('Le compte %s existe déjà.', $numero);
            }
        } else {
            $numero = $entite->getCompte();
            $demande = trim((string) ($d['compte'] ?? ''));
            if ($demande !== '' && $demande !== $numero) {
                $erreurs['compte'] = 'Le numéro d’un compte ne se modifie pas : créez le nouveau compte et désactivez l’ancien.';
            }
        }

        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);

        $type = $entite !== null ? $this->em->find(TypeCompteDouanier::class, (string) $entite->getType()) : null;
        if ($entite === null || array_key_exists('type', $d)) {
            $codeType = mb_strtoupper($this->premierMot($d['type'] ?? ''));
            $nouveau = $codeType !== '' ? $this->em->find(TypeCompteDouanier::class, $codeType) : null;
            if ($codeType === '') {
                $erreurs['type'] = 'Le type de compte est obligatoire.';
            } elseif (!$nouveau instanceof TypeCompteDouanier) {
                $erreurs['type'] = sprintf('Type de compte « %s » inconnu.', $codeType);
            } elseif (!$nouveau->isActif() && $nouveau !== $type) {
                $erreurs['type'] = sprintf('Le type %s est désactivé.', $nouveau->getLibelle());
            }
            $type = $nouveau;
        }

        // Proposé depuis le type à la création, modifiable ensuite.
        $bancaire = array_key_exists('bancaire_seulement', $d) && trim((string) $d['bancaire_seulement']) !== ''
            ? $this->booleen($d['bancaire_seulement'])
            : ($entite?->isBancaireSeulement() ?? ($type?->isBancaireSeulement() ?? false));

        $ordre = $entite?->getOrdre();
        if (array_key_exists('ordre', $d) && trim((string) $d['ordre']) !== '') {
            $ordre = $this->entierPositif($d['ordre'], 'ordre', $erreurs);
        }
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);

        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
        if ($simuler || !$type instanceof TypeCompteDouanier) {
            return $numero;
        }

        if ($entite === null) {
            $entite = new CompteExtraction(FamilleCompteExtraction::DOUANE, $numero, $libelle, null);
            $entite->setCreePar($this->acteur());
            $this->em->persist($entite);
        } else {
            $entite->setModifiePar($this->acteur());
        }
        $typeChange = $entite->getType() !== $type->getCode();
        $entite->setLibelle($libelle)
            ->setType($type->getCode())
            ->setCodeSrot($type->getLigneSrot()?->getCode())
            ->setBancaireSeulement($bancaire)
            ->setOrdre($ordre === null || ($typeChange && !array_key_exists('ordre', $d))
                ? $this->repository->ordreSuivantCompte($type->getCode())
                : $ordre)
            ->setActif($actif);
        $this->em->flush();

        return $numero;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $cle = $this->normaliserCle($ressource, $cle);
        if ($ressource === 'types') {
            $this->type($cle)->setActif($actif);
        } else {
            $this->compte($cle)->setActif($actif)->setModifiePar($this->acteur());
        }
        $this->em->flush();

        $apres = $this->detail($ressource, $cle);
        $this->journaliser($actif ? 'REACTIVER' : 'DESACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    // ------------------------------------------------------------------
    // Import : en-têtes du fichier → champs du formulaire
    // ------------------------------------------------------------------

    /**
     * Cellules non vides seulement : une cellule vide laisse la valeur actuelle.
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

        return $donnees;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function cleExistante(string $ressource, array $d): ?string
    {
        if ($ressource === 'types') {
            $code = mb_strtoupper(trim((string) ($d['code'] ?? '')));

            return $code !== '' && $this->em->find(TypeCompteDouanier::class, $code) instanceof TypeCompteDouanier
                ? $code
                : null;
        }
        $compte = trim((string) ($d['compte'] ?? ''));

        return $compte !== '' && $this->repository->compteExiste($compte) ? $compte : null;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>
     */
    private function resumeImport(string $ressource, array $d): array
    {
        // Clés = en-têtes du fichier (ceux de l'export), affichés tels quels dans l'aperçu.
        $champs = $ressource === 'types'
            ? ['code' => 'Code', 'libelle' => 'Libellé', 'nature' => 'Nature', 'ligne_srot' => 'Ligne SROT']
            : ['compte' => 'Compte', 'libelle' => 'Libellé', 'type' => 'Type'];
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
        $ouiNon = static fn (bool $valeur): string => $valeur ? 'Oui' : 'Non';
        $statut = static fn (bool $actif): string => $actif ? 'Actif' : 'Inactif';

        if ($ressource === 'types') {
            return [
                'Types de comptes',
                ['Code', 'Libellé', 'Libellé du total', 'Nature', 'Bancaire seulement', 'Ligne SROT', 'Préfixe de contrôle', 'Nb comptes', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['code'], $i['libelle'], $i['libelle_total'], $i['nature']['libelle'] ?? '',
                    $ouiNon($i['bancaire_seulement']), $i['ligne_srot']['code'] ?? '', $i['prefixe_controle'] ?? '',
                    $i['nb_comptes'], $i['ordre'], $statut($i['actif']),
                ], $items),
            ];
        }

        return [
            'Comptes',
            ['Compte', 'Libellé', 'Type', 'Libellé du type', 'Nature', 'Bancaire seulement', 'Ordre', 'Statut'],
            array_map(static fn (array $i): array => [
                $i['compte'], $i['libelle'], $i['type']['code'] ?? '', $i['type']['libelle'] ?? '',
                $i['nature']['libelle'] ?? '', $ouiNon($i['bancaire_seulement']), $i['ordre'], $statut($i['actif']),
            ], $items),
        ];
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    private function exigerRessource(string $ressource): void
    {
        if (!in_array($ressource, ReferentielDouaneRepository::RESSOURCES, true)) {
            throw new DonneesInvalidesException('Liste inconnue.');
        }
    }

    private function normaliserCle(string $ressource, string $cle): string
    {
        return $ressource === 'types' ? mb_strtoupper(trim($cle)) : trim($cle);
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

    private function type(string $code): TypeCompteDouanier
    {
        return $this->em->find(TypeCompteDouanier::class, mb_strtoupper(trim($code)))
            ?? throw new DonneesInvalidesException('Ce type de compte est introuvable.');
    }

    private function compte(string $numero): CompteExtraction
    {
        $compte = $this->em->getRepository(CompteExtraction::class)->findOneBy([
            'famille' => FamilleCompteExtraction::DOUANE,
            'compte' => trim($numero),
        ]);

        return $compte instanceof CompteExtraction
            ? $compte
            : throw new DonneesInvalidesException('Ce compte est introuvable.');
    }

    /**
     * @return list<CompteExtraction>
     */
    private function comptesDuType(string $code): array
    {
        /** @var list<CompteExtraction> $comptes */
        $comptes = $this->em->getRepository(CompteExtraction::class)->findBy([
            'famille' => FamilleCompteExtraction::DOUANE,
            'type' => $code,
        ]);

        return $comptes;
    }

    /** RUSID ou Hors RUSID (code ou libellé), sinon null. */
    private function nature(mixed $valeur): ?string
    {
        $texte = mb_strtoupper(trim((string) ($valeur ?? '')));
        $texte = str_replace([' ', '-'], '_', $texte);
        foreach (array_keys(TypeCompteDouanier::NATURES) as $code) {
            if ($texte === $code) {
                return $code;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     */
    private function texteObligatoire(array $d, string $champ, ?string $actuel, string $message, array &$erreurs): string
    {
        if ($actuel !== null && !array_key_exists($champ, $d)) {
            return $actuel;
        }
        $texte = trim((string) ($d[$champ] ?? ''));
        if ($texte === '') {
            $erreurs[$champ] = $message;
        } elseif (mb_strlen($texte) > 255) {
            $erreurs[$champ] = 'Ce texte ne doit pas dépasser 255 caractères.';
        }

        return $texte;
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

    /** Premier mot d'une cellule (« DOUANE_A_CREDIT — DOUANE A CRÉDIT » → DOUANE_A_CREDIT ; « 300 · A. DOUANES » → 300). */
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
        $this->journalAuditService->enregistrer($action, 'referentiel_douane_'.$ressource, $cle, $this->acteur(), $avant, $apres);
    }

    private function acteur(): ?Utilisateur
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof Utilisateur ? $utilisateur : null;
    }
}
