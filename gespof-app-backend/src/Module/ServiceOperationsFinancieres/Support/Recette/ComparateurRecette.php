<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Recette;

/**
 * Lot 16 — compare attendu / obtenu avec tolérance et écarts acceptés.
 */
final class ComparateurRecette
{
    /**
     * @param list<array{etat: string, ligne: string, colonne: string, motif: string, reference_ecart: string}> $acceptes
     *
     * @return array{
     *   ok: bool,
     *   ecarts: list<array{etat: string, ligne: string, colonne: string, attendu: string, obtenu: string, ecart: string, accepte: bool, motif: ?string}>,
     *   nb_acceptes: int,
     *   nb_non_acceptes: int
     * }
     */
    public function comparer(
        string $etat,
        string $ligne,
        string $colonne,
        string $attendu,
        string $obtenu,
        string $tolerance,
        array $acceptes = [],
    ): array {
        $ecart = bcsub($obtenu, $attendu, 12);
        $abs = $this->abs($ecart);
        $horsTol = bccomp($abs, $tolerance, 12) > 0;
        $motif = null;
        $accepte = false;
        if ($horsTol) {
            foreach ($acceptes as $a) {
                if ($a['etat'] !== $etat && $a['etat'] !== '*') {
                    continue;
                }
                if ($a['ligne'] !== $ligne && $a['ligne'] !== '*') {
                    continue;
                }
                if ($a['colonne'] !== $colonne && $a['colonne'] !== '*') {
                    continue;
                }
                $accepte = true;
                $motif = trim($a['motif'].' ('.$a['reference_ecart'].')');
                break;
            }
        }

        $row = [
            'etat' => $etat,
            'ligne' => $ligne,
            'colonne' => $colonne,
            'attendu' => $attendu,
            'obtenu' => $obtenu,
            'ecart' => $ecart,
            'accepte' => $accepte || !$horsTol,
            'motif' => $horsTol ? ($motif ?? ($accepte ? null : 'écart non accepté')) : null,
        ];

        return [
            'ok' => !$horsTol || $accepte,
            'ecarts' => [$row],
            'nb_acceptes' => ($horsTol && $accepte) ? 1 : 0,
            'nb_non_acceptes' => ($horsTol && !$accepte) ? 1 : 0,
        ];
    }

    /**
     * @param list<array{etat: string, ligne: string, colonne: string, attendu: string, obtenu: string, tolerance: string}> $lignes
     * @param list<array{etat: string, ligne: string, colonne: string, motif: string, reference_ecart: string}> $acceptes
     *
     * @return array{
     *   ok: bool,
     *   ecarts: list<array{etat: string, ligne: string, colonne: string, attendu: string, obtenu: string, ecart: string, accepte: bool, motif: ?string}>,
     *   nb_acceptes: int,
     *   nb_non_acceptes: int,
     *   nb_ok: int
     * }
     */
    public function comparerLot(array $lignes, array $acceptes = []): array
    {
        $ecarts = [];
        $nbAcc = 0;
        $nbNon = 0;
        $nbOk = 0;
        foreach ($lignes as $l) {
            $r = $this->comparer(
                $l['etat'],
                $l['ligne'],
                $l['colonne'],
                $l['attendu'],
                $l['obtenu'],
                $l['tolerance'],
                $acceptes,
            );
            $row = $r['ecarts'][0];
            $ecarts[] = $row;
            $nbAcc += $r['nb_acceptes'];
            $nbNon += $r['nb_non_acceptes'];
            if ($row['accepte'] && $r['nb_acceptes'] === 0) {
                ++$nbOk;
            }
        }

        return [
            'ok' => $nbNon === 0,
            'ecarts' => $ecarts,
            'nb_acceptes' => $nbAcc,
            'nb_non_acceptes' => $nbNon,
            'nb_ok' => $nbOk,
        ];
    }

    private function abs(string $v): string
    {
        return bccomp($v, '0', 12) < 0 ? bcmul($v, '-1', 12) : $v;
    }
}
