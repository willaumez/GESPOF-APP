<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere;

use Symfony\Contracts\Service\ResetInterface;

/**
 * Avancement du traitement différé en cours dans ce processus (worker) : l'écriture d'un lot
 * signale les lignes lues, le traitement met à jour son message (« 24 000 lignes lues, ≈ 18 % »).
 * Hors d'un traitement différé (appel direct), rien ne se passe.
 */
final class ProgressionTraitementDiffere implements ResetInterface
{
    /** @var (callable(string): void)|null */
    private $publier = null;

    /**
     * @param callable(string): void $publier
     */
    public function commencer(callable $publier): void
    {
        $this->publier = $publier;
    }

    public function terminer(): void
    {
        $this->publier = null;
    }

    public function reset(): void
    {
        $this->terminer();
    }

    /**
     * @param int|null $totalEstime nombre de lignes du lot précédent de la source, s'il existe
     */
    public function lignesLues(int $lues, ?int $totalEstime = null): void
    {
        if ($this->publier !== null) {
            ($this->publier)(self::message($lues, $totalEstime));
        }
    }

    public static function message(int $lues, ?int $totalEstime): string
    {
        $texte = sprintf('Import en cours : %s ligne%s lue%s', number_format($lues, 0, ',', ' '), $lues > 1 ? 's' : '', $lues > 1 ? 's' : '');
        if ($totalEstime !== null && $totalEstime > 0) {
            // Estimation : le fichier n'annonce pas son nombre de lignes ; repère, le lot précédent.
            $texte .= sprintf(' (≈ %d %% du lot précédent)', min(99, (int) floor($lues * 100 / $totalEstime)));
        }

        return $texte.'…';
    }
}
