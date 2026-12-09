<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\CodesSrotProvisoires;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\VocabulaireFlechage;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Nomenclature SROT vue par la page « Règles de fléchage » : regroupements, lignes, lignes de
 * détail (« Dont … ») et lignes sans code définitif. Seules les lignes « choisissables »
 * peuvent recevoir une règle.
 */
final class NomenclatureFlechageLecteur
{
    /** @var array<string, list<array<string, mixed>>> */
    private array $arbres = [];

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $lignes = [];

    public function __construct(
        private readonly ReferentielBudgetaireService $referentielBudgetaire,
    ) {
    }

    /**
     * Arbre du sens (D ou R) : {code, libelle, niveau, groupe, detail, provisoire,
     * choisissable, chemin, enfants}. Totaux et lignes de contrôle inactives écartés.
     *
     * @return list<array<string, mixed>>
     */
    public function arbre(string $sens): array
    {
        $sens = self::sens($sens);
        if (!isset($this->arbres[$sens])) {
            $racines = $sens === 'R'
                ? $this->referentielBudgetaire->arbreRubriquesRecettes()
                : $this->referentielBudgetaire->arbreRubriquesDepenses();
            $this->arbres[$sens] = $this->noeuds($racines, []);
        }

        return $this->arbres[$sens];
    }

    /**
     * Lignes à plat (hors regroupements), par code.
     *
     * @return array<string, array<string, mixed>>
     */
    public function lignes(string $sens): array
    {
        $sens = self::sens($sens);
        if (!isset($this->lignes[$sens])) {
            $this->lignes[$sens] = [];
            $this->aplatir($this->arbre($sens), $this->lignes[$sens]);
        }

        return $this->lignes[$sens];
    }

    /** Libellé en clair d'un code SROT du sens ; null si inconnu. */
    public function libelle(string $sens, string $code): ?string
    {
        return $this->lignes($sens)[$code]['libelle'] ?? null;
    }

    /**
     * Refuse une destination qui n'est pas une ligne choisissable de la nomenclature du sens.
     */
    public function validerDestination(string $sens, string $code): void
    {
        $ligne = $this->lignes($sens)[$code] ?? null;
        $nom = $sens === 'R' ? 'recettes' : 'dépenses';
        if ($ligne === null) {
            throw new DonneesInvalidesException(sprintf(
                'La ligne « %s » n\'existe pas dans la Nomenclature SROT des %s.',
                $code,
                $nom,
            ));
        }
        if ($ligne['provisoire']) {
            throw new DonneesInvalidesException(sprintf(
                'La ligne « %s » n\'a pas encore de code SROT définitif : elle ne peut pas recevoir de règle.',
                $ligne['libelle'],
            ));
        }
        if (!$ligne['choisissable']) {
            throw new DonneesInvalidesException(sprintf(
                'La ligne « %s » est une ligne de détail : choisissez la ligne qui la contient.',
                $ligne['libelle'],
            ));
        }
    }

    /**
     * @param list<array<string, mixed>> $noeuds
     * @param list<string>               $chemin
     *
     * @return list<array<string, mixed>>
     */
    private function noeuds(array $noeuds, array $chemin): array
    {
        $out = [];
        foreach ($noeuds as $n) {
            $code = (string) $n['code'];
            $actif = (bool) ($n['actif'] ?? true);
            $synthetique = (bool) ($n['code_synthetique'] ?? false);
            $enfantsBruts = \is_array($n['enfants'] ?? null) ? $n['enfants'] : [];
            // Totaux, lignes de contrôle : inactifs et sans code, jamais affichés.
            if (!$actif && $synthetique) {
                continue;
            }

            $libelle = VocabulaireFlechage::libelleSrot((string) ($n['libelle'] ?? ''));
            $enfants = $this->noeuds($enfantsBruts, [...$chemin, $libelle]);
            $detail = !$actif || preg_match('/^dont\b/iu', trim((string) ($n['libelle'] ?? ''))) === 1;
            $groupe = array_filter($enfants, static fn (array $e): bool => !$e['detail']) !== [];
            $provisoire = !$groupe && CodesSrotProvisoires::estProvisoire($code, $synthetique);

            $out[] = [
                'code' => $code,
                'libelle' => $libelle,
                'niveau' => (int) ($n['niveau'] ?? 1),
                'groupe' => $groupe,
                'detail' => $detail,
                'provisoire' => $provisoire,
                'choisissable' => !$groupe && !$detail && !$provisoire,
                'chemin' => $chemin,
                'enfants' => $enfants,
            ];
        }

        return $out;
    }

    /**
     * @param list<array<string, mixed>>          $noeuds
     * @param array<string, array<string, mixed>> $out
     */
    private function aplatir(array $noeuds, array &$out): void
    {
        foreach ($noeuds as $n) {
            if (!$n['groupe']) {
                $ligne = $n;
                unset($ligne['enfants']);
                $out[(string) $n['code']] = $ligne;
            }
            $this->aplatir($n['enfants'], $out);
        }
    }

    private static function sens(string $sens): string
    {
        $s = strtoupper(trim($sens));
        if ($s !== 'D' && $s !== 'R') {
            throw new DonneesInvalidesException('Le sens est D (dépenses) ou R (recettes).');
        }

        return $s;
    }
}
