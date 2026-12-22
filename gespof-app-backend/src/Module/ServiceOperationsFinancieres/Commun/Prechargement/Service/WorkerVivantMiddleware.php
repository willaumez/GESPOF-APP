<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Stamp\TransportMessageIdStamp;

/**
 * Le worker garde un verrou par message pendant qu'il le traite. C'est un verrou de session
 * PostgreSQL : il tombe si le processus meurt, ce qui distingue aussitôt un chargement en cours
 * d'un chargement abandonné (la table messenger_messages, elle, les montre pareils).
 */
final class WorkerVivantMiddleware implements MiddlewareInterface
{
    private const PREFIXE = 'sof_message:';
    /** Entre la prise du message et la pose du verrou. */
    private const MARGE_SECONDES = 5;

    public function __construct(
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        $id = $envelope->last(TransportMessageIdStamp::class)?->getId();
        if ($id === null || $envelope->last(ReceivedStamp::class) === null) {
            return $stack->next()->handle($envelope, $stack);
        }
        $verrou = $this->verrous->createLock(self::PREFIXE.$id, 7200.0);
        $verrou->acquire();
        try {
            return $stack->next()->handle($envelope, $stack);
        } finally {
            $verrou->release();
        }
    }

    /** Message pris par un worker qui n'existe plus. */
    public function estAbandonne(int $id, int $prisLe, int $maintenant): bool
    {
        if ($maintenant - $prisLe < self::MARGE_SECONDES) {
            return false;
        }
        $verrou = $this->verrous->createLock(self::PREFIXE.$id, 60.0);
        if (!$verrou->acquire()) {
            return false;
        }
        $verrou->release();

        return true;
    }
}
