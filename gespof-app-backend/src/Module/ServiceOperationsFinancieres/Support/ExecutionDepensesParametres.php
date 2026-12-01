<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support;

/**
 * Paramètres runtime d'exécution — construits depuis ExecutionDepensesContexte.
 */
final class ExecutionDepensesParametres
{
    /** @var 'classeur'|'script' */
    public string $titre2Courant = 'classeur';

    public string $categReglement = 'REG';

    /** @var list<int> */
    public array $titre2NaturesConservees = [669, 663, 661103, 661107];

    /** Imputation intérêts. */
    public string $interetsMin = '53';
    public string $interetsMis = '35';
    public string $interetsProg = '556';
    public string $interetsTitre = '1';
    public string $interetsNat = '671111';
    public int $interetsJour = 15;

    /** Pensions. */
    public string $pensionsMin = '51';
    public string $pensionsMis = '60';
    public string $pensionsProg = '703';
    public string $pensionsTitre = '4';
    public string $pensionsNat = '645601';
    public int $pensionsJour = 28;

    /** Solde (réparti sur LF titre 2). */
    public string $soldeNat = '661801';
    public string $soldeTitre = '2';
    public int $soldeJour = 25;

    /** @var array<string, string> titre => libellé */
    public array $titresLibelles = [];

    /** @var array<string, list<int>> titre => grandes natures (>0) */
    public array $grandesNaturesRef = [];

    public static function defaut(): self
    {
        return self::depuisContexte(ExecutionDepensesContexte::defaut());
    }

    public static function depuisContexte(ExecutionDepensesContexte $ctx): self
    {
        $p = new self();
        $p->titre2Courant = $ctx->titre2Courant();
        $p->categReglement = $ctx->categReglement();
        $p->titre2NaturesConservees = $ctx->titre2NaturesConservees();
        $p->titresLibelles = $ctx->titresLibelles();
        $p->grandesNaturesRef = $ctx->grandesNaturesRef();

        foreach ($ctx->imputations as $imp) {
            $code = strtoupper($imp['code']);
            $jour = (int) ($ctx->parametre($imp['parametre_jour'], '15') ?? 15);
            if ($code === 'INTERETS') {
                $p->interetsMin = $imp['min'];
                $p->interetsMis = $imp['mission'];
                $p->interetsProg = $imp['prog'];
                $p->interetsTitre = $imp['titre'] !== '' ? $imp['titre'] : '1';
                $p->interetsNat = $imp['nat'];
                $p->interetsJour = $jour > 0 ? $jour : 15;
            } elseif ($code === 'PENSIONS') {
                $p->pensionsMin = $imp['min'];
                $p->pensionsMis = $imp['mission'];
                $p->pensionsProg = $imp['prog'];
                $p->pensionsTitre = $imp['titre'] !== '' ? $imp['titre'] : '4';
                $p->pensionsNat = $imp['nat'];
                $p->pensionsJour = $jour > 0 ? $jour : 28;
            } elseif ($code === 'SOLDE') {
                $p->soldeTitre = $imp['titre'] !== '' ? $imp['titre'] : '2';
                $p->soldeNat = $imp['nat'];
                $p->soldeJour = $jour > 0 ? $jour : 25;
            }
        }

        return $p;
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
