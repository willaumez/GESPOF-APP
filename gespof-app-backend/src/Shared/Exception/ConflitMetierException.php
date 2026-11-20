<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Symfony\Component\HttpFoundation\Response;

/** HTTP 409 — ressource verrouillée / conflit métier (ex. exercice clôturé). */
class ConflitMetierException extends \RuntimeException implements ApiExceptionInterface
{
    public function getStatusCode(): int
    {
        return Response::HTTP_CONFLICT;
    }
}
