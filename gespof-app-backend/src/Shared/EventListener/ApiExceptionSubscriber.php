<?php

declare(strict_types=1);

namespace App\Shared\EventListener;

use App\Shared\Exception\ApiExceptionInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Transforme les exceptions métier API (y compris depuis les ValueResolvers)
 * en JSON avec le bon code HTTP — évite le 500 générique.
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 10]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();
        if (!$e instanceof ApiExceptionInterface) {
            return;
        }

        $event->setResponse(new JsonResponse(
            ['message' => $e->getMessage()],
            $e->getStatusCode(),
        ));
    }
}
