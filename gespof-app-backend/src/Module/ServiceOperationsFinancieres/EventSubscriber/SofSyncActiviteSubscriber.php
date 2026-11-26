<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\EventSubscriber;

use App\Module\ServiceOperationsFinancieres\Attribute\SofTrackSyncActivite;
use App\Module\ServiceOperationsFinancieres\Http\PlageActiveValueResolver;
use App\Module\ServiceOperationsFinancieres\Service\SofSyncActiviteTracker;
use App\Module\ServiceOperationsFinancieres\Support\PlageCle;
use App\Shared\Entite\Utilisateur;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Enregistre l'activité sync sur les requêtes métier SOF (header X-SOF-Sync-Presets / attribut).
 * Exclut consulter / statuts / lancements / assurer (polling ne maintient pas la sync).
 */
final class SofSyncActiviteSubscriber implements EventSubscriberInterface
{
    public const HEADER_PRESETS = 'X-SOF-Sync-Presets';

    /** Routes d'extraction qui ne doivent PAS compter (sauf sync = Recharger). */
    private const ROUTES_IGNORE = [
        'sof_extractions_consulter',
        'sof_extractions_statuts',
        'sof_extractions_lancement',
        'sof_extractions_avancer',
        'sof_extractions_assurer',
        'sof_extractions_annuler',
        'sof_extractions_definitions',
        'sof_extractions_executer',
    ];

    public function __construct(
        private readonly SofSyncActiviteTracker $tracker,
        private readonly Security $security,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 0]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/api/v1/sof/')) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof Utilisateur) {
            return;
        }

        $route = (string) $request->attributes->get('_route', '');
        if ($route !== '' && \in_array($route, self::ROUTES_IGNORE, true)) {
            return;
        }

        try {
            $presets = $this->resoudrePresets($request);
            if ($presets === []) {
                return;
            }
            $plageCle = $this->resoudrePlageCle($request);
            if ($plageCle === '') {
                return;
            }
            $this->tracker->enregistrer($presets, $plageCle, $user->getId());
        } catch (\Throwable $e) {
            $this->logger->warning('sof_sync.activite.subscriber', [
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private function resoudrePresets(Request $request): array
    {
        $header = trim((string) $request->headers->get(self::HEADER_PRESETS, ''));
        $fromHeader = [];
        if ($header !== '') {
            foreach (explode(',', $header) as $p) {
                $t = trim($p);
                if ($t !== '') {
                    $fromHeader[] = $t;
                }
            }
        }

        $fromAttr = [];
        $ctrl = $request->attributes->get('_controller');
        // Attribut méthode / classe via _sof_track_sync_presets posé par un éventuel listener ;
        // repli : lecture Attribute sur le callable si disponible.
        $attrPresets = $request->attributes->get('_sof_track_sync_presets');
        if (\is_array($attrPresets)) {
            foreach ($attrPresets as $p) {
                if (\is_string($p) && trim($p) !== '') {
                    $fromAttr[] = trim($p);
                }
            }
        }

        if (\is_string($ctrl) && str_contains($ctrl, '::')) {
            [$class, $method] = explode('::', $ctrl, 2);
            if (class_exists($class) && method_exists($class, $method)) {
                try {
                    $ref = new \ReflectionMethod($class, $method);
                    foreach ($ref->getAttributes(SofTrackSyncActivite::class) as $a) {
                        /** @var SofTrackSyncActivite $inst */
                        $inst = $a->newInstance();
                        foreach ($inst->presets as $p) {
                            $fromAttr[] = $p;
                        }
                    }
                    $refClass = new \ReflectionClass($class);
                    foreach ($refClass->getAttributes(SofTrackSyncActivite::class) as $a) {
                        /** @var SofTrackSyncActivite $inst */
                        $inst = $a->newInstance();
                        foreach ($inst->presets as $p) {
                            $fromAttr[] = $p;
                        }
                    }
                } catch (\Throwable) {
                    // ignore reflection errors
                }
            }
        }

        // Sync forcé (Recharger) : body presets.
        $route = (string) $request->attributes->get('_route', '');
        if ($route === 'sof_extractions_sync' && $fromHeader === [] && $fromAttr === []) {
            $data = json_decode($request->getContent(), true);
            if (\is_array($data) && isset($data['presets']) && \is_array($data['presets'])) {
                foreach ($data['presets'] as $p) {
                    if (\is_string($p) && trim($p) !== '') {
                        $fromHeader[] = trim($p);
                    }
                }
            }
        }

        return array_values(array_unique([...$fromHeader, ...$fromAttr]));
    }

    private function resoudrePlageCle(Request $request): string
    {
        $debut = $request->headers->get(PlageActiveValueResolver::HEADER_DEBUT)
            ?? $request->query->get('date_debut');
        $fin = $request->headers->get(PlageActiveValueResolver::HEADER_FIN)
            ?? $request->query->get('date_fin');

        if (\is_string($debut) && $debut !== '' && \is_string($fin) && $fin !== '') {
            try {
                return PlageCle::depuisDates(
                    new \DateTimeImmutable($debut),
                    new \DateTimeImmutable($fin),
                );
            } catch (\Throwable) {
                return '';
            }
        }

        return '';
    }
}
