<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Exception;

use App\Shared\Exception\ApiExceptionInterface;
use Symfony\Component\HttpFoundation\Response;

final class RubriqueIntrouvableException extends \RuntimeException implements ApiExceptionInterface
{
    public function getStatusCode(): int
    {
        return Response::HTTP_NOT_FOUND;
    }
}
