<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support;

use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;

/**
 * Moteur d'application d'une table de décision (PHP pur).
 */
final class TableDecision
{
    /**
     * @param list<DefinitionColonne> $colonnes
     * @param list<RegleDecision>     $regles
     */
    public function __construct(
        public readonly string $code,
        public readonly array $colonnes,
        public readonly array $regles,
        public readonly ?int $versionId = null,
    ) {
    }

    /**
     * @param array<string, mixed> $entrees
     * @param array<string, mixed> $parametres
     */
    public function appliquer(
        array $entrees,
        VarianteRegle $variante = VarianteRegle::COMPAT,
        array $parametres = [],
    ): ResultatApplication {
        $contexte = $entrees;
        foreach ($this->colonnesDerivees() as $col) {
            $contexte[$col->code] = ExpressionDerivee::evaluer(
                (string) $col->expression,
                $contexte,
                $parametres,
            );
        }

        $conds = $this->codesRole(RoleColonneReferentiel::ENTREE, RoleColonneReferentiel::DERIVEE);
        $sorties = $this->codesRole(RoleColonneReferentiel::SORTIE);

        $candidates = $this->regles;
        usort($candidates, static fn (RegleDecision $a, RegleDecision $b): int => $a->priorite <=> $b->priorite);

        foreach ($candidates as $regle) {
            if ($regle->variante !== VarianteRegle::TOUTES && $regle->variante !== $variante) {
                continue;
            }
            $ok = true;
            foreach ($conds as $code) {
                if (!CelluleCondition::correspond($regle->cellules[$code] ?? '', $contexte[$code] ?? null)) {
                    $ok = false;
                    break;
                }
            }
            if (!$ok) {
                continue;
            }

            $out = [];
            foreach ($sorties as $s) {
                $out[$s] = self::resoudreSortie($regle->cellules[$s] ?? '', $contexte);
            }

            return new ResultatApplication(
                sorties: $out,
                priorite: $regle->priorite,
                motif: $regle->motif,
                contexte: $contexte,
                versionId: $this->versionId,
            );
        }

        $vides = [];
        foreach ($sorties as $s) {
            $vides[$s] = '';
        }

        return new ResultatApplication(
            sorties: $vides,
            priorite: null,
            motif: null,
            contexte: $contexte,
            versionId: $this->versionId,
        );
    }

    /**
     * @param array<string, mixed> $contexte
     */
    public static function resoudreSortie(string $cellule, array $contexte): string
    {
        $val = trim($cellule);
        if ($val === '(vide)') {
            return '';
        }
        if (str_starts_with($val, '=')) {
            $col = substr($val, 1);

            return Valeur::normaliser($contexte[$col] ?? '');
        }

        return $val;
    }

    /** @return list<DefinitionColonne> */
    private function colonnesDerivees(): array
    {
        $cols = array_values(array_filter(
            $this->colonnes,
            static fn (DefinitionColonne $c): bool => $c->role === RoleColonneReferentiel::DERIVEE,
        ));
        usort($cols, static fn (DefinitionColonne $a, DefinitionColonne $b): int => $a->ordre <=> $b->ordre);

        return $cols;
    }

    /**
     * @return list<string>
     */
    private function codesRole(RoleColonneReferentiel ...$roles): array
    {
        $set = [];
        foreach ($roles as $r) {
            $set[$r->value] = true;
        }
        $codes = [];
        foreach ($this->colonnes as $c) {
            if (isset($set[$c->role->value])) {
                $codes[] = $c->code;
            }
        }

        return $codes;
    }
}
