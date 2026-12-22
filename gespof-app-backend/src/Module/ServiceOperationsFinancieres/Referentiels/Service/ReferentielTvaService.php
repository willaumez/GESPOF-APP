<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteTva;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreTva;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielTvaRepository;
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
 * Référentiel des remboursements de TVA : comptes et natures extraits, par rôle, et paramètres de la
 * chaîne. Toute écriture est journalisée.
 *
 * Compte, table, nature et rôle identifient une ligne et ne se modifient pas. Chaque rôle garde au
 * moins une ligne active. Une ligne qui a servi ne se supprime pas (409) : on la désactive.
 * « Actif » vaut pour toutes les périodes : pas de dates de validité.
 */
final class ReferentielTvaService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    /** Saisie de la nature (formulaire, import, export) pour les opérations sans nature. */
    public const SANS_NATURE = 'Sans nature';

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 500;

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'compte' => 'compte',
        'table' => 'table_nature', 'table_nature' => 'table_nature', 'table_de_nature' => 'table_nature',
        'nature' => 'nature', 'libelle' => 'libelle', 'role' => 'role',
        'disponibilites' => 'disponibilites', 'disponibilites_ig' => 'disponibilites',
        'statut' => 'actif', 'actif' => 'actif',
    ];

    public function __construct(
        private readonly ReferentielTvaRepository $repository,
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
        $this->exigerRessource($ressource);
        $criteres = $this->criteres($requete);
        $resultat = $this->repository->paginer($criteres);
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

        return $this->repository->trouver((int) $cle)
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
     * @return array<string, string>
     */
    public function parametres(): array
    {
        $p = $this->repository->parametres();

        return [
            ParametreTva::APPARIEMENT => $p[ParametreTva::APPARIEMENT] ?? '',
            ParametreTva::LIGNE_COURANTS => $p[ParametreTva::LIGNE_COURANTS] ?? '',
            ParametreTva::LIGNE_ARRIERES => $p[ParametreTva::LIGNE_ARRIERES] ?? '',
            ParametreTva::MOIS_RATTACHEMENT => $p[ParametreTva::MOIS_RATTACHEMENT] ?? '',
        ];
    }

    /**
     * Libellés Oracle du compte (GTR.VBAL) et de la nature (GTR.NATU), pour préremplir la saisie.
     * La nature se lit toujours avec sa table : le code 81 existe dans 21 tables.
     *
     * @param array<string, mixed> $requete compte, et table et nature si elles sont saisies
     *
     * @return array{libelle: string}
     */
    public function libelleOracle(array $requete): array
    {
        $compte = trim((string) ($requete['compte'] ?? ''));
        $table = trim((string) ($requete['table'] ?? ''));
        $nature = $this->codeNature($requete['nature'] ?? '');
        if (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1) {
            throw new DonneesInvalidesException('Saisissez d’abord le compte au format 9999-999.');
        }
        $libelles = [$this->lireLibelle('compte.'.$compte, fn (): ?string => $this->scriptPoolSof->libelleCompte($compte))];
        if (array_key_exists($table, CompteTva::TABLES) && preg_match('/^\d{1,4}$/', $nature) === 1) {
            $libelles[] = $this->lireLibelle('nature.'.$table.'.'.$nature, fn (): ?string => $this->scriptPoolSof->libelleNature($table, $nature));
        }
        $libelle = implode(' · ', array_filter($libelles, static fn (string $l): bool => $l !== ''));
        if ($libelle === '') {
            throw new DonneesInvalidesException('Oracle n’a pas de libellé pour cette valeur.');
        }

        return ['libelle' => mb_substr($libelle, 0, 255)];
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
        $cle = (string) $this->enregistrer(null, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('CREER', 'comptes', $cle, null, $apres);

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
        $this->enregistrer((int) $cle, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('MODIFIER', 'comptes', $cle, $avant, $apres);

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
        $ligne = $this->entite((int) $cle);
        $this->garderUneLigneActive($ligne);
        $operations = $this->repository->nbOperations($ligne);
        if ($operations > 0) {
            throw new ConflitMetierException(sprintf(
                'Cette ligne a déjà servi (%d opération%s) : désactivez-la.',
                $operations,
                $operations > 1 ? 's' : '',
            ));
        }
        $this->em->remove($ligne);
        $this->em->flush();
        $this->journaliser('SUPPRIMER', 'comptes', $cle, $avant, null);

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
     * @return array<string, string>
     */
    public function enregistrerParametres(array $d): array
    {
        $avant = $this->parametres();
        $valeurs = $avant;
        $erreurs = [];
        if (array_key_exists(ParametreTva::APPARIEMENT, $d)) {
            $valeurs[ParametreTva::APPARIEMENT] = $this->choix($d[ParametreTva::APPARIEMENT], ParametreTva::APPARIEMENTS, ParametreTva::APPARIEMENT, 'Choisissez la règle d’appariement.', $erreurs);
        }
        if (array_key_exists(ParametreTva::MOIS_RATTACHEMENT, $d)) {
            $valeurs[ParametreTva::MOIS_RATTACHEMENT] = $this->choix($d[ParametreTva::MOIS_RATTACHEMENT], ParametreTva::RATTACHEMENTS, ParametreTva::MOIS_RATTACHEMENT, 'Choisissez le mois de rattachement.', $erreurs);
        }
        $lignes = array_column($this->repository->lignesSrot(), 'code');
        foreach ([ParametreTva::LIGNE_COURANTS, ParametreTva::LIGNE_ARRIERES] as $cle) {
            if (!array_key_exists($cle, $d)) {
                continue;
            }
            $valeurs[$cle] = mb_strtoupper($this->premierMot($d[$cle]));
            if (!in_array($valeurs[$cle], $lignes, true)) {
                $erreurs[$cle] = 'Choisissez une ligne active de la Nomenclature SROT recettes.';
            }
        }
        if ($erreurs === [] && $valeurs[ParametreTva::LIGNE_COURANTS] === $valeurs[ParametreTva::LIGNE_ARRIERES]) {
            $erreurs[array_key_exists(ParametreTva::LIGNE_ARRIERES, $d) ? ParametreTva::LIGNE_ARRIERES : ParametreTva::LIGNE_COURANTS]
                = 'Les remboursements courants et arriérés ont chacun leur ligne SROT.';
        }
        $this->leverErreurs($erreurs);

        foreach ($valeurs as $cle => $valeur) {
            $parametre = $this->em->find(ParametreTva::class, $cle);
            if ($parametre instanceof ParametreTva) {
                $parametre->setValeur($valeur);
            } else {
                $this->em->persist(new ParametreTva($cle, $valeur));
            }
        }
        $this->em->flush();
        $apres = $this->parametres();
        $this->journaliser('MODIFIER', 'parametres', 'chaine', $avant, $apres);

        return $apres;
    }

    /**
     * Excel de la liste filtrée (toutes les pages), réimportable tel quel.
     *
     * @param array<string, mixed> $requete
     *
     * @return array{nom: string, contenu: string}
     */
    public function exporter(string $ressource, array $requete): array
    {
        $this->exigerRessource($ressource);
        $criteres = ['par_page' => null, 'page' => 1] + $this->criteres($requete);
        $lignes = array_map(static fn (array $i): array => [
            $i['compte'],
            $i['table_nature'] ?? '',
            $i['nature'] ?? self::SANS_NATURE,
            $i['libelle'],
            $i['role']['libelle'],
            $i['disponibilites']['libelle'] ?? '',
            $i['actif'] ? 'Actif' : 'Inactif',
        ], $this->repository->paginer($criteres)['items']);

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Comptes et natures');
        foreach ([['Compte', 'Table', 'Nature', 'Libellé', 'Rôle', 'Disponibilités IG', 'Statut'], ...$lignes] as $i => $ligne) {
            foreach ($ligne as $j => $valeur) {
                $feuille->setCellValueExplicit(Coordinate::stringFromColumnIndex($j + 1).($i + 1), (string) $valeur, DataType::TYPE_STRING);
            }
        }
        $style = $feuille->getStyle('A1:G1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E6650');
        foreach (range('A', 'G') as $colonne) {
            $feuille->getColumnDimension($colonne)->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_tva_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('remboursements-tva-comptes-%s.xlsx', (new \DateTimeImmutable())->format('Ymd')),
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
            $donnees = $this->donneesImport($ligne);
            $id = $this->idExistant($donnees);
            $motif = null;
            try {
                $this->enregistrer($id, $donnees, true);
                $action = $id === null ? 'creer' : 'modifier';
                ++$resultat[$id === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException|ConflitMetierException $e) {
                $action = 'erreur';
                $motif = $this->motif($e);
                ++$resultat['ignores'];
            }
            // Clés = en-têtes du fichier, affichés tels quels dans l'aperçu.
            $resultat['apercu'][] = [
                'action' => $action,
                'Compte' => (string) ($donnees['compte'] ?? ''),
                'Table' => (string) ($donnees['table_nature'] ?? ''),
                'Nature' => (string) ($donnees['nature'] ?? ''),
                'Rôle' => (string) ($donnees['role'] ?? ''),
            ] + ($motif !== null ? ['motif' => $motif] : []);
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
            $donnees = $this->donneesImport($ligne);
            $id = $this->idExistant($donnees);
            try {
                $avant = $id !== null ? $this->repository->trouver($id) : null;
                $nouvelId = $this->enregistrer($id, $donnees, false);
                $this->journaliser('IMPORTER', 'comptes', (string) $nouvelId, $avant, $this->repository->trouver($nouvelId));
                ++$resultat[$id === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException|ConflitMetierException $e) {
                ++$resultat['ignores'];
                // Ligne 1 = en-têtes du fichier.
                $resultat['erreurs'][] = ['ligne' => $i + 2, 'motif' => $this->motif($e)];
            }
        }

        return $resultat;
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * Valide puis, hors simulation, écrit. Renvoie l'identifiant (0 pour une création simulée).
     *
     * @param array<string, mixed> $d
     */
    private function enregistrer(?int $id, array $d, bool $simuler): int
    {
        $entite = $id !== null ? $this->entite($id) : null;
        $erreurs = [];
        $saisie = $this->identifiants($d, $entite === null, $erreurs);
        if ($entite !== null) {
            $actuels = [
                'compte' => $entite->getCompte(), 'table_nature' => $entite->getTableNature(),
                'nature' => $entite->getNature(), 'role' => $entite->getRole(),
            ];
            foreach ($saisie as $champ => $valeur) {
                if ($valeur !== $actuels[$champ]) {
                    $erreurs[$champ] = 'Cette valeur ne se modifie pas : créez une nouvelle ligne et désactivez celle-ci.';
                }
            }
            $saisie = $actuels;
        } elseif ($erreurs === [] && $this->repository->idExistant(...array_values($saisie)) !== null) {
            $erreurs['compte'] = 'Cette ligne existe déjà : même compte, même table, même nature et même rôle.';
        }

        $libelle = $entite?->getLibelle() ?? '';
        if ($entite === null || array_key_exists('libelle', $d)) {
            $libelle = trim((string) ($d['libelle'] ?? ''));
            if ($libelle === '') {
                $erreurs['libelle'] = 'Le libellé est obligatoire.';
            } elseif (mb_strlen($libelle) > 255) {
                $erreurs['libelle'] = 'Ce texte ne doit pas dépasser 255 caractères.';
            }
        }
        $disponibilites = null;
        if ($saisie['role'] === CompteTva::REGLEMENTS_IG) {
            $disponibilites = trim((string) ($d['disponibilites'] ?? '')) !== ''
                ? $this->choix($d['disponibilites'], CompteTva::DISPONIBILITES, 'disponibilites', 'Choisissez les disponibilités.', $erreurs)
                : ($entite?->getDisponibilites() ?? 'NB');
        }
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);
        $this->leverErreurs($erreurs);
        if ($entite !== null && !$actif) {
            $this->garderUneLigneActive($entite);
        }
        if ($simuler) {
            return $id ?? 0;
        }

        if ($entite === null) {
            $entite = new CompteTva($saisie['compte'], $saisie['table_nature'], $saisie['nature'], $saisie['role'], $libelle);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)->setDisponibilites($disponibilites)->setActif($actif);
        $this->em->flush();

        return (int) $entite->getId();
    }

    /**
     * Compte, table, nature et rôle saisis, normalisés. En modification, seuls les champs reçus.
     *
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     *
     * @return array<string, string>
     */
    private function identifiants(array $d, bool $creation, array &$erreurs): array
    {
        $out = [];
        if ($creation || array_key_exists('compte', $d)) {
            $out['compte'] = trim((string) ($d['compte'] ?? ''));
            if ($out['compte'] === '') {
                $erreurs['compte'] = 'Le compte est obligatoire.';
            } elseif (preg_match('/^\d{4}-\d{1,3}$/', $out['compte']) !== 1) {
                $erreurs['compte'] = 'Le compte s’écrit au format 9999-999 (ex. 4781-31).';
            }
        }
        $sansNature = $this->cle($d['nature'] ?? '') === $this->cle(self::SANS_NATURE);
        if ($creation || array_key_exists('table_nature', $d) || $sansNature) {
            $out['table_nature'] = $sansNature ? '' : $this->premierMot($d['table_nature'] ?? '');
            if (!$sansNature && !array_key_exists($out['table_nature'], CompteTva::TABLES)) {
                $erreurs['table_nature'] = 'Choisissez la table de nature : 52 ou 53.';
            }
        }
        if ($creation || array_key_exists('nature', $d)) {
            $out['nature'] = $sansNature ? '' : $this->codeNature($d['nature'] ?? '');
            if (!$sansNature && preg_match('/^\d{1,4}$/', $out['nature']) !== 1) {
                $erreurs['nature'] = 'La nature est le code Oracle (1 à 4 chiffres), ou « Sans nature ».';
            }
        }
        if ($creation || array_key_exists('role', $d)) {
            $out['role'] = $this->choix($d['role'] ?? '', CompteTva::ROLES, 'role', 'Choisissez le rôle : Mandats DC et RAP, ou Règlements IG.', $erreurs);
            if ($creation && $sansNature && $out['role'] === CompteTva::MANDATS_DC) {
                $erreurs['nature'] = '« Sans nature » ne vaut que pour les règlements IG.';
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $ligne = $this->entite((int) $cle);
        if (!$actif) {
            $this->garderUneLigneActive($ligne);
        }
        $ligne->setActif($actif);
        $this->em->flush();
        $apres = $this->detail($ressource, $cle);
        $this->journaliser($actif ? 'REACTIVER' : 'DESACTIVER', 'comptes', $cle, $avant, $apres);

        return $apres;
    }

    /** Sans ligne active d'un rôle, la chaîne n'aurait plus rien à extraire. */
    private function garderUneLigneActive(CompteTva $ligne): void
    {
        if ($ligne->isActif() && $this->repository->nbAutresActives($ligne->getRole(), (int) $ligne->getId()) === 0) {
            throw new ConflitMetierException(sprintf(
                'C’est la dernière ligne active du rôle « %s » : ajoutez-en une autre d’abord.',
                CompteTva::ROLES[$ligne->getRole()],
            ));
        }
    }

    private function entite(int $id): CompteTva
    {
        return $this->em->find(CompteTva::class, $id) ?? throw new DonneesInvalidesException('Cette ligne est introuvable.');
    }

    // ------------------------------------------------------------------
    // Import et champs
    // ------------------------------------------------------------------

    /**
     * Cellules non vides seulement : une cellule vide laisse la valeur actuelle.
     *
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private function donneesImport(array $ligne): array
    {
        $donnees = [];
        foreach (self::COLONNES_IMPORT as $entete => $champ) {
            $valeur = trim((string) ($ligne[$entete] ?? ''));
            if ($valeur !== '' && !array_key_exists($champ, $donnees)) {
                $donnees[$champ] = $valeur;
            }
        }

        return $donnees;
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function idExistant(array $donnees): ?int
    {
        $erreurs = [];
        $saisie = $this->identifiants($donnees, true, $erreurs);

        return $erreurs === [] ? $this->repository->idExistant(...array_values($saisie)) : null;
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    private function criteres(array $requete): array
    {
        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);
        $page = filter_var($requete['page'] ?? null, FILTER_VALIDATE_INT);
        $tri = trim((string) ($requete['tri'] ?? ''));
        if ($tri !== '' && !in_array($tri, $this->repository->trisAutorises(), true)) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }
        $statut = (string) ($requete['statut'] ?? 'actifs');
        $texte = static function (string $cle) use ($requete): ?string {
            $valeur = mb_strtoupper(trim((string) ($requete[$cle] ?? '')));

            return $valeur !== '' ? $valeur : null;
        };

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'role' => $texte('role'),
            'table' => $texte('table'),
        ];
    }

    /**
     * Valeur d'une liste fermée, donnée par son code ou son libellé.
     *
     * @param array<string, string> $choix   code → libellé
     * @param array<string, string> $erreurs
     */
    private function choix(mixed $valeur, array $choix, string $champ, string $message, array &$erreurs): string
    {
        $saisie = $this->cle($valeur);
        foreach ($choix as $code => $libelle) {
            if ($saisie !== '' && ($saisie === $this->cle($code) || $saisie === $this->cle($libelle))) {
                return (string) $code;
            }
        }
        $erreurs[$champ] = $message;

        return '';
    }

    private function booleen(mixed $valeur): bool
    {
        return is_bool($valeur) ? $valeur : in_array($this->cle($valeur), ['1', 'OUI', 'O', 'TRUE', 'VRAI', 'ACTIF', 'ACTIVE', 'YES', 'X'], true);
    }

    /** Code Oracle d'une nature, sans zéro de tête (« 081 » → 81). */
    private function codeNature(mixed $valeur): string
    {
        $texte = trim((string) ($valeur ?? ''));

        return $texte === '' ? '' : (ltrim($texte, '0') ?: '0');
    }

    /** Majuscules sans accents, « _ » à la place des espaces et tirets (comparaison de codes et de libellés). */
    private function cle(mixed $valeur): string
    {
        $texte = strtr(mb_strtoupper(trim((string) ($valeur ?? ''))), [
            'À' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ç' => 'C',
        ]);

        return (string) preg_replace('/[\s\-]+/', '_', $texte);
    }

    /** Premier mot d'une cellule (« 400 · REMBOURSEMENTS COURANTS » → 400). */
    private function premierMot(mixed $valeur): string
    {
        $mots = preg_split('/[\s·—–]+/u', trim((string) ($valeur ?? '')));

        return trim((string) ($mots[0] ?? ''));
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /**
     * @param callable(): ?string $lire
     */
    private function lireLibelle(string $cle, callable $lire): string
    {
        $valeur = $this->oracleCache->obtenir('sof.ora.libelle.'.$cle, static function () use ($lire): array {
            try {
                return ['libelle' => (string) ($lire() ?? '')];
            } catch (\Throwable $e) {
                throw new LectureOracleException('Lecture du libellé Oracle impossible : '.$e->getMessage());
            }
        });

        return (string) $valeur['libelle'];
    }

    private function exigerRessource(string $ressource): void
    {
        if ($ressource !== 'comptes') {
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

    /**
     * @param array<string, mixed>|null $avant
     * @param array<string, mixed>|null $apres
     */
    private function journaliser(string $action, string $objet, string $cle, ?array $avant, ?array $apres): void
    {
        $utilisateur = $this->security->getUser();
        $this->journalAuditService->enregistrer(
            $action,
            'referentiel_tva_'.$objet,
            $cle,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
    }
}
