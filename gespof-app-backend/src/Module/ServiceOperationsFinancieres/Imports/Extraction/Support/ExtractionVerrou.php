<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support;

/**
 * Verrou fichier (preset × plage) — évite une double extraction Oracle concurrente.
 */
final class ExtractionVerrou
{
    private mixed $handle = null;

    public function __construct(
        private readonly string $cle,
        private readonly int $ttlSecondes = 180,
    ) {
    }

    public static function pour(string $preset, string $debutIso, string $finIso): self
    {
        return new self(sprintf('%s-%s-%s', $preset, $debutIso, $finIso));
    }

    public function acquerir(): bool
    {
        $dir = sys_get_temp_dir().\DIRECTORY_SEPARATOR.'sof-extraction-lock';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return true; // pas de verrou possible → on laisse passer
        }
        $path = $dir.\DIRECTORY_SEPARATOR.hash('sha256', $this->cle).'.lock';
        $h = @fopen($path, 'c+');
        if ($h === false) {
            return true;
        }
        if (!flock($h, LOCK_EX | LOCK_NB)) {
            fclose($h);

            return false;
        }
        ftruncate($h, 0);
        fwrite($h, (string) time());
        fflush($h);
        $this->handle = $h;

        return true;
    }

    public function liberer(): void
    {
        if (!\is_resource($this->handle)) {
            return;
        }
        flock($this->handle, LOCK_UN);
        fclose($this->handle);
        $this->handle = null;
    }
}
