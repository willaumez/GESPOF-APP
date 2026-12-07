<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

/**
 * Mise en cache des aperçus d'import (jeton 1 h, sans écriture en base).
 */
final class ImportApercuCache
{
    private const TTL = 3600;

    public function __construct(
        private readonly string $repertoire = '',
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function enregistrer(array $payload): string
    {
        $jeton = bin2hex(random_bytes(16));
        $payload['expire_le'] = time() + self::TTL;
        file_put_contents($this->chemin($jeton), json_encode($payload, \JSON_THROW_ON_ERROR));

        return $jeton;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function recuperer(string $jeton): ?array
    {
        if ($jeton === '' || !preg_match('/^[a-f0-9]{32}$/', $jeton)) {
            return null;
        }
        $chemin = $this->chemin($jeton);
        if (!is_file($chemin)) {
            return null;
        }
        $raw = file_get_contents($chemin);
        if ($raw === false) {
            return null;
        }
        try {
            /** @var array<string, mixed> $data */
            $data = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if ((int) ($data['expire_le'] ?? 0) < time()) {
            @unlink($chemin);

            return null;
        }

        return ($data['fichier'] ?? '') !== '' ? $data : null;
    }

    public function invalider(string $jeton): void
    {
        @unlink($this->chemin($jeton));
    }

    private function chemin(string $jeton): string
    {
        $dir = $this->repertoire !== '' ? $this->repertoire : sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof_import_apercu';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        return $dir.\DIRECTORY_SEPARATOR.$jeton.'.json';
    }
}