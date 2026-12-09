<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\Exception;

use App\Shared\Exception\ApiExceptionInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Traitement différé inconnu, expiré (cache) ou appartenant à un autre utilisateur.
 */
final class TraitementDiffereIntrouvableException extends \RuntimeException implements ApiExceptionInterface
{
    public function getStatusCode(): int
    {
        return Response::HTTP_NOT_FOUND;
    }
}
