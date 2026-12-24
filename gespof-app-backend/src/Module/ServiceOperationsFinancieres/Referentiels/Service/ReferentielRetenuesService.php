<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteRetenue;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreRetenue;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\SourceMouvementsRetenues;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielRetenuesRepository;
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
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Référentiel des retenues pension et CNAMGS : les comptes et la ligne SROT de chacun, et les
 * paramètres de la chaîne du mois. Toute écriture est journalisée.
 *
 * Le compte identifie une ligne et ne se modifie pas. Un compte que la chaîne a déjà lu ne se
 * supprime pas (409) : on le désactive. « Actif » vaut pour toutes les périodes.
 */
final class ReferentielRetenuesService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const STATUTS = ['actifs', 'inactifs', 'tous'];
    private const MAX_LIGNES_IMPORT = 500;

    /** En-têtes acceptés (normalisés : minuscules, sans accents, « _ ») → champ. */
    private const COLONNES_IMPORT = [
        'compte' => 'compte',
        'libelle_de_ligne' => 'libelle_ligne', 'libelle_ligne' => 'libelle_ligne',
        'libelle_oracle' => 'libelle', 'libelle' => 'libelle',
        'ligne_srot' => 'ligne_srot', 'ligne' => 'ligne_srot', 'code_srot' => 'ligne_srot',
        'ordre' => 'ordre', 'statut' => 'actif', 'actif' => 'actif',
    ];

    public function __construct(
        private readonly ReferentielRetenuesRepository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly ScriptPoolSof $scriptPoolSof,
        private readonly SofOracleLignesCache $oracleCache,
        /** @var iterable<SourceMouvementsRetenues> */
        #[AutowireIterator(SourceMouvementsRetenues::TAG)]
        private readonly iterable $sources,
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

        return $this->repository->trouver($cle)
            ?? throw new DonneesInvalidesException('Ce compte est introuvable (il a peut-être été supprimé).');
    }

    /**
     * Listes des formulaires et des filtres.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        $options = $this->repository->options();
        $options['sources'] = array_map(
            fn (array $s): array => $s + ['disponible' => $this->sourceDisponible($s['code'])],
            $options['sources'],
        );

        return $options;
    }

    /**
     * @return array<string, string>
     */
    public function parametres(): array
    {
        $p = $this->repository->parametres();

        return [
            ParametreRetenue::SOURCE => $p[ParametreRetenue::SOURCE] ?? ParametreRetenue::FICHE,
            ParametreRetenue::MONTANT => $p[ParametreRetenue::MONTANT] ?? ParametreRetenue::CREDITS,
        ];
    }

    /**
     * Libellé Oracle du compte (GTR.VBAL), pour préremplir la saisie.
     *
     * @param array<string, mixed> $requete compte
     *
     * @return array{libelle: string}
     */
    public function libelleOracle(array $requete): array
    {
        $compte = trim((string) ($requete['compte'] ?? ''));
        if (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1) {
            throw new DonneesInvalidesException('Saisissez d’abord le compte au format 9999-999.');
        }
        $valeur = $this->oracleCache->obtenir('sof.ora.libelle.compte.'.$compte, function () use ($compte): array {
            try {
                return ['libelle' => (string) ($this->scriptPoolSof->libelleCompte($compte) ?? '')];
            } catch (\Throwable $e) {
                throw new LectureOracleException('Lecture du libellé Oracle impossible : '.$e->getMessage());
            }
        });
        $libelle = trim((string) $valeur['libelle']);
        if ($libelle === '') {
            throw new DonneesInvalidesException('Oracle n’a pas de libellé pour ce compte.');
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
        $cle = $this->enregistrer(null, $donnees, false);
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
        $this->enregistrer($cle, $donnees, false);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('MODIFIER', 'comptes', $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Supprime un compte jamais lu par la chaîne. Sinon : refus (409) avec le motif, l'écran propose
     * alors de désactiver.
     *
     * @return array{supprime: true}
     */
    public function supprimer(string $ressource, string $cle): array
    {
        $avant = $this->detail($ressource, $cle);
        $utilisations = $this->repository->nbUtilisations($cle);
        if ($utilisations > 0) {
            throw new ConflitMetierException(sprintf(
                'Ce compte a déjà servi (%d mouvement%s ou ajustement%2$s) : désactivez-le.',
                $utilisations,
                $utilisations > 1 ? 's' : '',
            ));
        }
        $this->em->remove($this->entite($cle));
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
        if (array_key_exists(ParametreRetenue::SOURCE, $d)) {
            $valeurs[ParametreRetenue::SOURCE] = $this->choix($d[ParametreRetenue::SOURCE], ParametreRetenue::SOURCES, ParametreRetenue::SOURCE, 'Choisissez la source des montants.', $erreurs);
            if ($valeurs[ParametreRetenue::SOURCE] !== '' && !$this->sourceDisponible($valeurs[ParametreRetenue::SOURCE])) {
                $erreurs[ParametreRetenue::SOURCE] = $valeurs[ParametreRetenue::SOURCE] === ParametreRetenue::ORACLE
                    ? 'Source Oracle pas encore disponible.'
                    : 'Cette source n’est pas encore disponible.';
            }
        }
        if (array_key_exists(ParametreRetenue::MONTANT, $d)) {
            $valeurs[ParametreRetenue::MONTANT] = $this->choix($d[ParametreRetenue::MONTANT], ParametreRetenue::MONTANTS, ParametreRetenue::MONTANT, 'Choisissez le montant retenu.', $erreurs);
        }
        $this->leverErreurs($erreurs);

        foreach ($valeurs as $cle => $valeur) {
            $parametre = $this->em->find(ParametreRetenue::class, $cle);
            if ($parametre instanceof ParametreRetenue) {
                $parametre->setValeur($valeur);
            } else {
                $this->em->persist(new ParametreRetenue($cle, $valeur));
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
            $i['libelle_ligne'],
            $i['libelle'],
            $i['ligne_srot']['code'],
            (string) $i['ordre'],
            $i['actif'] ? 'Actif' : 'Inactif',
        ], $this->repository->paginer($criteres)['items']);

        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Comptes');
        foreach ([['Compte', 'Libellé de ligne', 'Libellé Oracle', 'Ligne SROT', 'Ordre', 'Statut'], ...$lignes] as $i => $ligne) {
            foreach ($ligne as $j => $valeur) {
                $feuille->setCellValueExplicit(Coordinate::stringFromColumnIndex($j + 1).($i + 1), (string) $valeur, DataType::TYPE_STRING);
            }
        }
        $style = $feuille->getStyle('A1:F1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E6650');
        foreach (range('A', 'F') as $colonne) {
            $feuille->getColumnDimension($colonne)->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_retenues_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return [
            'nom' => sprintf('retenues-pension-cnamgs-comptes-%s.xlsx', (new \DateTimeImmutable())->format('Ymd')),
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
            $existant = $this->compteExistant($donnees);
            $motif = null;
            try {
                $this->enregistrer($existant, $donnees, true);
                $action = $existant === null ? 'creer' : 'modifier';
                ++$resultat[$existant === null ? 'crees' : 'modifies'];
            } catch (DonneesInvalidesException|ConflitMetierException $e) {
                $action = 'erreur';
                $motif = $this->motif($e);
                ++$resultat['ignores'];
            }
            // Clés = en-têtes du fichier, affichés tels quels dans l'aperçu.
            $resultat['apercu'][] = [
                'action' => $action,
                'Compte' => (string) ($donnees['compte'] ?? ''),
                'Libellé de ligne' => (string) ($donnees['libelle_ligne'] ?? ''),
                'Ligne SROT' => (string) ($donnees['ligne_srot'] ?? ''),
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
            $existant = $this->compteExistant($donnees);
            try {
                $avant = $existant !== null ? $this->repository->trouver($existant) : null;
                $cle = $this->enregistrer($existant, $donnees, false);
                $this->journaliser('IMPORTER', 'comptes', $cle, $avant, $this->repository->trouver($cle));
                ++$resultat[$existant === null ? 'crees' : 'modifies'];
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
     * Valide puis, hors simulation, écrit. Renvoie le compte.
     *
     * @param array<string, mixed> $d
     */
    private function enregistrer(?string $cle, array $d, bool $simuler): string
    {
        $entite = $cle !== null ? $this->entite($cle) : null;
        $erreurs = [];

        $compte = $entite?->getCompte() ?? '';
        if ($entite === null || array_key_exists('compte', $d)) {
            $compte = trim((string) ($d['compte'] ?? ''));
            if ($compte === '') {
                $erreurs['compte'] = 'Le compte est obligatoire.';
            } elseif (preg_match('/^\d{4}-\d{1,3}$/', $compte) !== 1) {
                $erreurs['compte'] = 'Le compte s’écrit 9999-9, 9999-99 ou 9999-999 (ex. 4311-1).';
            } elseif ($entite !== null && $compte !== $entite->getCompte()) {
                $erreurs['compte'] = 'Le compte ne se modifie pas : créez une nouvelle ligne et désactivez celle-ci.';
            } elseif ($entite === null && $this->repository->trouver($compte) !== null) {
                $erreurs['compte'] = 'Ce compte existe déjà.';
            }
        }

        $libelleLigne = $entite?->getLibelleLigne() ?? '';
        if ($entite === null || array_key_exists('libelle_ligne', $d)) {
            $libelleLigne = trim((string) ($d['libelle_ligne'] ?? ''));
            if ($libelleLigne === '') {
                $erreurs['libelle_ligne'] = 'Le libellé de ligne est obligatoire.';
            } elseif (mb_strlen($libelleLigne) > 120) {
                $erreurs['libelle_ligne'] = 'Ce texte ne doit pas dépasser 120 caractères.';
            }
        }

        $libelle = $entite?->getLibelle() ?? '';
        if (array_key_exists('libelle', $d)) {
            $libelle = trim((string) $d['libelle']);
            if (mb_strlen($libelle) > 255) {
                $erreurs['libelle'] = 'Ce texte ne doit pas dépasser 255 caractères.';
            }
        }

        $ligneSrot = $entite?->getLigneSrot() ?? '';
        if ($entite === null || array_key_exists('ligne_srot', $d)) {
            $ligneSrot = mb_strtoupper($this->premierMot($d['ligne_srot'] ?? ''));
            if (!array_key_exists($ligneSrot, ReferentielRetenuesRepository::lignesSrot())) {
                $erreurs['ligne_srot'] = sprintf(
                    'Choisissez une ligne de la Nomenclature SROT alimentée par les retenues : %s.',
                    implode(', ', array_keys(ReferentielRetenuesRepository::lignesSrot())),
                );
            }
        }

        $ordre = $entite?->getOrdre() ?? 0;
        if (array_key_exists('ordre', $d) && trim((string) $d['ordre']) !== '') {
            $lu = filter_var(trim((string) $d['ordre']), FILTER_VALIDATE_INT);
            if (!is_int($lu) || $lu < 0) {
                $erreurs['ordre'] = 'L’ordre est un nombre entier positif.';
            } else {
                $ordre = $lu;
            }
        }
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);
        $this->leverErreurs($erreurs);
        if ($simuler) {
            return $compte;
        }

        if ($entite === null) {
            $entite = new CompteRetenue($compte, $libelleLigne, $ligneSrot);
            $this->em->persist($entite);
        }
        $entite->setLibelleLigne($libelleLigne)->setLibelle($libelle)->setLigneSrot($ligneSrot)->setOrdre($ordre)->setActif($actif);
        $this->em->flush();

        return $compte;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $this->entite($cle)->setActif($actif);
        $this->em->flush();
        $apres = $this->detail($ressource, $cle);
        $this->journaliser($actif ? 'REACTIVER' : 'DESACTIVER', 'comptes', $cle, $avant, $apres);

        return $apres;
    }

    private function entite(string $compte): CompteRetenue
    {
        return $this->em->getRepository(CompteRetenue::class)->findOneBy(['compte' => $compte])
            ?? throw new DonneesInvalidesException('Ce compte est introuvable.');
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
    private function compteExistant(array $donnees): ?string
    {
        $compte = trim((string) ($donnees['compte'] ?? ''));

        return $compte !== '' && $this->repository->trouver($compte) !== null ? $compte : null;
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
        $ligne = mb_strtoupper(trim((string) ($requete['ligne_srot'] ?? '')));

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'actifs',
            'ligne_srot' => $ligne !== '' ? $ligne : null,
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

    /** Majuscules sans accents, « _ » à la place des espaces et tirets (comparaison de codes et de libellés). */
    private function cle(mixed $valeur): string
    {
        $texte = strtr(mb_strtoupper(trim((string) ($valeur ?? ''))), [
            'À' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ç' => 'C',
        ]);

        return (string) preg_replace('/[\s\-]+/', '_', $texte);
    }

    /** Premier mot d'une cellule (« 410 · PENSIONS » → 410). */
    private function premierMot(mixed $valeur): string
    {
        $mots = preg_split('/[\s·—–]+/u', trim((string) ($valeur ?? '')));

        return trim((string) ($mots[0] ?? ''));
    }

    // ------------------------------------------------------------------
    // Outils
    // ------------------------------------------------------------------

    /** La chaîne sait lire cette source (Oracle : requête à écrire, à partir du form de la fiche de compte). */
    private function sourceDisponible(string $code): bool
    {
        foreach ($this->sources as $source) {
            if ($source->code() === $code) {
                return $source->disponible();
            }
        }

        return false;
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
            'referentiel_retenues_'.$objet,
            $cle,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
    }
}
