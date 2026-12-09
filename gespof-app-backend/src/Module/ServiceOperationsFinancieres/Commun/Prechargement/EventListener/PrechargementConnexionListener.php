<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\EventListener;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Shared\Entite\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Connexion d'un utilisateur SOF (pare-feu gsr_login, POST /api/v1/auth/login) : lance le
 * préchargement en arrière-plan. La requête de connexion ne fait qu'envoyer un message.
 * Le pare-feu JWT `api` émet aussi LoginSuccessEvent à chaque requête : il est ignoré.
 */
#[AsEventListener]
final class PrechargementConnexionListener
{
    private const PARE_FEU_CONNEXION = 'gsr_login';

    public function __construct(
        private readonly PrechargementSofService $prechargement,
        private readonly AccessDecisionManagerInterface $autorisations,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        if ($event->getFirewallName() !== self::PARE_FEU_CONNEXION) {
            return;
        }
        $utilisateur = $event->getUser();
        if (!$utilisateur instanceof Utilisateur || $utilisateur->getId() === null) {
            return;
        }
        if (!$this->autorisations->decide($event->getAuthenticatedToken(), ['ROLE_AGENT_SOF'])) {
            return;
        }

        try {
            $this->prechargement->surConnexion($utilisateur->getId());
        } catch (\Throwable $e) {
            // Le préchargement ne doit jamais empêcher une connexion.
            $this->logger->warning('Préchargement SOF non lancé à la connexion : {erreur}', ['erreur' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
