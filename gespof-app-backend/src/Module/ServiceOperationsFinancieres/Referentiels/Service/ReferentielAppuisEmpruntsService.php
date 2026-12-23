<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Audit\JournalAuditService;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\BailleurAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\SourceExtraction;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\AppuisEmpruntsCorrespondance;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAppuisEmpruntsRepository as Repository;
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
 * Référentiel « Appuis, avances et emprunts » : les lignes (source du montant de chaque ligne SROT du
 * bloc Emprunts) et les bailleurs des appuis budgétaires. Toute écriture est journalisée.
 *
 * Une ligne se désigne par son identifiant, un bailleur par son code (qui ne se modifie pas). Un
 * élément déjà cité par la chaîne du mois ne se supprime pas (409) : on le désactive.
 */
final class ReferentielAppuisEmpruntsService
{
    public const PAR_PAGE_AUTORISES = [10, 25, 50, 100];
    public const PAR_PAGE_DEFAUT = 25;

    private const RESSOURCES = ['lignes', 'bailleurs'];
    private const STATUTS = ['actifs', 'inactifs', 'tous'];

    public function __construct(
        private readonly Repository $repository,
        private readonly EntityManagerInterface $em,
        private readonly JournalAuditService $journalAuditService,
        private readonly Security $security,
        private readonly ExtractionRegistry $extractions,
    ) {
    }

    // ------------------------------------------------------------------
    // Lecture
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed> $requete paramètres de la liste (q, page, par_page, tri, ordre, statut)
     *
     * @return array{items: list<array<string, mixed>>, total: int, page: int, par_page: int, pages: int}
     */
    public function lister(string $ressource, array $requete): array
    {
        $this->exigerRessource($ressource);
        $criteres = $this->criteres($ressource, $requete);
        $resultat = $this->repository->paginer($ressource, $criteres);
        $parPage = (int) $criteres['par_page'];

        return $resultat + ['par_page' => $parPage, 'pages' => max(1, (int) ceil($resultat['total'] / $parPage))];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(string $ressource, string $cle): array
    {
        $this->exigerRessource($ressource);

        return $this->repository->trouver($ressource, $cle)
            ?? throw new DonneesInvalidesException($ressource === 'lignes' ? 'Cette ligne est introuvable.' : 'Ce bailleur est introuvable.');
    }

    /**
     * Listes des formulaires et des filtres.
     *
     * @return array<string, mixed>
     */
    public function options(): array
    {
        return $this->repository->options() + ['imports' => array_values($this->imports())];
    }

    /**
     * Ancienne correspondance en dur (CodeM → code SROT) comparée au référentiel : sert seulement à
     * vérifier la migration.
     *
     * @return array{lignes: list<array<string, mixed>>, identiques: int, differences: int}
     */
    public function ancienneCorrespondance(): array
    {
        $parCodeM = [];
        $parRemboursement = [];
        foreach ($this->repository->toutesLesLignes() as $l) {
            if ($l['code_m'] !== null) {
                $parCodeM[$l['code_m']['code']] = $l;
            }
            if ($l['code_m_remboursement'] !== null) {
                $parRemboursement[$l['code_m_remboursement']['code']] = $l;
            }
        }
        $lignes = [];
        $identiques = 0;
        foreach (AppuisEmpruntsCorrespondance::lignes() as $ancienne) {
            $remboursement = $ancienne['sens'] === 'depense';
            $ligne = $remboursement ? ($parRemboursement[$ancienne['code_m']] ?? null) : ($parCodeM[$ancienne['code_m']] ?? null);
            $codeSrot = $ligne !== null && !$remboursement ? ($ligne['ligne_srot']['code'] ?? null) : null;
            $constat = match (true) {
                $ligne === null => 'Absente du référentiel',
                $remboursement => 'Remboursement montré pour information',
                $codeSrot !== $ancienne['code_srot'] => sprintf('Ligne SROT différente : %s', $codeSrot ?? 'aucune'),
                default => 'Identique',
            };
            $identique = $ligne !== null && ($remboursement || $codeSrot === $ancienne['code_srot']);
            $identiques += $identique ? 1 : 0;
            $lignes[] = [
                'code_m' => $ancienne['code_m'],
                'libelle' => $ancienne['libelle'],
                'code_srot' => $ancienne['code_srot'],
                'nature' => match ($ancienne['sens']) {
                    'recette' => 'Ressource',
                    'depense' => 'Remboursement (dépense)',
                    default => 'Information',
                },
                'ligne_referentiel' => $ligne === null ? null : ['id' => $ligne['id'], 'libelle_agent' => $ligne['libelle_agent'], 'actif' => $ligne['actif']],
                'identique' => $identique,
                'constat' => $constat,
            ];
        }

        return ['lignes' => $lignes, 'identiques' => $identiques, 'differences' => count($lignes) - $identiques];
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
        $cle = $ressource === 'lignes' ? $this->enregistrerLigne(null, $donnees) : $this->enregistrerBailleur(null, $donnees);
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
        $ressource === 'lignes' ? $this->enregistrerLigne($cle, $donnees) : $this->enregistrerBailleur($cle, $donnees);
        $apres = $this->detail($ressource, $cle);
        $this->journaliser('MODIFIER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    /**
     * Supprime un élément jamais cité par la chaîne du mois. Sinon : refus (409) avec le motif,
     * l'écran propose alors de désactiver.
     *
     * @return array{supprime: true}
     */
    public function supprimer(string $ressource, string $cle): array
    {
        $avant = $this->detail($ressource, $cle);
        $entite = $this->entite($ressource, $cle);
        $utilisations = $this->repository->nbUtilisations($ressource, (int) $entite->getId());
        if ($utilisations > 0) {
            throw new ConflitMetierException(sprintf(
                '%s a déjà servi (%d opération%s ou confirmation%3$s) : désactivez-%s.',
                $ressource === 'lignes' ? 'Cette ligne' : 'Ce bailleur',
                $utilisations,
                $utilisations > 1 ? 's' : '',
                $ressource === 'lignes' ? 'la' : 'le',
            ));
        }
        $this->em->remove($entite);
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
     * Excel de la liste filtrée (toutes les pages).
     *
     * @param array<string, mixed> $requete
     *
     * @return array{nom: string, contenu: string}
     */
    public function exporter(string $ressource, array $requete): array
    {
        $this->exigerRessource($ressource);
        $items = $this->repository->paginer($ressource, ['par_page' => null, 'page' => 1] + $this->criteres($ressource, $requete))['items'];
        $statut = static fn (array $i): string => $i['actif'] ? 'Actif' : 'Inactif';
        $codeM = static fn (?array $c): string => $c === null ? '' : $c['code'];
        if ($ressource === 'lignes') {
            $titre = 'Lignes';
            $entetes = ['Ligne SROT', 'Code SROT', 'Libellé agent', 'Alimentation', 'Ligne de calcul', 'Remboursement', 'Détail par bailleur', 'Service', 'Import', 'Ordre', 'Statut'];
            $lignes = array_map(static fn (array $i): array => [
                $i['ligne_srot'] !== null ? (string) $i['ligne_srot']['ligne_rd'] : 'Aucune',
                $i['ligne_srot']['code'] ?? '',
                $i['libelle_agent'],
                $i['alimentation']['libelle'],
                $codeM($i['code_m']),
                $codeM($i['code_m_remboursement']),
                $i['detail_bailleur'] ? 'Oui' : 'Non',
                $i['service'],
                (string) ($i['preset_import'] ?? ''),
                (string) $i['ordre'],
                $statut($i),
            ], $items);
        } else {
            $titre = 'Bailleurs';
            $entetes = ['Code', 'Libellé', 'Ligne Imputations', 'Ordre', 'Statut'];
            $lignes = array_map(static fn (array $i): array => [
                $i['code'],
                $i['libelle'],
                $i['ligne_imputations'] !== null ? (string) $i['ligne_imputations']['ligne'] : '',
                (string) $i['ordre'],
                $statut($i),
            ], $items);
        }

        return [
            'nom' => sprintf('appuis-avances-emprunts-%s-%s.xlsx', $ressource, (new \DateTimeImmutable())->format('Ymd')),
            'contenu' => self::classeur($titre, [$entetes, ...$lignes]),
        ];
    }

    // ------------------------------------------------------------------
    // Écriture
    // ------------------------------------------------------------------

    /**
     * Valide puis écrit une ligne. Renvoie son identifiant.
     *
     * @param array<string, mixed> $d
     */
    private function enregistrerLigne(?string $cle, array $d): string
    {
        $entite = $cle !== null ? $this->ligne($cle) : null;
        $erreurs = [];

        [$ligneRd, $codeSrot] = [$entite?->getLigneRd(), $entite?->getCodeSrot()];
        if ($entite === null || array_key_exists('ligne_srot', $d)) {
            [$ligneRd, $codeSrot] = $this->ligneSrot($d['ligne_srot'] ?? '', $erreurs);
        }

        $libelle = $entite?->getLibelleAgent() ?? '';
        if ($entite === null || array_key_exists('libelle_agent', $d)) {
            $libelle = trim((string) ($d['libelle_agent'] ?? ''));
            if ($libelle === '') {
                $erreurs['libelle_agent'] = 'Le libellé agent est obligatoire.';
            } elseif (mb_strlen($libelle) > 120) {
                $erreurs['libelle_agent'] = 'Ce texte ne doit pas dépasser 120 caractères.';
            }
        }

        $alimentation = $entite?->getAlimentation() ?? '';
        if ($entite === null || array_key_exists('alimentation', $d)) {
            $alimentation = $this->choix($d['alimentation'] ?? '', LigneAppuiEmprunt::ALIMENTATIONS);
            if ($alimentation === '') {
                $erreurs['alimentation'] = 'Choisissez l’alimentation : calculée ou saisie d’opérations.';
            }
        }
        $calculee = $alimentation === LigneAppuiEmprunt::CALCULEE;

        $codes = Repository::lignesCodeM();
        $codeM = array_key_exists('code_m', $d) ? $this->codeM($d['code_m']) : $entite?->getCodeM();
        if ($codeM !== null && !isset($codes[$codeM])) {
            $erreurs['code_m'] = 'Choisissez une ligne CodeM du modèle Imputations.';
        } elseif ($calculee && $codeM === null) {
            $erreurs['code_m'] = 'Une ligne calculée a besoin de sa ligne de calcul (CodeM des dépenses manuelles).';
        } elseif ($calculee && $codes[$codeM]['role'] !== 'CALCULEE') {
            $erreurs['code_m'] = sprintf('La ligne %d (%s) est saisie, pas calculée : choisissez une ligne calculée.', $codes[$codeM]['ligne'], $codeM);
        }

        $remboursement = array_key_exists('code_m_remboursement', $d) ? $this->codeM($d['code_m_remboursement']) : $entite?->getCodeMRemboursement();
        if ($remboursement !== null && !isset($codes[$remboursement])) {
            $erreurs['code_m_remboursement'] = 'Choisissez une ligne CodeM du modèle Imputations.';
        }

        $detailBailleur = array_key_exists('detail_bailleur', $d) ? $this->booleen($d['detail_bailleur']) : ($entite?->isDetailBailleur() ?? false);
        if ($detailBailleur && $calculee) {
            $erreurs['detail_bailleur'] = 'Le détail par bailleur ne vaut que pour une ligne saisie.';
        }

        $service = $entite?->getService() ?? '';
        if (array_key_exists('service', $d)) {
            $service = trim((string) $d['service']);
            if (mb_strlen($service) > 60) {
                $erreurs['service'] = 'Ce texte ne doit pas dépasser 60 caractères.';
            }
        }

        $preset = $entite?->getPresetImport();
        if (array_key_exists('preset_import', $d)) {
            $preset = trim((string) ($d['preset_import'] ?? ''));
            $preset = $preset === '' ? null : $preset;
            if ($preset !== null && !isset($this->imports()[$preset])) {
                $erreurs['preset_import'] = 'Choisissez un import de fichier de la liste.';
            }
        }

        $ordre = $this->ordre($d, $entite?->getOrdre() ?? 0, $erreurs);
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);
        if ($actif && $ligneRd !== null && !isset($erreurs['ligne_srot']) && $this->repository->nbActivesSurLigneSrot($ligneRd, $entite?->getId()) > 0) {
            $erreurs['ligne_srot'] = sprintf('Une autre ligne active alimente déjà la ligne %d · %s : désactivez-la d’abord.', $ligneRd, $codeSrot);
        }
        $this->leverErreurs($erreurs);

        if ($entite === null) {
            $entite = new LigneAppuiEmprunt($libelle, $alimentation);
            $this->em->persist($entite);
        }
        $entite->setLigneSrot($ligneRd, $codeSrot)->setLibelleAgent($libelle)->setAlimentation($alimentation)
            ->setCodeM($codeM)->setCodeMRemboursement($remboursement)->setDetailBailleur($detailBailleur)
            ->setService($service)->setPresetImport($preset)->setOrdre($ordre)->setActif($actif);
        $this->em->flush();

        return (string) $entite->getId();
    }

    /**
     * Valide puis écrit un bailleur. Renvoie son code.
     *
     * @param array<string, mixed> $d
     */
    private function enregistrerBailleur(?string $cle, array $d): string
    {
        $entite = $cle !== null ? $this->bailleur($cle) : null;
        $erreurs = [];

        $code = $entite?->getCode() ?? '';
        if ($entite === null || array_key_exists('code', $d)) {
            $code = mb_strtoupper(trim((string) ($d['code'] ?? '')));
            if ($code === '') {
                $erreurs['code'] = 'Le code est obligatoire.';
            } elseif (preg_match('/^[A-Z0-9][A-Z0-9_\-]{0,19}$/', $code) !== 1) {
                $erreurs['code'] = 'Le code s’écrit en lettres et chiffres, 20 caractères au plus (ex. BAD).';
            } elseif ($entite !== null && $code !== $entite->getCode()) {
                $erreurs['code'] = 'Le code ne se modifie pas : créez un nouveau bailleur et désactivez celui-ci.';
            } elseif ($entite === null && $this->repository->trouver('bailleurs', $code) !== null) {
                $erreurs['code'] = 'Ce code existe déjà.';
            }
        }

        $libelle = $entite?->getLibelle() ?? '';
        if ($entite === null || array_key_exists('libelle', $d)) {
            $libelle = trim((string) ($d['libelle'] ?? ''));
            if ($libelle === '') {
                $erreurs['libelle'] = 'Le libellé est obligatoire.';
            } elseif (mb_strlen($libelle) > 120) {
                $erreurs['libelle'] = 'Ce texte ne doit pas dépasser 120 caractères.';
            }
        }

        $ligne = $entite?->getLigneImputations();
        if (array_key_exists('ligne_imputations', $d)) {
            $saisie = $this->premierNombre($d['ligne_imputations']);
            $ligne = $saisie;
            if ($saisie !== null && !isset(Repository::lignesSaisies()[$saisie])) {
                $erreurs['ligne_imputations'] = 'Choisissez une ligne saisie du modèle Imputations (ex. 70 · BAD).';
            }
        }

        $ordre = $this->ordre($d, $entite?->getOrdre() ?? 0, $erreurs);
        $actif = array_key_exists('actif', $d) ? $this->booleen($d['actif']) : ($entite?->isActif() ?? true);
        $this->leverErreurs($erreurs);

        if ($entite === null) {
            $entite = new BailleurAppuiEmprunt($code, $libelle);
            $this->em->persist($entite);
        }
        $entite->setLibelle($libelle)->setLigneImputations($ligne)->setOrdre($ordre)->setActif($actif);
        $this->em->flush();

        return $code;
    }

    /**
     * @return array<string, mixed>
     */
    private function changerStatut(string $ressource, string $cle, bool $actif): array
    {
        $avant = $this->detail($ressource, $cle);
        $entite = $this->entite($ressource, $cle);
        if ($actif && $entite instanceof LigneAppuiEmprunt && $entite->getLigneRd() !== null
            && $this->repository->nbActivesSurLigneSrot($entite->getLigneRd(), $entite->getId()) > 0) {
            throw new ConflitMetierException(sprintf(
                'Une autre ligne active alimente déjà la ligne %d · %s : désactivez-la d’abord.',
                $entite->getLigneRd(),
                $entite->getCodeSrot(),
            ));
        }
        $entite->setActif($actif);
        $this->em->flush();
        $apres = $this->detail($ressource, $cle);
        $this->journaliser($actif ? 'REACTIVER' : 'DESACTIVER', $ressource, $cle, $avant, $apres);

        return $apres;
    }

    private function entite(string $ressource, string $cle): LigneAppuiEmprunt|BailleurAppuiEmprunt
    {
        return $ressource === 'lignes' ? $this->ligne($cle) : $this->bailleur($cle);
    }

    private function ligne(string $cle): LigneAppuiEmprunt
    {
        $id = filter_var($cle, FILTER_VALIDATE_INT);

        return (is_int($id) ? $this->em->find(LigneAppuiEmprunt::class, $id) : null)
            ?? throw new DonneesInvalidesException('Cette ligne est introuvable.');
    }

    private function bailleur(string $code): BailleurAppuiEmprunt
    {
        return $this->em->getRepository(BailleurAppuiEmprunt::class)->findOneBy(['code' => $code])
            ?? throw new DonneesInvalidesException('Ce bailleur est introuvable.');
    }

    // ------------------------------------------------------------------
    // Champs
    // ------------------------------------------------------------------

    /**
     * Ligne SROT donnée par son numéro, son code ou « 83 · AUU » ; vide ou « Aucune » : information.
     *
     * @param array<string, string> $erreurs
     *
     * @return array{0: ?int, 1: ?string}
     */
    private function ligneSrot(mixed $valeur, array &$erreurs): array
    {
        $saisie = trim((string) ($valeur ?? ''));
        if ($saisie === '' || $this->cle($saisie) === 'AUCUNE') {
            return [null, null];
        }
        $lignes = Repository::lignesSrot();
        $numero = $this->premierNombre($saisie);
        foreach ($lignes as $l) {
            if ($l['ligne_rd'] === $numero || $this->cle($l['code']) === $this->cle($this->premierMot($saisie))) {
                return [$l['ligne_rd'], $l['code']];
            }
        }
        $erreurs['ligne_srot'] = sprintf(
            'Choisissez une ligne du bloc Emprunts de la Nomenclature SROT (%s), ou « Aucune ».',
            implode(', ', array_map(static fn (array $l): string => $l['ligne_rd'].' · '.$l['code'], $lignes)),
        );

        return [null, null];
    }

    private function codeM(mixed $valeur): ?string
    {
        $code = mb_strtoupper($this->premierMot($valeur));

        return $code === '' ? null : $code;
    }

    /**
     * @param array<string, mixed>  $d
     * @param array<string, string> $erreurs
     */
    private function ordre(array $d, int $actuel, array &$erreurs): int
    {
        if (!array_key_exists('ordre', $d) || trim((string) $d['ordre']) === '') {
            return $actuel;
        }
        $lu = filter_var(trim((string) $d['ordre']), FILTER_VALIDATE_INT);
        if (!is_int($lu) || $lu < 0) {
            $erreurs['ordre'] = 'L’ordre est un nombre entier positif.';

            return $actuel;
        }

        return $lu;
    }

    /**
     * Imports de fichier (dépôt Excel) que l'on peut rattacher à une ligne.
     *
     * @return array<string, array{code: string, libelle: string, page: ?string}>
     */
    private function imports(): array
    {
        $out = [];
        foreach ($this->extractions->toutes() as $def) {
            if ($def->source === SourceExtraction::FICHIER && $def->pageDepot !== null) {
                $out[$def->code] = ['code' => $def->code, 'libelle' => $def->libelle, 'page' => $def->pageDepot];
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $requete
     *
     * @return array<string, mixed>
     */
    private function criteres(string $ressource, array $requete): array
    {
        $parPage = filter_var($requete['par_page'] ?? null, FILTER_VALIDATE_INT);
        $page = filter_var($requete['page'] ?? null, FILTER_VALIDATE_INT);
        $tri = trim((string) ($requete['tri'] ?? ''));
        if ($tri !== '' && !in_array($tri, $this->repository->trisAutorises($ressource), true)) {
            throw new DonneesInvalidesException(sprintf('Tri impossible sur « %s ».', $tri));
        }
        $statut = (string) ($requete['statut'] ?? 'tous');

        return [
            'q' => mb_substr(trim((string) ($requete['q'] ?? '')), 0, 100),
            'page' => is_int($page) && $page > 0 ? $page : 1,
            'par_page' => in_array($parPage, self::PAR_PAGE_AUTORISES, true) ? $parPage : self::PAR_PAGE_DEFAUT,
            'tri' => $tri !== '' ? $tri : null,
            'ordre' => ($requete['ordre'] ?? 'asc') === 'desc' ? 'desc' : 'asc',
            'statut' => in_array($statut, self::STATUTS, true) ? $statut : 'tous',
        ];
    }

    /**
     * Valeur d'une liste fermée, donnée par son code ou son libellé ; vide si elle n'y est pas.
     *
     * @param array<string, string> $choix code → libellé
     */
    private function choix(mixed $valeur, array $choix): string
    {
        $saisie = $this->cle($valeur);
        foreach ($choix as $code => $libelle) {
            if ($saisie !== '' && ($saisie === $this->cle($code) || $saisie === $this->cle($libelle) || str_starts_with($this->cle($libelle), $saisie.'_'))) {
                return (string) $code;
            }
        }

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
            'À' => 'A', 'Â' => 'A', 'É' => 'E', 'È' => 'E', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U', 'Ç' => 'C', '’' => '_', '\'' => '_',
        ]);

        return (string) preg_replace('/[\s\-]+/', '_', $texte);
    }

    /** Premier mot d'une cellule (« AAE4 · EMISSION O.T.A » → AAE4). */
    private function premierMot(mixed $valeur): string
    {
        $mots = preg_split('/[\s·—–]+/u', trim((string) ($valeur ?? '')));

        return trim((string) ($mots[0] ?? ''));
    }

    /** Nombre en tête d'une cellule (« 83 · AUU » → 83), sinon null. */
    private function premierNombre(mixed $valeur): ?int
    {
        return preg_match('/^\s*(\d+)/', (string) ($valeur ?? ''), $m) === 1 ? (int) $m[1] : null;
    }

    private function exigerRessource(string $ressource): void
    {
        if (!in_array($ressource, self::RESSOURCES, true)) {
            throw new DonneesInvalidesException('Liste inconnue.');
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

    /**
     * @param list<list<string>> $lignes en-têtes puis lignes
     */
    private static function classeur(string $titre, array $lignes): string
    {
        $classeur = new Spreadsheet();
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle($titre);
        foreach ($lignes as $i => $ligne) {
            foreach ($ligne as $j => $valeur) {
                $feuille->setCellValueExplicit(Coordinate::stringFromColumnIndex($j + 1).($i + 1), (string) $valeur, DataType::TYPE_STRING);
            }
        }
        $derniere = Coordinate::stringFromColumnIndex(count($lignes[0]));
        $style = $feuille->getStyle('A1:'.$derniere.'1');
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1E6650');
        for ($j = 1; $j <= count($lignes[0]); ++$j) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($j))->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        $temporaire = tempnam(sys_get_temp_dir(), 'sof_ref_appuis_');
        if ($temporaire === false) {
            throw new \RuntimeException('Impossible de créer le fichier Excel.');
        }
        (new Xlsx($classeur))->save($temporaire);
        $contenu = (string) file_get_contents($temporaire);
        @unlink($temporaire);

        return $contenu;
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
            'referentiel_appuis_emprunts_'.$ressource,
            $cle,
            $utilisateur instanceof Utilisateur ? $utilisateur : null,
            $avant,
            $apres,
        );
    }
}
