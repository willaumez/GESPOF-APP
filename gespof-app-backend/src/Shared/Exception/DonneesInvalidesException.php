<?php

declare(strict_types=1);

namespace App\Shared\Exception;

use Symfony\Component\HttpFoundation\Response;

class DonneesInvalidesException extends \RuntimeException implements ApiExceptionInterface
{
    /** @var array<string, string> message par champ du formulaire (facultatif) */
    private array $erreurs = [];

    /**
     * Erreurs rattachées aux champs d'un formulaire ; le message est celui du premier champ.
     *
     * @param array<string, string> $erreurs
     */
    public static function pourChamps(array $erreurs): self
    {
        $exception = new self((string) (reset($erreurs) ?: 'Certains champs sont à corriger.'));
        $exception->erreurs = $erreurs;

        return $exception;
    }

    /**
     * @return array<string, string>
     */
    public function getErreurs(): array
    {
        return $this->erreurs;
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_BAD_REQUEST;
    }
}
