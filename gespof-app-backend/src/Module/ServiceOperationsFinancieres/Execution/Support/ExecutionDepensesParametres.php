<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

/**
 * Paramètres runtime d'exécution (valeurs figées / défauts métier).
 */
final class ExecutionDepensesParametres
{
    /** @var 'classeur'|'script' */
    public string $titre2Courant = 'classeur';

    public string $categReglement = 'REG';

    /** @var list<int> */
    public array $titre2NaturesConservees = [669, 663, 661103, 661107];

    public string $interetsMin = '53';
    public string $interetsMis = '35';
    public string $interetsProg = '556';
    public string $interetsTitre = '1';
    public string $interetsNat = '671111';
    public int $interetsJour = 15;

    public string $pensionsMin = '51';
    public string $pensionsMis = '60';
    public string $pensionsProg = '703';
    public string $pensionsTitre = '4';
    public string $pensionsNat = '645601';
    public int $pensionsJour = 28;

    public string $soldeNat = '661801';
    public string $soldeTitre = '2';
    public int $soldeJour = 25;

    public static function defaut(): self
    {
        return new self();
    }

    /**
     * @param array<string, mixed> $raw
     */
    public static function depuisTableau(array $raw): self
    {
        $p = self::defaut();
        $mode = strtolower(trim((string) ($raw['titre2_courant'] ?? $p->titre2Courant)));
        $p->titre2Courant = $mode === 'script' ? 'script' : 'classeur';
        if (isset($raw['categ_reglement'])) {
            $p->categReglement = strtoupper(trim((string) $raw['categ_reglement']));
        }

        return $p;
    }
}
