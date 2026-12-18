<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere;

use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\Exception\TraitementDiffereIntrouvableException;
use App\Module\ServiceOperationsFinancieres\Message\ExecuterTraitementDiffereMessage;
use App\Shared\Entite\Utilisateur;
use App\Shared\Exception\DonneesInvalidesException;
use App\Shared\Repository\UtilisateurRepository;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Exception\ExceptionInterface as ExceptionRoutage;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Exécution différée d'appels d'API SOF longs (lectures et imports Oracle de 2 à 3 minutes).
 *
 * Les endpoints concernés restent inchangés (même URL, même réponse). Au lieu de les appeler
 * directement, le front demande leur exécution différée : le worker Messenger (`sof_long`)
 * rejoue l'appel à l'identique (sous-requête HTTP, même utilisateur, mêmes en-têtes de période),
 * puis le front récupère la réponse JSON telle quelle via GET …/traitements-differes/{id}.
 * Le serveur web n'est donc plus bloqué plusieurs minutes par ces appels.
 *
 * Seules les routes de ROUTES_AUTORISEES peuvent être différées. L'état est conservé dans un
 * pool de cache partagé (système de fichiers) : aucune table, schéma inchangé.
 */
final class TraitementDiffereService
{
    public const EN_ATTENTE = 'EN_ATTENTE';
    public const EN_COURS = 'EN_COURS';
    public const OK = 'OK';
    public const ERREUR = 'ERREUR';

    /**
     * Imports et extractions Oracle synchrones (mesurés jusqu'à 158 s), et deux lectures de
     * page qui relisent Oracle (grille IG douanes 83–234 s, opérations IG pétrole 118–242 s :
     * au-delà des 30 s de max_execution_time et du délai de lecture du front). Le détail E-TAX (sof_recettes_petrolieres_detail_etax)
     * reste en appel direct : consultation par ligne déclenchée au survol, qu'un cycle de
     * suivi (≈ 2,5 s) ralentirait.
     */
    public const ROUTES_AUTORISEES = [
        'sof_dc_rap_tva_importer_oracle',
        'sof_dc_reglements_ordonnances_importer_oracle',
        'sof_dc_reglements_tva_importer_oracle',
        'sof_ig_avances_budget_importer_oracle',
        'sof_ig_credits_delegues_importer_oracle',
        'sof_ig_reglements_tva_importer_oracle',
        'sof_recettes_douanieres_extraction',
        'sof_recettes_douanieres_extraction_lot',
        'sof_recettes_douanieres_extraction_rusid',
        'sof_recettes_petrolieres_1812_201',
        'sof_recettes_petrolieres_etat_par_compte',
        'sof_recettes_petrolieres_op_beac',
        'sof_ig_douanes_grille',
        'sof_ig_op_petrole_lister',
        // Recettes pétrolières › Traitement du mois : extraction IG (≈ 25 000 lignes) et OP BEAC,
        // codage et report SROT.
        'sof_pet_traitement_extraire',
        // Recettes douanières › Traitement du mois : extraction Hors RUSID, RUSID, contrôle et report SROT.
        'sof_dou_traitement_extraire',
        // Recettes fiscales › Traitement du mois : extraction VIDR (≈ 30 000 lignes, 2 à 3 min), calcul et report SROT.
        'sof_fis_traitement_extraire',
        // Remboursements TVA › Traitement du mois : trois lectures Oracle sur l'exercice, calcul et report SROT.
        'sof_tva_traitement_extraire',
        // Couverture des règles de fléchage : fléchage de toutes les lignes de la période.
        'sof_regles_flechage_couverture',
        // « Recalculer » après publication de règles : relecture Oracle de la page.
        'sof_depenses_automatisees_recalculer',
    ];

    /** En-têtes de la requête d'origine rejoués dans le worker (période et plage SOF). */
    private const EN_TETES_REJOUES = ['X-SOF-Periode', 'X-SOF-Date-Debut', 'X-SOF-Date-Fin'];

    /** Conservation de l'état et du résultat (le front le lit dès la fin du traitement). */
    private const DUREE_CONSERVATION_SECONDES = 7200;

    /** Sans prise en charge par un worker au-delà : échec explicite (worker arrêté ou saturé). */
    private const DELAI_ATTENTE_MAX_SECONDES = 90;

    /** Au-delà, le worker a été interrompu (arrêt, mémoire) : échec explicite. */
    private const DUREE_EXECUTION_MAX_SECONDES = 1800;

    private const TAILLE_CORPS_MAX = 1_048_576;

    public function __construct(
        #[Autowire(service: 'sof.traitements_differes.cache')]
        private readonly CacheItemPoolInterface $cache,
        private readonly RouterInterface $router,
        private readonly MessageBusInterface $messageBus,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        #[Autowire(service: 'http_kernel')]
        private readonly HttpKernelInterface $httpKernel,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly UtilisateurRepository $utilisateurRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Met un appel autorisé en file d'attente. Si le même appel (même utilisateur, chemin, corps et
     * période) est déjà en attente ou en cours, renvoie ce traitement au lieu d'en créer un second.
     *
     * @return array<string, mixed>
     */
    public function creer(
        Utilisateur $utilisateur,
        string $methode,
        string $chemin,
        ?string $corps,
        Request $requeteOrigine,
    ): array {
        $methode = strtoupper(trim($methode));
        if (!\in_array($methode, ['GET', 'POST'], true)) {
            throw new DonneesInvalidesException('Méthode non différable (GET ou POST uniquement).');
        }
        if (!str_starts_with($chemin, '/api/v1/sof/') || str_contains($chemin, '://') || \strlen($chemin) > 2000) {
            throw new DonneesInvalidesException('Chemin d\'API SOF invalide.');
        }
        if ($corps !== null && \strlen($corps) > self::TAILLE_CORPS_MAX) {
            throw new DonneesInvalidesException('Corps de requête trop volumineux.');
        }
        $route = $this->routeAutorisee($methode, $chemin);

        $enTetes = [];
        foreach (self::EN_TETES_REJOUES as $nom) {
            $valeur = $requeteOrigine->headers->get($nom);
            if (\is_string($valeur) && $valeur !== '') {
                $enTetes[$nom] = $valeur;
            }
        }

        $empreinte = sha1((string) json_encode([$utilisateur->getId(), $methode, $chemin, $corps, $enTetes]));
        $verrou = $this->verrous->createLock('sof_traitement_differe:'.$empreinte, 30.0);
        $verrou->acquire(true);
        try {
            $index = $this->cache->getItem('traitement_cle_'.$empreinte);
            if ($index->isHit()) {
                $existant = $this->charger((string) $index->get());
                if ($existant !== null && \in_array($existant['etat'], [self::EN_ATTENTE, self::EN_COURS], true)) {
                    return $this->serialiser($existant);
                }
            }

            $traitement = [
                'id' => bin2hex(random_bytes(16)),
                'utilisateur_id' => $utilisateur->getId(),
                'route' => $route,
                'methode' => $methode,
                'chemin' => $chemin,
                'corps' => $corps,
                'en_tetes' => $enTetes,
                'etat' => self::EN_ATTENTE,
                'message' => 'En file d’attente (worker Messenger)…',
                'cree_le' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
                'debut_le' => null,
                'fin_le' => null,
                'statut_http' => null,
                'reponse' => null,
            ];
            $this->enregistrer($traitement);
            $index->set($traitement['id']);
            $index->expiresAfter(self::DUREE_CONSERVATION_SECONDES);
            $this->cache->save($index);

            $this->messageBus->dispatch(new ExecuterTraitementDiffereMessage($traitement['id']));

            return $this->serialiser($traitement);
        } finally {
            $verrou->release();
        }
    }

    /**
     * État d'un traitement de l'utilisateur ; contient la réponse d'origine une fois terminé.
     *
     * @return array<string, mixed>
     */
    public function statut(string $id, Utilisateur $utilisateur): array
    {
        $traitement = $this->charger($id);
        if ($traitement === null || $traitement['utilisateur_id'] !== $utilisateur->getId()) {
            throw new TraitementDiffereIntrouvableException('Traitement introuvable ou expiré.');
        }

        $maintenant = time();
        if ($traitement['etat'] === self::EN_ATTENTE
            && $maintenant - strtotime($traitement['cree_le']) > self::DELAI_ATTENTE_MAX_SECONDES
        ) {
            $traitement = $this->terminer($traitement, self::ERREUR, null, null, sprintf(
                'Traitement non démarré après %d s : aucun worker Messenger disponible '
                .'(messenger:consume sof_long arrêté, ou occupé par d\'autres traitements longs). Relancez l\'opération.',
                self::DELAI_ATTENTE_MAX_SECONDES,
            ));
        } elseif ($traitement['etat'] === self::EN_COURS
            && $maintenant - strtotime((string) $traitement['debut_le']) > self::DUREE_EXECUTION_MAX_SECONDES
        ) {
            $traitement = $this->terminer($traitement, self::ERREUR, null, null, 'Traitement interrompu (worker arrêté ou délai dépassé). Relancez l\'opération.');
        }

        return $this->serialiser($traitement);
    }

    /**
     * Exécuté par le worker : rejoue l'appel comme sous-requête HTTP au nom de l'utilisateur.
     * Le pare-feu (JWT) ne s'applique qu'aux requêtes principales ; les attributs #[IsGranted]
     * des contrôleurs sont, eux, vérifiés avec le jeton de l'utilisateur d'origine.
     */
    public function executer(string $id): void
    {
        $traitement = $this->charger($id);
        // Expiré, déjà déclaré en échec, ou message relivré après une interruption : ne pas rejouer.
        if ($traitement === null || $traitement['etat'] !== self::EN_ATTENTE) {
            return;
        }
        $traitement['etat'] = self::EN_COURS;
        $traitement['debut_le'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        $traitement['message'] = 'Traitement en cours…';
        $this->enregistrer($traitement);

        $utilisateur = $this->utilisateurRepository->find($traitement['utilisateur_id']);
        if (!$utilisateur instanceof Utilisateur || !$utilisateur->isActif()) {
            $this->terminer($traitement, self::ERREUR, 403, null, 'Compte utilisateur inactif ou supprimé.');

            return;
        }

        $requete = Request::create($traitement['chemin'], $traitement['methode'], [], [], [], [], $traitement['corps']);
        $requete->headers->set('Accept', 'application/json');
        if ($traitement['corps'] !== null) {
            $requete->headers->set('Content-Type', 'application/json');
        }
        foreach ($traitement['en_tetes'] as $nom => $valeur) {
            $requete->headers->set($nom, $valeur);
        }

        $jetonPrecedent = $this->tokenStorage->getToken();
        $this->tokenStorage->setToken(new UsernamePasswordToken($utilisateur, 'api', $utilisateur->getRoles()));
        try {
            @set_time_limit(0);
            $reponse = $this->httpKernel->handle($requete, HttpKernelInterface::SUB_REQUEST, true);
            $contenu = (string) $reponse->getContent();
            $statut = $reponse->getStatusCode();
            try {
                // Objets décodés en stdClass : {} et [] sont restitués à l'identique.
                $donnees = $contenu === '' ? null : json_decode($contenu, false, 512, \JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $donnees = null;
            }
            $this->terminer(
                $traitement,
                $statut >= 200 && $statut < 300 ? self::OK : self::ERREUR,
                $statut,
                $donnees,
                $statut >= 200 && $statut < 300 ? 'Traitement terminé.' : sprintf('Le traitement a renvoyé une erreur HTTP %d.', $statut),
            );
        } catch (\Throwable $e) {
            $this->logger->error('Traitement différé en échec.', ['id' => $id, 'route' => $traitement['route'], 'exception' => $e]);
            $this->terminer($traitement, self::ERREUR, 500, null, 'Erreur pendant le traitement : '.$e->getMessage());
        } finally {
            $this->tokenStorage->setToken($jetonPrecedent);
            // Les contrôleurs rejoués posent set_time_limit(180/300) : ne pas le laisser au worker.
            @set_time_limit(0);
        }
    }

    private function routeAutorisee(string $methode, string $chemin): string
    {
        $cheminSansRequete = (string) parse_url($chemin, \PHP_URL_PATH);
        $contexteOrigine = $this->router->getContext();
        $contexte = clone $contexteOrigine;
        $contexte->setMethod($methode);
        $contexte->setPathInfo($cheminSansRequete);
        $this->router->setContext($contexte);
        try {
            $parametres = $this->router->match($cheminSansRequete);
        } catch (ExceptionRoutage) {
            $parametres = [];
        } finally {
            $this->router->setContext($contexteOrigine);
        }

        $route = (string) ($parametres['_route'] ?? '');
        if (!\in_array($route, self::ROUTES_AUTORISEES, true)) {
            throw new DonneesInvalidesException('Cet appel ne peut pas être exécuté en différé.');
        }

        return $route;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function charger(string $id): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) {
            return null;
        }
        $item = $this->cache->getItem('traitement_'.$id);

        return $item->isHit() && \is_array($item->get()) ? $item->get() : null;
    }

    /**
     * @param array<string, mixed> $traitement
     */
    private function enregistrer(array $traitement): void
    {
        $item = $this->cache->getItem('traitement_'.$traitement['id']);
        $item->set($traitement);
        $item->expiresAfter(self::DUREE_CONSERVATION_SECONDES);
        $this->cache->save($item);
    }

    /**
     * @param array<string, mixed> $traitement
     *
     * @return array<string, mixed>
     */
    private function terminer(array $traitement, string $etat, ?int $statutHttp, mixed $reponse, string $message): array
    {
        $traitement['etat'] = $etat;
        $traitement['statut_http'] = $statutHttp;
        $traitement['reponse'] = $reponse;
        $traitement['message'] = $message;
        $traitement['fin_le'] = (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM);
        $this->enregistrer($traitement);

        return $traitement;
    }

    /**
     * @param array<string, mixed> $traitement
     *
     * @return array<string, mixed>
     */
    private function serialiser(array $traitement): array
    {
        $termine = \in_array($traitement['etat'], [self::OK, self::ERREUR], true);
        $debut = $traitement['debut_le'] !== null ? strtotime($traitement['debut_le']) : null;
        $fin = $traitement['fin_le'] !== null ? strtotime($traitement['fin_le']) : time();

        return [
            'id' => $traitement['id'],
            'route' => $traitement['route'],
            'etat' => $traitement['etat'],
            'message' => $traitement['message'],
            'cree_le' => $traitement['cree_le'],
            'debut_le' => $traitement['debut_le'],
            'fin_le' => $traitement['fin_le'],
            'duree_secondes' => $debut !== null ? max(0, $fin - $debut) : null,
            'statut_http' => $termine ? $traitement['statut_http'] : null,
            'reponse' => $termine ? $traitement['reponse'] : null,
        ];
    }
}
