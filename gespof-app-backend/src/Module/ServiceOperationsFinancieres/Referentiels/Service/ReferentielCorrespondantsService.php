<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CategorieCorrespondant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteCorrespondant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RacineCorrespondant;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielCorrespondantsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\LignesSrotCorrespondants as Lignes;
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
 * Référentiel des correspondants : catégories (une ligne SROT par sens), comptes (avec leurs lignes
 * particulières) et racines surveillées. Remplace les tables de décision CORR_RECETTES et
 * CORR_DEPENSES. Toute écriture est journalisée.
 *
 * Une ligne qui n'a jamais servi se supprime ; sinon la suppression est refusée (409) et on la
 * désactive. Pas de dates de validité : une modification vaut pour tous les mois non clôturés.
 */
final class ReferentielCorrespondantsService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 2000;
    private const HORS_SROT = CompteCorrespondant::HORS_SROT;

    /** Pages calculées avec ces règles, à recalculer après une modification. */
    private const PAGES = [SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS, SofPageOracleCatalogue::EXECUTION_DEPENSES];

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'categories' => [
            'categorie' => 'categorie',
            'ligne_srot_recettes' => 'ligne_recettes', 'motif_hors_srot_recettes' => 'motif_recettes',
            'ligne_srot_depenses' => 'ligne_depenses', 'motif_hors_srot_depenses' => 'motif_depenses',
            'ordre' => 'ordre', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'comptes' => [
            'compte' => 'compte', 'libelle' => 'libelle',
            'inclut_les_sous_comptes' => 'inclut_sous_comptes', 'inclut_sous_comptes' => 'inclut_sous_comptes',
            'categorie' => 'categorie',
            'ligne_recettes_particuliere' => 'ligne_recettes', 'ligne_depenses_particuliere' => 'ligne_depenses',
            'motif_hors_srot' => 'motif_hors_srot', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'racines' => [
            'racine' => 'racine', 'categorie_proposee' => 'categorie', 'categorie' => 'categorie', 'statut' => 'actif', 'actif' => 'actif',
        ],
    ];

    /** Clés = en-têtes du fichier, affichés tels quels dans l'aperçu d'un import. */
    private const RESUME_IMPORT = [
        'categories' => ['categorie' => 'Catégorie', 'ligne_recettes' => 'Ligne SROT recettes', 'ligne_depenses' => 'Ligne SROT dépenses'],
        'comptes' => ['compte' => 'Compte', 'libelle' => 'Libellé', 'categorie' => 'Catégorie'],
        'racines' => ['racine' => 'Racine', 'categorie' => 'Catégorie proposée'],
    ];

    public function __construct(
        private readonly ReferentielCorrespondantsRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
        private readonly PageSnapshotRepository $pageSnapshotRepository,
        private readonly FlechageDeterministeService $flechage,
    ) {
    }

    // ------------------------------------------------------------------ lecture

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

        return $this->repository->trouver($ressource, trim($cle))
            ?? throw new DonneesInvalidesException('Cet élément est introuvable (il a peut-être été supprimé).');
    }

    /**
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->repository->options();
    }

    /**
     * Libellé Oracle d'un compte (GTR.VBAL), pour préremplir la saisie.
     *
     * @return array{libelle: string}
     */
    public function libelleOracle(string $compte): array
    {
        $compte = trim($compte);
        if (preg_match('/^\d{4}-\d{2,3}$/', $compte) !== 1) {
            throw new DonneesInvalidesException('Saisissez d’abord un compte complet (ex. 4663-278) : une racine n’a pas de libellé dans Oracle.');
        }
        $valeur = $this->oracleCache->obtenir('sof.ora.libelle.compte.'.$compte, function () use ($compte): array {
            try {
                return ['libelle' => (string) ($this->scriptPoolSof->libelleCompte($compte) ?? '')];
            } catch (\Throwable $e) {
                throw new LectureOracleException('Lecture du libellé Oracle impossible : '.$e->getMessage());
            }
        });
        if ($valeur['libelle'] === '') {
            throw new DonneesInvalidesException('Oracle n’a pas de libellé pour ce compte.');
        }

        return ['libelle' => $valeur['libelle']];
    }

    // ------------------------------------------------------------------ actions

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function creer(string $ressource, array $donnees): array
    {
        $this->exigerRessource($ressource);

        return $this->ecrire('CREER', $ressource, null, $donnees);
    }

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function modifier(string $ressource, string $cle, array $donnees): array
    {
        return $this->ecrire('MODIFIER', $ressource, trim($cle), $donnees);
    }

    /**
     * Supprime une ligne jamais utilisée. Sinon : refus (409) avec le motif, l'écran propose alors
     * de désactiver.
     *
     * @return array{supprime: true}
     */
    public function supprimer(string $ressource, string $cle): array
    {
        $cle = trim($cle);
        $avant = $this->detail($ressource, $cle);
        $entite = $this->entite($ressource, $cle);
        if ($entite instanceof CategorieCorrespondant) {
            $usages = $this->repository->usagesCategorie((int) $entite->getId());
            $motifs = array_filter([
                $usages['comptes'] > 0 ? $this->nombre($usages['comptes'], 'compte', 'comptes') : null,
                $usages['racines'] > 0 ? $this->nombre($usages['racines'], 'racine surveillée', 'racines surveillées') : null,
                $usages['mouvements'] > 0 ? $this->nombre($usages['mouvements'], 'montant du fichier DSI', 'montants du fichier DSI') : null,
            ]);
            if ($motifs !== []) {
                throw new ConflitMetierException(sprintf('Cette catégorie est utilisée (%s) : désactivez-la.', implode(', ', $motifs)));
            }
        } elseif ($entite instanceof CompteCorrespondant) {
            $nombre = $this->repository->nbMouvements($entite->getCompte(), $entite->isInclutSousComptes());
            if ($nombre > 0) {
                throw new ConflitMetierException(sprintf('Ce compte a déjà servi (%s) : désactivez-le.', $this->nombre($nombre, 'montant importé', 'montants importés')));
            }
        }
        $this->em->remove($entite);
        $this->em->flush();
        $this->apresEcriture('SUPPRIMER', $ressource, $cle, $avant, null);

        return ['supprime' => true];
    }

    /**
     * @return array<string, mixed>
     */
    public function desactiver(string $ressource, string $cle): array
    {
        return $this->changerStatut($ressource, trim($cle), false);
    }

    /**
     * @return array<string, mixed>
     */
    public function reactiver(string $ressource, string $cle): array
    {
        return $this->changerStatut($ressource, trim($cle), true);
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
        $criteres = ['par_page' => null, 'page' => 1] + $this->criteres($ressource, $requete);
        [$titre, $entetes, $lignes] = $this->tableauExport($ressource, $this->repository->paginer($ressource, $criteres)['items']);

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle($titre);
        foreach ([$entetes, ...$lignes] as $i => $ligne) {
            foreach (array_values($ligne) as $j => $valeur) {
                $feuille->setCellValueExplicit(
                    Coordinate::stringFromColumnIndex($j + 1).($i + 1),
                    is_int($valeur) ? $valeur : (string) ($valeur ?? ''),
                    is_int($valeur) ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING,
                );
            }
        }
        $style = $feuille->getStyle('A1:'.Coordinate::stringFromColumnIndex(count($entetes)).'1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E6650');
        for ($j = 1; $j <= count($entetes); ++$j) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($j))->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_corresp_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('correspondants-%s-%s.xlsx', $ressource, (new \DateTimeImmutable())->format('Ymd')),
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
        $this->exigerImport($ressource, $lignes);
        $resultat = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'apercu' => []];
        foreach ($lignes as $ligne) {
            $donnees = $this->donneesImport($ressource, $ligne);
            $cle = $this->cleExistante($ressource, $donnees);
            $resume = [];
            foreach (self::RESUME_IMPORT[$ressource] as $champ => $entete) {
                $resume[$entete] = (string) ($donnees[$champ] ?? '');
            }
            try {
                $this->enregistrer($ressource, $cle, $donnees, true);
                $action = $cle === null ? 'creer' : 'modifier';
                ++$resultat[$cle === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException $e) {
                $action = 'erreur';
                $resume['motif'] = $this->motif($e);
                ++$resultat['ignores'];
            }
            $resultat['apercu'][] = ['action' => $action] + $resume;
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
        $this->exigerImport($ressource, $lignes);
        $resultat = ['crees' => 0, 'modifies' => 0, 'ignores' => 0, 'erreurs' => []];
        foreach ($lignes as $i => $ligne) {
            $donnees = $this->donneesImport($ressource, $ligne);
            $cle = $this->cleExistante($ressource, $donnees);
            try {
                $this->ecrire('IMPORTER', $ressource, $cle, $donnees);
                ++$resultat[$cle === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException $e) {
                ++$resultat['ignores'];
                // Ligne 1 = en-têtes du fichier.
                $resultat['erreurs'][] = ['ligne' => $i + 2, 'motif' => $this->motif($e)];
            }
        }

        return $resultat;
    }

    // ------------------------------------------------------------------ écriture

    /**
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    private function ecrire(string $action, string $ressource, ?string $cle, array $donnees): array
    {
        $avant = $cle !== null ? $this->detail($ressource, $cle) : null;
        $cle = $this->enregistrer($ressource, $cle, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->apresEcriture($action, $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Valide puis, hors simulation, écrit (un seul flush). Renvoie la clé de la ligne.
     *
     * @param array<string, mixed> $d
     */
    private function enregistrer(string $ressource, ?string $cle, array $d, bool $simuler): string
    {
        return match ($ressource) {
            'categories' => $this->enregistrerCategorie($cle, $d, $simuler),
            'comptes' => $this->enregistrerCompte($cle, $d, $simuler),
            default => $this->enregistrerRacine($cle, $d, $simuler),
        };
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerCategorie(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('categories', $cle) : null;
        \assert($entite === null || $entite instanceof CategorieCorrespondant);

        // Libellé exact du fichier DSI : ni casse ni accents ne sont corrigés.
        $libelle = array_key_exists('categorie', $d) ? trim((string) $d['categorie']) : (string) $entite?->getLibelle();
        if ($libelle === '') {
            $erreurs['categorie'] = 'Le nom de la catégorie est obligatoire.';
        } elseif (mb_strlen($libelle) > 128) {
            $erreurs['categorie'] = 'Ce nom ne doit pas dépasser 128 caractères.';
        } else {
            $id = $this->repository->idCategorie($libelle);
            if ($id !== null && $id !== $entite?->getId()) {
                $erreurs['categorie'] = sprintf('La catégorie « %s » existe déjà.', $libelle);
            }
        }

        $lignes = [];
        $motifs = [];
        foreach ([
            'recettes' => [Lignes::RECETTES, $entite?->getLigneRecettes(), $entite?->getMotifRecettes()],
            'depenses' => [Lignes::DEPENSES, $entite?->getLigneDepenses(), $entite?->getMotifDepenses()],
        ] as $nom => [$sens, $ligne, $motif]) {
            if ($entite === null || array_key_exists('ligne_'.$nom, $d)) {
                $saisie = $this->ligneSaisie($sens, $d['ligne_'.$nom] ?? '', 'ligne_'.$nom, $erreurs);
                if ($saisie === null) {
                    $erreurs['ligne_'.$nom] = 'Choisissez une ligne SROT, ou « Hors SROT ».';
                }
                $ligne = $saisie === self::HORS_SROT ? null : $saisie;
            }
            if (array_key_exists('motif_'.$nom, $d)) {
                $motif = trim((string) $d['motif_'.$nom]);
            }
            $lignes[$nom] = $ligne;
            $motifs[$nom] = $ligne === null && !isset($erreurs['ligne_'.$nom])
                ? $this->motifHorsSrot($motif, 'motif_'.$nom, $erreurs)
                : null;
        }
        $ordre = $this->ordre($d, $entite?->getOrdre(), $erreurs);

        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $cle ?? '';
        }
        if ($entite === null) {
            $entite = new CategorieCorrespondant($libelle);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setLigneRecettes($lignes['recettes'])
            ->setLigneDepenses($lignes['depenses'])
            ->setMotifRecettes($motifs['recettes'])
            ->setMotifDepenses($motifs['depenses'])
            ->setOrdre($ordre ?? $this->repository->ordreSuivant())
            ->setActif($this->booleen($d, 'actif', $entite->isActif()));
        $this->em->flush();

        return (string) $entite->getId();
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerCompte(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('comptes', $cle) : null;
        \assert($entite === null || $entite instanceof CompteCorrespondant);

        $numero = $this->cleSaisie($d, 'compte', $entite?->getCompte(), '/^\d{4}-(\d{2,3})?$/', [
            'Le compte est obligatoire.',
            'Le compte s’écrit 9999-999 ou 9999-99 ; une racine s’écrit 9999- (ex. 4742-).',
            'Le numéro d’un compte ne se modifie pas : créez le nouveau compte et désactivez l’ancien.',
        ], $erreurs);
        if ($entite === null && !isset($erreurs['compte']) && $this->em->find(CompteCorrespondant::class, $numero) !== null) {
            $erreurs['compte'] = sprintf('Le compte %s existe déjà.', $numero);
        }
        $libelle = array_key_exists('libelle', $d) ? trim((string) $d['libelle']) : (string) $entite?->getLibelle();
        if (mb_strlen($libelle) > 255) {
            $erreurs['libelle'] = 'Ce texte ne doit pas dépasser 255 caractères.';
        }

        $inclut = $this->booleen($d, 'inclut_sous_comptes', $entite?->isInclutSousComptes() ?? str_ends_with($numero, '-'));
        if (!isset($erreurs['compte'])) {
            if (str_ends_with($numero, '-') && !$inclut) {
                $erreurs['inclut_sous_comptes'] = 'Une racine (9999-) inclut toujours ses sous-comptes.';
            } elseif ($inclut && ($autres = $this->repository->racinesRecouvrantes($numero)) !== []) {
                $erreurs['inclut_sous_comptes'] = sprintf('Une racine ne peut pas en recouvrir une autre : %s.', implode(', ', $autres));
            }
        }

        $categorie = $entite?->getCategorie();
        if ($entite === null || array_key_exists('categorie', $d)) {
            $categorie = $this->categorieSaisie($d['categorie'] ?? '', $categorie, $erreurs);
            if ($categorie === null) {
                $erreurs['categorie'] ??= 'La catégorie est obligatoire.';
            }
        }

        $lignes = [];
        foreach ([
            'recettes' => [Lignes::RECETTES, $entite?->getLigneRecettes()],
            'depenses' => [Lignes::DEPENSES, $entite?->getLigneDepenses()],
        ] as $nom => [$sens, $ligne]) {
            $lignes[$nom] = array_key_exists('ligne_'.$nom, $d) ? $this->ligneSaisie($sens, $d['ligne_'.$nom], 'ligne_'.$nom, $erreurs) : $ligne;
        }
        $motif = array_key_exists('motif_hors_srot', $d) ? trim((string) $d['motif_hors_srot']) : $entite?->getMotifHorsSrot();
        $motif = in_array(self::HORS_SROT, $lignes, true) ? $this->motifHorsSrot($motif, 'motif_hors_srot', $erreurs) : null;

        $this->leverErreurs($erreurs);
        if ($simuler || $categorie === null) {
            return $numero;
        }
        if ($entite === null) {
            $entite = new CompteCorrespondant($numero, $categorie);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setInclutSousComptes($inclut)
            ->setCategorie($categorie)
            ->setLigneRecettes($lignes['recettes'])
            ->setLigneDepenses($lignes['depenses'])
            ->setMotifHorsSrot($motif)
            ->setActif($this->booleen($d, 'actif', $entite->isActif()));
        $this->em->flush();

        return $numero;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerRacine(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('racines', $cle) : null;
        \assert($entite === null || $entite instanceof RacineCorrespondant);

        $racine = $this->cleSaisie($d, 'racine', $entite?->getRacine(), '/^\d{4}$/', [
            'La racine est obligatoire.',
            'La racine a 4 chiffres (ex. 4443).',
            'Une racine ne se modifie pas : créez la nouvelle et désactivez l’ancienne.',
        ], $erreurs);
        if ($entite === null && !isset($erreurs['racine']) && $this->em->find(RacineCorrespondant::class, $racine) !== null) {
            $erreurs['racine'] = sprintf('La racine %s existe déjà.', $racine);
        }
        $categorie = array_key_exists('categorie', $d)
            ? $this->categorieSaisie($d['categorie'], $entite?->getCategorie(), $erreurs)
            : $entite?->getCategorie();

        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $racine;
        }
        if ($entite === null) {
            $entite = new RacineCorrespondant($racine);
            $this->em->persist($entite);
        }
        $entite->setCategorie($categorie)->setActif($this->booleen($d, 'actif', $entite->isActif()));
        $this->em->flush();

        return $racine;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $this->entite($ressource, $cle)->setActif($actif);
        $this->em->flush();
        $apres = $this->detail($ressource, $cle);
        $this->apresEcriture($actif ? 'REACTIVER' : 'DESACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Audit, puis pages calculées avec l'ancienne règle retirées pour les mois non clôturés : elles
     * sont recalculées à la prochaine lecture.
     *
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function apresEcriture(string $action, string $ressource, string $cle, ?array $avant, ?array $apres): void
    {
        $utilisateur = $this->security->getUser();
        $this->journalAuditService->enregistrer(
            $action,
            'referentiel_correspondants_'.$ressource,
            $cle,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
        if ($ressource === 'racines') {
            return;
        }
        $this->flechage->reset();
        $debut = $this->repository->debutPeriodesOuvertes();
        if ($debut !== null) {
            $this->pageSnapshotRepository->supprimerPagesDepuis(self::PAGES, $debut);
        }
    }

    // ------------------------------------------------------------------ champs

    /**
     * Clé saisie à la création, figée ensuite. Messages : vide, format, figée.
     *
     * @param array<string, mixed>                   $d
     * @param array{0: string, 1: string, 2: string} $messages
     * @param array<string, string>                  $erreurs
     */
    private function cleSaisie(array $d, string $champ, ?string $actuelle, string $format, array $messages, array &$erreurs): string
    {
        $saisie = trim((string) ($d[$champ] ?? ''));
        if ($actuelle !== null) {
            if ($saisie !== '' && $saisie !== $actuelle) {
                $erreurs[$champ] = $messages[2];
            }

            return $actuelle;
        }
        if ($saisie === '') {
            $erreurs[$champ] = $messages[0];
        } elseif (preg_match($format, $saisie) !== 1) {
            $erreurs[$champ] = $messages[1];
        }

        return $saisie;
    }

    /**
     * Code d'une ligne, « Hors SROT », ou null si la cellule est vide.
     *
     * @param array<string, string> $erreurs
     */
    private function ligneSaisie(string $sens, mixed $valeur, string $champ, array &$erreurs): ?string
    {
        $texte = trim((string) ($valeur ?? ''));
        if ($texte === '') {
            return null;
        }
        if (preg_replace('/[\s_-]+/', '_', mb_strtoupper($texte)) === self::HORS_SROT) {
            return self::HORS_SROT;
        }
        // « AZ · Agences comptables » → AZ.
        $code = mb_strtoupper((string) (preg_split('/[\s·—–]+/u', $texte)[0] ?? ''));
        if (!Lignes::existe($sens, $code)) {
            $erreurs[$champ] = sprintf(
                '« %s » n’est pas une ligne de la Nomenclature SROT %s alimentée par les correspondants.',
                $code,
                $sens === Lignes::RECETTES ? 'recettes' : 'dépenses',
            );
        }

        return $code;
    }

    /**
     * @param array<string, string> $erreurs
     */
    private function motifHorsSrot(?string $motif, string $champ, array &$erreurs): ?string
    {
        $motif = trim((string) $motif);
        if ($motif === '') {
            $erreurs[$champ] = 'Le motif est obligatoire pour « Hors SROT ».';
        } elseif (mb_strlen($motif) > 255) {
            $erreurs[$champ] = 'Ce texte ne doit pas dépasser 255 caractères.';
        }

        return $motif !== '' ? $motif : null;
    }

    /**
     * Catégorie donnée par son identifiant (formulaire) ou son libellé exact (import).
     *
     * @param array<string, string> $erreurs
     */
    private function categorieSaisie(mixed $valeur, ?CategorieCorrespondant $actuelle, array &$erreurs): ?CategorieCorrespondant
    {
        $texte = trim((string) ($valeur ?? ''));
        if ($texte === '') {
            return null;
        }
        $id = $this->repository->idCategorie($texte) ?? (ctype_digit($texte) ? (int) $texte : null);
        $categorie = $id !== null ? $this->em->find(CategorieCorrespondant::class, $id) : null;
        if (!$categorie instanceof CategorieCorrespondant) {
            $erreurs['categorie'] = sprintf('Catégorie « %s » inconnue (libellé exact attendu).', $texte);
        } elseif (!$categorie->isActif() && $categorie !== $actuelle) {
            $erreurs['categorie'] = sprintf('La catégorie « %s » est désactivée.', $categorie->getLibelle());
        }

        return $categorie;
    }

    /**
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     */
    private function ordre(array $d, ?int $actuel, array &$erreurs): ?int
    {
        $texte = trim((string) ($d['ordre'] ?? ''));
        if ($texte === '') {
            return $actuel;
        }
        if (!ctype_digit($texte) || strlen($texte) > 6) {
            $erreurs['ordre'] = 'Saisissez un nombre entier positif.';

            return null;
        }

        return (int) $texte;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function booleen(array $d, string $champ, bool $actuelle): bool
    {
        if (!array_key_exists($champ, $d)) {
            return $actuelle;
        }
        $valeur = $d[$champ];

        return is_bool($valeur)
            ? $valeur
            : in_array(mb_strtoupper(trim((string) $valeur)), ['1', 'OUI', 'O', 'TRUE', 'VRAI', 'ACTIF', 'ACTIVE', 'X'], true);
    }

    // ------------------------------------------------------------------ import et export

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
            if ($valeur !== '' && !array_key_exists($champ, $donnees)) {
                $donnees[$champ] = $valeur;
            }
        }

        return $donnees;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function cleExistante(string $ressource, array $d): ?string
    {
        if ($ressource === 'categories') {
            $id = $this->repository->idCategorie((string) ($d['categorie'] ?? ''));

            return $id !== null ? (string) $id : null;
        }
        $cle = (string) ($d[$ressource === 'comptes' ? 'compte' : 'racine'] ?? '');

        return $cle !== '' && $this->repository->trouver($ressource, $cle) !== null ? $cle : null;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{0: string, 1: list<string>, 2: list<list<int|string|null>>}
     */
    private function tableauExport(string $ressource, array $items): array
    {
        $statut = static fn (array $i): string => $i['actif'] ? 'Actif' : 'Inactif';
        $code = static fn (array $l): string => $l['code'] ?? 'Hors SROT';
        $propre = static fn (?string $l): string => $l === self::HORS_SROT ? 'Hors SROT' : (string) $l;

        return match ($ressource) {
            'categories' => [
                'Catégories',
                ['Catégorie', 'Ligne SROT recettes', 'Motif hors SROT recettes', 'Ligne SROT dépenses', 'Motif hors SROT dépenses', 'Nb comptes', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['categorie'], $code($i['recettes']), $i['recettes']['motif'], $code($i['depenses']), $i['depenses']['motif'],
                    $i['nb_comptes'], $i['ordre'], $statut($i),
                ], $items),
            ],
            'comptes' => [
                'Comptes',
                [
                    'Compte', 'Libellé', 'Inclut les sous-comptes', 'Catégorie', 'Recettes → ligne', 'Dépenses → ligne',
                    'Ligne recettes particulière', 'Ligne dépenses particulière', 'Motif hors SROT', 'Aussi suivi dans', 'Statut',
                ],
                array_map(static fn (array $i): array => [
                    $i['compte'], $i['libelle'], $i['inclut_sous_comptes'] ? 'Oui' : 'Non', $i['categorie']['libelle'],
                    $code($i['recettes']), $code($i['depenses']), $propre($i['ligne_recettes_particuliere']), $propre($i['ligne_depenses_particuliere']),
                    $i['motif_hors_srot'], implode(', ', $i['suivi_ailleurs']), $statut($i),
                ], $items),
            ],
            default => [
                'Racines surveillées',
                ['Racine', 'Catégorie proposée', 'Nb comptes', 'Statut'],
                array_map(static fn (array $i): array => [$i['racine'], $i['categorie']['libelle'] ?? '', $i['nb_comptes'], $statut($i)], $items),
            ],
        };
    }

    // ------------------------------------------------------------------ outils

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    private function criteres(string $ressource, array $requete): array
    {
        $this->exigerRessource($ressource);
        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);
        $page = filter_var($requete['page'] ?? null, FILTER_VALIDATE_INT);
        $texte = static function (string $cle) use ($requete): ?string {
            $valeur = trim((string) ($requete[$cle] ?? ''));

            return $valeur !== '' ? $valeur : null;
        };
        $tri = $texte('tri');
        if ($tri !== null && !in_array($tri, $this->repository->trisAutorises($ressource), true)) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }
        $statut = $texte('statut');
        $categorie = $texte('categorie');

        return [
            'q' => mb_substr((string) $texte('q'), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
            'tri' => $tri,
            'ordre' => $texte('ordre') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'categorie' => $categorie !== null && ctype_digit($categorie) ? (int) $categorie : null,
            'recettes' => $texte('recettes'),
            'depenses' => $texte('depenses'),
            'exception' => match ($texte('exception')) {
                'oui' => true,
                'non' => false,
                default => null,
            },
        ];
    }

    private function exigerRessource(string $ressource): void
    {
        if (!in_array($ressource, ReferentielCorrespondantsRepository::RESSOURCES, true)) {
            throw new DonneesInvalidesException('Liste inconnue.');
        }
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function exigerImport(string $ressource, array $lignes): void
    {
        $this->exigerRessource($ressource);
        if ($lignes === []) {
            throw new DonneesInvalidesException('Le fichier ne contient aucune ligne.');
        }
        if (count($lignes) > self::MAX_LIGNES_IMPORT) {
            throw new DonneesInvalidesException(sprintf('Le fichier dépasse %d lignes : découpez-le.', self::MAX_LIGNES_IMPORT));
        }
    }

    private function entite(string $ressource, string $cle): CategorieCorrespondant|CompteCorrespondant|RacineCorrespondant
    {
        $entite = match ($ressource) {
            'categories' => $this->em->find(CategorieCorrespondant::class, (int) $cle),
            'comptes' => $this->em->find(CompteCorrespondant::class, $cle),
            default => $this->em->find(RacineCorrespondant::class, $cle),
        };

        return $entite ?? throw new DonneesInvalidesException('Cet élément est introuvable.');
    }

    /**
     * @param array<string, string> $erreurs
     */
    private function leverErreurs(array $erreurs): void
    {
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
    }

    private function motif(DonneesInvalidesException $e): string
    {
        return $e->getErreurs() !== [] ? implode(' ', array_values($e->getErreurs())) : $e->getMessage();
    }

    private function nombre(int $n, string $singulier, string $pluriel): string
    {
        return sprintf('%d %s', $n, $n > 1 ? $pluriel : $singulier);
    }
}
