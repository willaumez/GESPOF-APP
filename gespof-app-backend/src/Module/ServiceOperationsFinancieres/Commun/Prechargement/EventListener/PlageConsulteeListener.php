<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\EventListener;

use App\Module\ServiceOperationsFinancieres\Commun\Http\PlageActiveValueResolver;
use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Shared\Entite\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Lecture SOF (GET /api/v1/sof/…) avec la plage de la topbar (X-SOF-Date-Debut / -Fin) : la
 * plage entre dans le registre du préchargement ; une plage pas encore préchargée l'est en
 * arrière-plan. Priorité -16 : après le pare-feu (8), donc l'utilisateur est authentifié.
 */
#[AsEventListener(event: KernelEvents::REQUEST, priority: -16)]
final class PlageConsulteeListener
{
    public function __construct(
        private readonly PrechargementSofService $prechargement,
        private readonly Security $securite,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $requete = $event->getRequest();
        if (!$event->isMainRequest() || !$requete->isMethod('GET')
            || !str_starts_with($requete->getPathInfo(), '/api/v1/sof/')) {
            return;
        }
        $debut = trim((string) $requete->headers->get(PlageActiveValueResolver::HEADER_DEBUT));
        $fin = trim((string) $requete->headers->get(PlageActiveValueResolver::HEADER_FIN));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $debut) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin) || $debut > $fin) {
            return;
        }
        $utilisateur = $this->securite->getUser();
        if (!$utilisateur instanceof Utilisateur || $utilisateur->getId() === null
            || !$this->securite->isGranted('ROLE_AGENT_SOF')) {
            return;
        }

        try {
            $this->prechargement->noterPlage($utilisateur->getId(), $debut, $fin);
        } catch (\Throwable $e) {
            // Le préchargement ne doit jamais faire échouer une lecture.
            $this->logger->warning('Préchargement SOF : plage non notée : {erreur}', ['erreur' => $e->getMessage(), 'exception' => $e]);
        }
    }
}
