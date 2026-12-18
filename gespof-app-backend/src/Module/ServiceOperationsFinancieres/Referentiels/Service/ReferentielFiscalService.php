<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\GroupeCompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneMatriceFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ModeReglementFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\NatureFiscale;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Enum\ModeRecouvrement;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\ActionInterditeException;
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
 * Référentiel des recettes fiscales : groupes de comptes, comptes, matrice RF, natures, modes de
 * règlement et paramètres de la chaîne. Une méthode par action ; la ressource choisit la
 * validation. Toute écriture est journalisée.
 *
 * Une ligne qui n'a jamais servi se supprime ; sinon la suppression est refusée (409) et on la
 * désactive. « Actif » vaut pour toutes les périodes : pas de dates de validité.
 * Seul le chef SOF passe une correspondance à « Validée ».
 */
final class ReferentielFiscalService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 2000;
    private const ROLE_VALIDATION = 'ROLE_CHEF_SOF';

    /** Comptes du référentiel « Recettes pétrolières » (4781-5x, 4783-5x). */
    private const COMPTES_PETROLE = '/^478[13]-5/';

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'groupes' => [
            'code' => 'code', 'libelle' => 'libelle', 'role' => 'role',
            'table' => 'table_nature', 'table_nature' => 'table_nature', 'table_de_nature' => 'table_nature',
            'ordre' => 'ordre', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'comptes' => [
            'compte' => 'compte', 'libelle' => 'libelle', 'groupe' => 'groupe', 'exercice' => 'exercice',
            'controle_contentieux' => 'controle_contentieux', 'controle_ou_contentieux' => 'controle_contentieux',
            'disponibilite_d_ordre' => 'disponibilite_ordre', 'disponibilite_ordre' => 'disponibilite_ordre',
            'petroliere_probable' => 'petroliere_probable',
            'ordre' => 'ordre', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'matrice' => [
            'code_rf' => 'code_rf', 'libelle' => 'libelle', 'niveau' => 'niveau', 'parent' => 'parent',
            'ligne_srot' => 'ligne_srot', 'petroliere' => 'petroliere', 'recette_petroliere' => 'petroliere',
            'correspondance' => 'validee', 'validee' => 'validee',
            'ordre' => 'ordre', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'natures' => [
            'table' => 'table_nature', 'table_nature' => 'table_nature', 'nature' => 'nature', 'libelle' => 'libelle',
            'code_rf' => 'code_rf', 'ligne_srot_directe' => 'ligne_srot_directe',
            'petroliere' => 'petroliere', 'recette_petroliere' => 'petroliere',
            'correspondance' => 'validee', 'validee' => 'validee', 'statut' => 'actif', 'actif' => 'actif',
        ],
        'modes' => [
            'code' => 'code', 'libelle' => 'libelle', 'mode_de_recouvrement' => 'mode_recouvrement', 'mode_recouvrement' => 'mode_recouvrement',
            'prise_en_charge_de_transfert' => 'prise_en_charge_transfert', 'prise_en_charge_transfert' => 'prise_en_charge_transfert',
            'statut' => 'actif', 'actif' => 'actif',
        ],
    ];

    /** Nom d'un élément dans les messages. */
    private const NOMS = [
        'groupes' => 'Ce groupe', 'comptes' => 'Ce compte', 'matrice' => 'Ce code RF',
        'natures' => 'Cette nature', 'modes' => 'Ce mode de règlement',
    ];

    public function __construct(
        private readonly ReferentielFiscalRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
    ) {
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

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
     * Listes des formulaires et des filtres.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->repository->options();
    }

    /**
     * @return array<string, mixed>
     */
    public function parametres(): array
    {
        $p = $this->repository->parametres();

        return [
            ParametreFiscal::PREFIXE_POSTE => $p[ParametreFiscal::PREFIXE_POSTE] ?? '',
            ParametreFiscal::EXCLURE_CONTROLES => ($p[ParametreFiscal::EXCLURE_CONTROLES] ?? 'non') === 'oui',
            ParametreFiscal::SOURCE_A_REPARTIR => $p[ParametreFiscal::SOURCE_A_REPARTIR] ?? '',
            ParametreFiscal::LIGNE_A_REPARTIR => $p[ParametreFiscal::LIGNE_A_REPARTIR] ?? '',
            ParametreFiscal::CODE_RF_A_REPARTIR => $p[ParametreFiscal::CODE_RF_A_REPARTIR] ?? '',
            ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE => $p[ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE] ?? '',
        ];
    }

    /**
     * Libellé Oracle d'un compte (GTR.VBAL) ou d'une nature (GTR.NATU), pour préremplir la saisie.
     *
     * @param array<string, mixed> $requete compte, ou table et nature
     *
     * @return array{libelle: string}
     */
    public function libelleOracle(array $requete): array
    {
        $compte = trim((string) ($requete['compte'] ?? ''));
        $table = trim((string) ($requete['table'] ?? ''));
        $nature = $this->codeNature($requete['nature'] ?? '');
        if ($compte !== '') {
            if (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1) {
                throw new DonneesInvalidesException('Saisissez d’abord le compte au format 9999-999.');
            }
            $cle = 'compte.'.$compte;
            $lire = fn (): ?string => $this->scriptPoolSof->libelleCompte($compte);
        } elseif (array_key_exists($table, GroupeCompteFiscal::TABLES) && preg_match('/^\d{1,4}$/', $nature) === 1) {
            $cle = 'nature.'.$table.'.'.$nature;
            $lire = fn (): ?string => $this->scriptPoolSof->libelleNature($table, $nature);
        } else {
            throw new DonneesInvalidesException('Saisissez d’abord le compte, ou la table et la nature.');
        }

        $valeur = $this->oracleCache->obtenir(
            'sof.ora.libelle.'.$cle,
            static function () use ($lire): array {
                try {
                    return ['libelle' => (string) ($lire() ?? '')];
                } catch (\Throwable $e) {
                    throw new LectureOracleException('Lecture du libellé Oracle impossible : '.$e->getMessage());
                }
            },
        );
        if ($valeur['libelle'] === '') {
            throw new DonneesInvalidesException('Oracle n’a pas de libellé pour cette valeur.');
        }

        return ['libelle' => $valeur['libelle']];
    }

    // ------------------------------------------------------------------
    // Actions
    // ------------------------------------------------------------------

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
     * Supprime une ligne jamais utilisée. Sinon : refus (409) avec le motif, l'écran propose alors
     * de désactiver.
     *
     * @return array{supprime: true}
     */
    public function supprimer(string $ressource, string $cle): array
    {
        $avant = $this->detail($ressource, $cle);
        $cle = $this->normaliserCle($ressource, $cle);

        if ($ressource === 'groupes') {
            $comptes = $this->repository->nbComptesDuGroupe($cle);
            if ($comptes > 0) {
                throw new ConflitMetierException(sprintf(
                    'Ce groupe a %s : supprimez ou déplacez ces comptes d’abord, ou désactivez le groupe.',
                    $this->nombre($comptes, 'compte'),
                ));
            }
        } elseif ($ressource === 'matrice') {
            $usages = $this->repository->usagesCodeRf($cle);
            $this->refuserCodeRfUtilise($cle, $usages, 'Supprimez');
        }
        if ($ressource !== 'groupes') {
            $operations = $this->repository->nbOperations($ressource, $cle);
            if ($operations > 0) {
                throw new ConflitMetierException(sprintf(
                    '%s a déjà servi (%s) : désactivez-%s.',
                    self::NOMS[$ressource],
                    $this->nombre($operations, 'opération'),
                    $ressource === 'natures' ? 'la' : 'le',
                ));
            }
        }
        $this->em->remove($this->entite($ressource, $cle));
        $this->em->flush();
        $this->journaliser('SUPPRIMER', $ressource, $cle, $avant, null);

        return ['supprime' => true];
    }

    /**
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
     * @param array<string, mixed> $d
     *
     * @return array<string, mixed>
     */
    public function enregistrerParametres(array $d): array
    {
        $avant = $this->parametres();
        $valeurs = [];
        $erreurs = [];

        if (array_key_exists(ParametreFiscal::PREFIXE_POSTE, $d)) {
            $prefixe = trim((string) $d[ParametreFiscal::PREFIXE_POSTE]);
            if (preg_match('/^\d{1,4}$/', $prefixe) !== 1) {
                $erreurs[ParametreFiscal::PREFIXE_POSTE] = 'Le préfixe est le début du code de poste : 1 à 4 chiffres (ex. 6).';
            }
            $valeurs[ParametreFiscal::PREFIXE_POSTE] = $prefixe;
        }
        if (array_key_exists(ParametreFiscal::EXCLURE_CONTROLES, $d)) {
            $valeurs[ParametreFiscal::EXCLURE_CONTROLES] = $this->booleen($d[ParametreFiscal::EXCLURE_CONTROLES]) ? 'oui' : 'non';
        }
        if (array_key_exists(ParametreFiscal::SOURCE_A_REPARTIR, $d)) {
            $source = mb_strtoupper(trim((string) $d[ParametreFiscal::SOURCE_A_REPARTIR]));
            if (!array_key_exists($source, ParametreFiscal::SOURCES_A_REPARTIR)) {
                $erreurs[ParametreFiscal::SOURCE_A_REPARTIR] = 'Choisissez la source des recettes à répartir.';
            }
            $valeurs[ParametreFiscal::SOURCE_A_REPARTIR] = $source;
        }
        if (array_key_exists(ParametreFiscal::LIGNE_A_REPARTIR, $d)) {
            $valeurs[ParametreFiscal::LIGNE_A_REPARTIR] = (string) $this->ligneSrot(
                $d[ParametreFiscal::LIGNE_A_REPARTIR],
                ParametreFiscal::LIGNE_A_REPARTIR,
                $erreurs,
                true,
            );
        }
        foreach ([ParametreFiscal::CODE_RF_A_REPARTIR, ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE] as $cle) {
            if (!array_key_exists($cle, $d)) {
                continue;
            }
            $code = mb_strtoupper($this->premierMot($d[$cle]));
            $ligne = $code !== '' ? $this->em->find(LigneMatriceFiscale::class, $code) : null;
            if (!$ligne instanceof LigneMatriceFiscale || !$ligne->isActif()) {
                $erreurs[$cle] = 'Choisissez un code RF actif de la matrice.';
            }
            $valeurs[$cle] = $code;
        }
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }

        foreach ($valeurs as $cle => $valeur) {
            $parametre = $this->em->find(ParametreFiscal::class, $cle);
            if ($parametre instanceof ParametreFiscal) {
                $parametre->setValeur($valeur);
            } else {
                $this->em->persist(new ParametreFiscal($cle, $valeur));
            }
        }
        $this->em->flush();
        $apres = $this->parametres();
        $this->journaliser('MODIFIER', 'parametres', 'chaine', $avant, $apres);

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

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_fiscal_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('recettes-fiscales-%s-%s.xlsx', $ressource, (new \DateTimeImmutable())->format('Ymd')),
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
            } catch (DonneesInvalidesException|ActionInterditeException|ConflitMetierException $e) {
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
            } catch (DonneesInvalidesException|ActionInterditeException|ConflitMetierException $e) {
                ++$resultat['ignores'];
                // Ligne 1 = en-têtes du fichier.
                $resultat['erreurs'][] = ['ligne' => $i + 2, 'motif' => $this->motif($e)];
            }
        }

        return $resultat;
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
        $texte = static function (string $cle) use ($requete): ?string {
            $valeur = mb_strtoupper(trim((string) ($requete[$cle] ?? '')));

            return $valeur !== '' ? $valeur : null;
        };
        $ouiNon = static fn (string $cle): ?bool => match ($texte($cle)) {
            'OUI' => true,
            'NON' => false,
            default => null,
        };

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => $parPage,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'groupe' => $texte('groupe'),
            'role' => $texte('role'),
            'exercice' => $texte('exercice'),
            'controle' => $ouiNon('controle'),
            'niveau' => $texte('niveau'),
            'table' => $texte('table'),
            'code_rf' => $texte('code_rf'),
            'ligne_srot' => $texte('ligne_srot'),
            'petroliere' => $ouiNon('petroliere'),
            'validee' => match ($texte('correspondance')) {
                'VALIDEE' => true,
                'A_CONFIRMER' => false,
                default => null,
            },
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
            'groupes' => $this->enregistrerGroupe($cle, $donnees, $simuler),
            'comptes' => $this->enregistrerCompte($cle, $donnees, $simuler),
            'matrice' => $this->enregistrerCodeRf($cle, $donnees, $simuler),
            'natures' => $this->enregistrerNature($cle, $donnees, $simuler),
            'modes' => $this->enregistrerMode($cle, $donnees, $simuler),
            default => throw new DonneesInvalidesException('Liste inconnue.'),
        };
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerGroupe(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('groupes', $cle) : null;
        \assert($entite === null || $entite instanceof GroupeCompteFiscal);

        $code = $this->cleSaisie($d, 'code', $entite?->getCode(), '/^[A-Z][A-Z0-9_]{0,31}$/', [
            'vide' => 'Le code est obligatoire.',
            'format' => 'Le code s’écrit en majuscules, sans espace (lettres, chiffres, « _ »), 32 caractères au plus.',
            'fige' => 'Le code d’un groupe ne se modifie pas.',
        ], $erreurs);
        $this->refuserDoublon($entite === null, GroupeCompteFiscal::class, $code, 'code', sprintf('Le groupe « %s » existe déjà.', $code), $erreurs);
        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);
        $role = $this->choix($d, 'role', $entite?->getRole(), GroupeCompteFiscal::ROLES, 'Choisissez le rôle : Transfert ou Prise en charge.', $erreurs);

        $table = $entite?->getTableNature();
        if (array_key_exists('table_nature', $d)) {
            $table = $this->premierMot($d['table_nature']);
            if ($table !== '' && !array_key_exists($table, GroupeCompteFiscal::TABLES)) {
                $erreurs['table_nature'] = 'Choisissez la table de nature : 52, 53 ou aucune.';
            }
            $table = $table !== '' ? $table : null;
        }
        if ($role === GroupeCompteFiscal::ROLE_PRISE_EN_CHARGE && $table === null) {
            $erreurs['table_nature'] ??= 'Un groupe « Prise en charge » a une table de nature (52 ou 53).';
        }
        $ordre = $this->ordre($d, $entite?->getOrdre(), $erreurs);
        $actif = $this->valeurBooleenne($d, 'actif', $entite?->isActif() ?? true);

        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $code;
        }
        if ($entite === null) {
            $entite = new GroupeCompteFiscal($code, $libelle, $role);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setRole($role)
            ->setTableNature($table)
            ->setOrdre($ordre ?? $this->repository->ordreSuivant('groupes'))
            ->setActif($actif);
        $this->em->flush();

        return $code;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerCompte(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('comptes', $cle) : null;
        \assert($entite === null || $entite instanceof CompteFiscal);

        $numero = $this->cleSaisie($d, 'compte', $entite?->getCompte(), '/^\d{4}-\d{1,3}$/', [
            'vide' => 'Le compte est obligatoire.',
            'format' => 'Le compte s’écrit au format 9999-999 (ex. 4781-11).',
            'fige' => 'Le numéro d’un compte ne se modifie pas : créez le nouveau compte et désactivez l’ancien.',
        ], $erreurs);
        if (preg_match(self::COMPTES_PETROLE, $numero) === 1) {
            $erreurs['compte'] = sprintf('Le compte %s est un compte pétrole : il se gère dans Référentiels › Recettes pétrolières.', $numero);
        }
        $this->refuserDoublon($entite === null, CompteFiscal::class, $numero, 'compte', sprintf('Le compte %s existe déjà.', $numero), $erreurs);
        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);

        $groupe = $entite?->getGroupe();
        $groupeChange = false;
        if ($entite === null || array_key_exists('groupe', $d)) {
            $code = mb_strtoupper($this->premierMot($d['groupe'] ?? ''));
            $nouveau = $code !== '' ? $this->em->find(GroupeCompteFiscal::class, $code) : null;
            if ($code === '') {
                $erreurs['groupe'] = 'Le groupe est obligatoire.';
            } elseif (!$nouveau instanceof GroupeCompteFiscal) {
                $erreurs['groupe'] = sprintf('Groupe « %s » inconnu.', $code);
            } elseif (!$nouveau->isActif() && $nouveau !== $groupe) {
                $erreurs['groupe'] = sprintf('Le groupe %s est désactivé.', $nouveau->getLibelle());
            }
            $groupeChange = $nouveau !== $groupe;
            $groupe = $nouveau;
        }
        $exercice = $this->choix($d, 'exercice', $entite?->getExercice() ?? (array_key_exists('exercice', $d) ? null : 'INDEFINI'), CompteFiscal::EXERCICES, 'Choisissez l’exercice : Courant, Antérieur ou Indéfini.', $erreurs);
        $ordre = $this->ordre($d, $entite?->getOrdre(), $erreurs);

        $this->leverErreurs($erreurs);
        if ($simuler || !$groupe instanceof GroupeCompteFiscal) {
            return $numero;
        }
        if ($entite === null) {
            $entite = new CompteFiscal($numero, $libelle, $groupe, $exercice);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setGroupe($groupe)
            ->setExercice($exercice)
            ->setControleContentieux($this->valeurBooleenne($d, 'controle_contentieux', $entite->isControleContentieux()))
            ->setDisponibiliteOrdre($this->valeurBooleenne($d, 'disponibilite_ordre', $entite->isDisponibiliteOrdre()))
            ->setPetroliereProbable($this->valeurBooleenne($d, 'petroliere_probable', $entite->isPetroliereProbable()))
            ->setOrdre($ordre === null || ($groupeChange && !array_key_exists('ordre', $d))
                ? $this->repository->ordreSuivant('comptes', $groupe->getCode())
                : $ordre)
            ->setActif($this->valeurBooleenne($d, 'actif', $entite->isActif()));
        $this->em->flush();

        return $numero;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerCodeRf(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('matrice', $cle) : null;
        \assert($entite === null || $entite instanceof LigneMatriceFiscale);

        $code = $this->cleSaisie($d, 'code_rf', $entite?->getCodeRf(), '/^RF[1-9]\d{0,5}$/', [
            'vide' => 'Le code RF est obligatoire.',
            'format' => 'Le code s’écrit RF suivi du numéro (ex. RF139).',
            'fige' => 'Le code RF ne se modifie pas.',
        ], $erreurs);
        $this->refuserDoublon($entite === null, LigneMatriceFiscale::class, $code, 'code_rf', sprintf('Le code %s existe déjà.', $code), $erreurs);
        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);
        $niveau = $this->choix($d, 'niveau', $entite?->getNiveau(), LigneMatriceFiscale::NIVEAUX, 'Choisissez le niveau : Rubrique, Sous-rubrique ou Détail.', $erreurs);
        if ($entite !== null && $niveau !== $entite->getNiveau() && $this->repository->usagesCodeRf($code)['enfants'] > 0) {
            $erreurs['niveau'] = 'Cette ligne a des lignes enfants : son niveau ne se modifie pas.';
        }

        $parent = $entite?->getParent();
        if (array_key_exists('parent', $d)) {
            $codeParent = mb_strtoupper($this->premierMot($d['parent']));
            $parent = $codeParent !== '' ? $this->em->find(LigneMatriceFiscale::class, $codeParent) : null;
        }
        $niveauParent = LigneMatriceFiscale::NIVEAU_PARENT[$niveau] ?? null;
        if ($niveauParent === null) {
            $parent = null;
        } elseif (!$parent instanceof LigneMatriceFiscale || $parent->getNiveau() !== $niveauParent || $parent->getCodeRf() === $code) {
            $erreurs['parent'] = $niveau === LigneMatriceFiscale::DETAIL
                ? 'Choisissez la sous-rubrique du détail.'
                : 'Choisissez la rubrique de la sous-rubrique.';
        }

        $petroliere = $this->valeurBooleenne($d, 'petroliere', $entite?->isPetroliere() ?? false);
        $ligne = array_key_exists('ligne_srot', $d)
            ? $this->ligneSrot($d['ligne_srot'], 'ligne_srot', $erreurs, false)
            : $entite?->getLigneSrot();
        if ($ligne !== null && $niveau === LigneMatriceFiscale::RUBRIQUE) {
            $erreurs['ligne_srot'] = 'Une rubrique n’a pas de ligne SROT : elle se saisit sur ses sous-rubriques.';
        } elseif ($ligne !== null && $petroliere) {
            $erreurs['ligne_srot'] = 'Une recette pétrolière n’a pas de ligne SROT ici : elle est reportée par la chaîne pétrole.';
        } elseif ($ligne === null && !$petroliere && $niveau === LigneMatriceFiscale::SOUS_RUBRIQUE) {
            $erreurs['ligne_srot'] ??= 'La ligne SROT d’une sous-rubrique est obligatoire, sauf recette pétrolière.';
        }
        // Même ligne que la sous-rubrique : héritée, donc non enregistrée.
        if ($niveau === LigneMatriceFiscale::DETAIL && $ligne !== null && $ligne === $parent?->getLigneSrot()) {
            $ligne = null;
        }
        $ordre = $this->ordre($d, $entite?->getOrdre(), $erreurs);
        $validee = $this->validee($d, $entite?->isValidee() ?? false);
        $actif = $this->valeurBooleenne($d, 'actif', $entite?->isActif() ?? true);

        $this->leverErreurs($erreurs);
        if ($entite !== null && $entite->isActif() && !$actif) {
            $this->refuserCodeRfUtilise($code, $this->repository->usagesCodeRf($code, true), 'Désactivez');
        }
        if ($simuler) {
            return $code;
        }
        if ($entite === null) {
            $entite = new LigneMatriceFiscale($code, $libelle, $niveau);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setNiveau($niveau)
            ->setParent($parent)
            ->setLigneSrot($ligne)
            ->setPetroliere($petroliere)
            ->setValidee($validee)
            ->setOrdre($ordre ?? (int) substr($code, 2))
            ->setActif($actif);
        $this->em->flush();

        return $code;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerNature(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('natures', $cle) : null;
        \assert($entite === null || $entite instanceof NatureFiscale);

        if ($entite === null) {
            $table = $this->premierMot($d['table_nature'] ?? '');
            $nature = $this->codeNature($d['nature'] ?? '');
            if (!array_key_exists($table, GroupeCompteFiscal::TABLES)) {
                $erreurs['table_nature'] = 'Choisissez la table : 52 ou 53.';
            }
            if (preg_match('/^\d{1,4}$/', $nature) !== 1) {
                $erreurs['nature'] = 'La nature est le code Oracle : 1 à 4 chiffres.';
            }
            if ($erreurs === [] && $this->repository->trouver('natures', $table.'-'.$nature) !== null) {
                $erreurs['nature'] = sprintf('La nature %s existe déjà dans la table %s.', $nature, $table);
            }
        } else {
            $table = $entite->getTableNature();
            $nature = $entite->getNature();
            $autreTable = array_key_exists('table_nature', $d) && !in_array($this->premierMot($d['table_nature']), ['', $table], true);
            $autreNature = array_key_exists('nature', $d) && !in_array($this->codeNature($d['nature']), ['', $nature], true);
            if ($autreTable || $autreNature) {
                $erreurs[$autreTable ? 'table_nature' : 'nature'] = 'La table et le code d’une nature ne se modifient pas.';
            }
        }
        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);

        $codeRf = $entite?->getCodeRf();
        if (array_key_exists('code_rf', $d)) {
            $code = mb_strtoupper($this->premierMot($d['code_rf']));
            $nouveau = $code !== '' ? $this->em->find(LigneMatriceFiscale::class, $code) : null;
            if ($code !== '' && !$nouveau instanceof LigneMatriceFiscale) {
                $erreurs['code_rf'] = sprintf('Code RF « %s » inconnu.', $code);
            } elseif ($nouveau?->getNiveau() === LigneMatriceFiscale::RUBRIQUE) {
                $erreurs['code_rf'] = 'Choisissez un code RF de niveau Détail ou Sous-rubrique.';
            } elseif ($nouveau !== null && !$nouveau->isActif() && $nouveau !== $codeRf) {
                $erreurs['code_rf'] = sprintf('Le code %s est désactivé.', $code);
            }
            $codeRf = $nouveau;
        }
        $directe = array_key_exists('ligne_srot_directe', $d)
            ? $this->ligneSrot($d['ligne_srot_directe'], 'ligne_srot_directe', $erreurs, false)
            : $entite?->getLigneSrotDirecte();
        if ($codeRf !== null) {
            // La ligne directe ne sert qu'aux natures hors matrice.
            if ($directe !== null && array_key_exists('ligne_srot_directe', $d)) {
                $erreurs['ligne_srot_directe'] = 'La ligne SROT vient du code RF : laissez ce champ vide.';
            }
            $directe = null;
        } elseif ($directe === null) {
            $erreurs['code_rf'] ??= 'Choisissez un code RF, ou à défaut une ligne SROT directe.';
        }

        $petroliere = $this->valeurBooleenne($d, 'petroliere', $entite?->isPetroliere() ?? ($codeRf?->isPetroliere() ?? false));
        $validee = $this->validee($d, $entite?->isValidee() ?? false);
        $actif = $this->valeurBooleenne($d, 'actif', $entite?->isActif() ?? true);

        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $table.'-'.$nature;
        }
        if ($entite === null) {
            $entite = new NatureFiscale($table, $nature, $libelle);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setCodeRf($codeRf)
            ->setLigneSrotDirecte($directe)
            ->setPetroliere($petroliere)
            ->setValidee($validee)
            ->setActif($actif);
        $this->em->flush();

        return $table.'-'.$nature;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function enregistrerMode(?string $cle, array $d, bool $simuler): string
    {
        $erreurs = [];
        $entite = $cle !== null ? $this->entite('modes', $cle) : null;
        \assert($entite === null || $entite instanceof ModeReglementFiscal);

        $code = $this->cleSaisie($d, 'code', $entite?->getCode(), '/^\d{1,4}$/', [
            'vide' => 'Le code est obligatoire.',
            'format' => 'Le code est celui du mode de règlement Oracle : 1 à 4 chiffres (ex. 299).',
            'fige' => 'Le code d’un mode de règlement ne se modifie pas.',
        ], $erreurs);
        $this->refuserDoublon($entite === null, ModeReglementFiscal::class, $code, 'code', sprintf('Le mode %s existe déjà.', $code), $erreurs);
        $libelle = $this->texteObligatoire($d, 'libelle', $entite?->getLibelle(), 'Le libellé est obligatoire.', $erreurs);
        $modes = [];
        foreach (ModeRecouvrement::cases() as $m) {
            $modes[$m->value] = $m->libelle();
        }
        $mode = $this->choix($d, 'mode_recouvrement', $entite?->getModeRecouvrement()->value, $modes, 'Choisissez le mode de recouvrement.', $erreurs);

        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $code;
        }
        if ($entite === null) {
            $entite = new ModeReglementFiscal($code, $libelle, ModeRecouvrement::from($mode));
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)
            ->setModeRecouvrement(ModeRecouvrement::from($mode))
            ->setPriseEnChargeTransfert($this->valeurBooleenne($d, 'prise_en_charge_transfert', $entite->isPriseEnChargeTransfert()))
            ->setActif($this->valeurBooleenne($d, 'actif', $entite->isActif()));
        $this->em->flush();

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $cle = $this->normaliserCle($ressource, $cle);
        if ($ressource === 'matrice' && !$actif) {
            $this->refuserCodeRfUtilise($cle, $this->repository->usagesCodeRf($cle, true), 'Désactivez');
        }
        $this->entite($ressource, $cle)->setActif($actif);
        $this->em->flush();

        $apres = $this->detail($ressource, $cle);
        $this->journaliser($actif ? 'REACTIVER' : 'DESACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Un code RF dont dépendent des lignes, des natures ou un paramètre ne se supprime ni ne se désactive.
     *
     * @param array{enfants: int, natures: int, parametres: int} $usages
     */
    private function refuserCodeRfUtilise(string $codeRf, array $usages, string $verbe): void
    {
        $motifs = [];
        if ($usages['enfants'] > 0) {
            $motifs[] = $this->nombre($usages['enfants'], 'ligne enfant', 'lignes enfants');
        }
        if ($usages['natures'] > 0) {
            $motifs[] = $this->nombre($usages['natures'], 'nature');
        }
        if ($motifs !== []) {
            throw new ConflitMetierException(sprintf('Le code %s a %s. %s ou déplacez-les d’abord.', $codeRf, implode(' et ', $motifs), $verbe));
        }
        if ($usages['parametres'] > 0) {
            throw new ConflitMetierException(sprintf('Le code %s est utilisé dans les paramètres de la chaîne (onglet Identification).', $codeRf));
        }
    }

    // ------------------------------------------------------------------
    // Import et export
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
        $cle = $this->normaliserCle($ressource, match ($ressource) {
            'comptes' => (string) ($d['compte'] ?? ''),
            'matrice' => (string) ($d['code_rf'] ?? ''),
            'natures' => $this->premierMot($d['table_nature'] ?? '').'-'.($d['nature'] ?? ''),
            default => (string) ($d['code'] ?? ''),
        });

        return $cle !== '' && $this->repository->trouver($ressource, $cle) !== null ? $cle : null;
    }

    /**
     * @param array<string, mixed> $d
     *
     * @return array<string, string>
     */
    private function resumeImport(string $ressource, array $d): array
    {
        // Clés = en-têtes du fichier (ceux de l'export), affichés tels quels dans l'aperçu.
        $champs = match ($ressource) {
            'groupes' => ['code' => 'Code', 'libelle' => 'Libellé', 'role' => 'Rôle', 'table_nature' => 'Table'],
            'comptes' => ['compte' => 'Compte', 'libelle' => 'Libellé', 'groupe' => 'Groupe'],
            'matrice' => ['code_rf' => 'Code RF', 'libelle' => 'Libellé', 'niveau' => 'Niveau', 'ligne_srot' => 'Ligne SROT'],
            'natures' => ['table_nature' => 'Table', 'nature' => 'Nature', 'libelle' => 'Libellé', 'code_rf' => 'Code RF'],
            default => ['code' => 'Code', 'libelle' => 'Libellé', 'mode_recouvrement' => 'Mode de recouvrement'],
        };
        $resume = [];
        foreach ($champs as $champ => $entete) {
            $resume[$entete] = (string) ($d[$champ] ?? '');
        }

        return $resume;
    }

    /**
     * @param list<array<string, mixed>> $items
     *
     * @return array{0: string, 1: list<string>, 2: list<list<int|string|null>>}
     */
    private function tableauExport(string $ressource, array $items): array
    {
        $ouiNon = static fn (bool $v): string => $v ? 'Oui' : 'Non';
        $statut = static fn (bool $v): string => $v ? 'Actif' : 'Inactif';
        $correspondance = static fn (bool $v): string => $v ? 'Validée' : 'À confirmer';

        return match ($ressource) {
            'groupes' => [
                'Groupes de comptes',
                ['Code', 'Libellé', 'Rôle', 'Table', 'Nb comptes', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['code'], $i['libelle'], $i['role']['libelle'], $i['table_nature'], $i['nb_comptes'], $i['ordre'], $statut($i['actif']),
                ], $items),
            ],
            'comptes' => [
                'Comptes',
                ['Compte', 'Libellé', 'Groupe', 'Rôle', 'Table', 'Exercice', 'Contrôle contentieux', 'Disponibilité ordre', 'Pétrolière probable', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['compte'], $i['libelle'], $i['groupe']['code'], $i['role']['libelle'], $i['table_nature'], $i['exercice']['libelle'],
                    $ouiNon($i['controle_contentieux']), $ouiNon($i['disponibilite_ordre']), $ouiNon($i['petroliere_probable']), $i['ordre'], $statut($i['actif']),
                ], $items),
            ],
            'matrice' => [
                'Matrice RF',
                ['Code RF', 'Libellé', 'Niveau', 'Parent', 'Ligne SROT', 'Ligne héritée', 'Pétrolière', 'Correspondance', 'Ordre', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['code_rf'], $i['libelle'], $i['niveau']['libelle'], $i['parent']['code'] ?? '', $i['ligne_srot']['code'] ?? '',
                    $ouiNon($i['ligne_srot_heritee']), $ouiNon($i['petroliere']), $correspondance($i['validee']), $i['ordre'], $statut($i['actif']),
                ], $items),
            ],
            'natures' => [
                'Natures',
                ['Table', 'Nature', 'Libellé', 'Code RF', 'Libellé RF', 'Ligne SROT directe', 'Ligne SROT', 'Pétrolière', 'Correspondance', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['table_nature'], $i['nature'], $i['libelle'], $i['code_rf']['code'] ?? '', $i['code_rf']['libelle'] ?? '',
                    $i['ligne_srot_directe'] ?? '', $i['ligne_srot']['code'] ?? '', $ouiNon($i['petroliere']), $correspondance($i['validee']), $statut($i['actif']),
                ], $items),
            ],
            default => [
                'Modes de règlement',
                ['Code', 'Libellé', 'Mode de recouvrement', 'Prise en charge de transfert', 'Statut'],
                array_map(static fn (array $i): array => [
                    $i['code'], $i['libelle'], $i['mode_recouvrement']['libelle'], $ouiNon($i['prise_en_charge_transfert']), $statut($i['actif']),
                ], $items),
            ],
        };
    }

    // ------------------------------------------------------------------
    // Champs
    // ------------------------------------------------------------------

    /**
     * Clé saisie à la création, figée ensuite.
     *
     * @param array<string, mixed>                             $d
     * @param array{vide: string, format: string, fige: string} $messages
     * @param array<string, string>                            $erreurs
     */
    private function cleSaisie(array $d, string $champ, ?string $actuelle, string $format, array $messages, array &$erreurs): string
    {
        $saisie = mb_strtoupper(trim((string) ($d[$champ] ?? '')));
        if ($actuelle !== null) {
            if ($saisie !== '' && $saisie !== $actuelle) {
                $erreurs[$champ] = $messages['fige'];
            }

            return $actuelle;
        }
        if ($saisie === '') {
            $erreurs[$champ] = $messages['vide'];
        } elseif (preg_match($format, $saisie) !== 1) {
            $erreurs[$champ] = $messages['format'];
        }

        return $saisie;
    }

    /**
     * @param class-string          $classe
     * @param array<string, string> $erreurs
     */
    private function refuserDoublon(bool $creation, string $classe, string $cle, string $champ, string $message, array &$erreurs): void
    {
        if ($creation && !isset($erreurs[$champ]) && $this->em->find($classe, $cle) !== null) {
            $erreurs[$champ] = $message;
        }
    }

    /**
     * Valeur d'une liste fermée, donnée par son code ou son libellé.
     *
     * @param array<string, mixed>  $d
     * @param array<string, string> $choix   code → libellé
     * @param array<string, string> $erreurs
     */
    private function choix(array $d, string $champ, ?string $actuel, array $choix, string $message, array &$erreurs): string
    {
        if (!array_key_exists($champ, $d) && $actuel !== null) {
            return $actuel;
        }
        $saisie = $this->cle($d[$champ] ?? '');
        foreach ($choix as $code => $libelle) {
            if ($saisie !== '' && ($saisie === $this->cle($code) || $saisie === $this->cle($libelle))) {
                return (string) $code;
            }
        }
        $erreurs[$champ] = $message;

        return '';
    }

    /**
     * Code d'une ligne SROT de source IMPOTS, ou null.
     *
     * @param array<string, string> $erreurs
     */
    private function ligneSrot(mixed $valeur, string $champ, array &$erreurs, bool $obligatoire): ?string
    {
        $code = mb_strtoupper($this->premierMot($valeur));
        if ($code === '') {
            if ($obligatoire) {
                $erreurs[$champ] = 'Choisissez une ligne SROT.';
            }

            return null;
        }
        if (!in_array($code, array_column($this->repository->lignesSrot(), 'code'), true)) {
            $erreurs[$champ] = 'Choisissez une ligne active de la Nomenclature SROT recettes, source Impôts.';
        }

        return $code;
    }

    /**
     * « Validée » : réservé au chef SOF quand la correspondance ne l'était pas.
     *
     * @param array<string, mixed> $d
     */
    private function validee(array $d, bool $actuelle): bool
    {
        $demandee = $this->valeurBooleenne($d, 'validee', $actuelle);
        if ($demandee && !$actuelle && !$this->security->isGranted(self::ROLE_VALIDATION)) {
            throw new ActionInterditeException('Seul le chef SOF valide une correspondance.');
        }

        return $demandee;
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
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     */
    private function ordre(array $d, ?int $actuel, array &$erreurs): ?int
    {
        if (!array_key_exists('ordre', $d) || trim((string) $d['ordre']) === '') {
            return $actuel;
        }
        $entier = filter_var(trim((string) $d['ordre']), FILTER_VALIDATE_INT);
        if (!is_int($entier) || $entier < 0) {
            $erreurs['ordre'] = 'Saisissez un nombre entier positif.';

            return null;
        }

        return $entier;
    }

    /**
     * @param array<string, mixed> $d
     */
    private function valeurBooleenne(array $d, string $champ, bool $actuelle): bool
    {
        return array_key_exists($champ, $d) ? $this->booleen($d[$champ]) : $actuelle;
    }

    private function booleen(mixed $valeur): bool
    {
        if (is_bool($valeur)) {
            return $valeur;
        }

        return in_array(
            $this->cle($valeur),
            ['1', 'OUI', 'O', 'TRUE', 'VRAI', 'ACTIF', 'ACTIVE', 'YES', 'X', 'VALIDEE', 'VALIDE'],
            true,
        );
    }

    /** Code Oracle d'une nature, sans zéro de tête (« 03 » → 3). */
    private function codeNature(mixed $valeur): string
    {
        $texte = trim((string) ($valeur ?? ''));

        return $texte === '' ? '' : (ltrim($texte, '0') ?: '0');
    }

    /** Majuscules sans accents, « _ » à la place des espaces et tirets (comparaison de codes et de libellés). */
    private function cle(mixed $valeur): string
    {
        $texte = mb_strtoupper(trim((string) ($valeur ?? '')));
        $texte = strtr($texte, ['À' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ç' => 'C']);

        return (string) preg_replace('/[\s\-]+/', '_', $texte);
    }

    /** Premier mot d'une cellule (« RF2 · TVA brute » → RF2 ; « 184 · RECETTES BRUTES » → 184). */
    private function premierMot(mixed $valeur): string
    {
        $mots = preg_split('/[\s·—–]+/u', trim((string) ($valeur ?? '')));

        return trim((string) ($mots[0] ?? ''));
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    private function exigerRessource(string $ressource): void
    {
        if (!in_array($ressource, ReferentielFiscalRepository::RESSOURCES, true)) {
            throw new DonneesInvalidesException('Liste inconnue.');
        }
    }

    private function normaliserCle(string $ressource, string $cle): string
    {
        $cle = mb_strtoupper(trim($cle));
        if ($ressource !== 'natures') {
            return $cle;
        }
        [$table, $nature] = array_pad(explode('-', $cle, 2), 2, '');

        return trim($table).'-'.$this->codeNature($nature);
    }

    private function entite(string $ressource, string $cle): GroupeCompteFiscal|CompteFiscal|LigneMatriceFiscale|NatureFiscale|ModeReglementFiscal
    {
        if ($ressource === 'natures') {
            [$table, $nature] = array_pad(explode('-', $cle, 2), 2, '');
            $entite = $this->em->getRepository(NatureFiscale::class)->findOneBy(['tableNature' => $table, 'nature' => $nature]);
        } else {
            $entite = $this->em->find(match ($ressource) {
                'groupes' => GroupeCompteFiscal::class,
                'comptes' => CompteFiscal::class,
                'matrice' => LigneMatriceFiscale::class,
                default => ModeReglementFiscal::class,
            }, $cle);
        }

        return $entite ?? throw new DonneesInvalidesException(self::NOMS[$ressource].' est introuvable.');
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

    /**
     * @param array<string, string> $erreurs
     */
    private function leverErreurs(array $erreurs): void
    {
        if ($erreurs !== []) {
            throw DonneesInvalidesException::pourChamps($erreurs);
        }
    }

    private function motif(\Throwable $e): string
    {
        $erreurs = $e instanceof DonneesInvalidesException ? $e->getErreurs() : [];

        return $erreurs !== [] ? implode(' ', array_values($erreurs)) : $e->getMessage();
    }

    private function nombre(int $n, string $singulier, ?string $pluriel = null): string
    {
        return sprintf('%d %s', $n, $n > 1 ? ($pluriel ?? $singulier.'s') : $singulier);
    }

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $ressource, string $cle, ?array $avant, ?array $apres): void
    {
        $utilisateur = $this->security->getUser();
        $this->journalAuditService->enregistrer(
            $action,
            'referentiel_fiscal_'.$ressource,
            $cle,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
    }
}
