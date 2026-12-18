<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use App\Shared\Exception\ConflitMetierException;

/**
 * Recettes › Impôts (saisie) : consultation des montants reportés sur les lignes SOURCE=IMPOTS.
 * La saisie est remplacée par la chaîne des recettes fiscales (TraitementFiscalService).
 */
class ImpotsSaisieService
{
    private const MILLION = '1000000';

    public function __construct(
        private readonly MontantMensuelRepository $montantMensuelRepository,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceAnnee): array
    {
        $modele = ImpotsNomenclature::lignes();
        $index = $this->indexMontants($exerciceAnnee);

        $lignes = [];
        foreach ($modele as $m) {
            $moisFcfa = $index[$m['code']] ?? array_fill(0, 12, '0.00');
            $moisMillions = [];
            for ($i = 0; $i < 12; ++$i) {
                $moisMillions[] = bcdiv($moisFcfa[$i], self::MILLION, 6);
            }
            $lignes[] = [
                'code' => $m['code'],
                'libelle' => $m['libelle'],
                'ligne_rd' => $m['ligne_rd'],
                'mois' => $moisMillions,
                'mois_fcfa' => $moisFcfa,
                'total_fcfa' => array_reduce($moisFcfa, static fn (string $a, string $b): string => bcadd($a, $b, 2), '0.00'),
            ];
        }

        $controle = $this->controleMontantImpotRd($index);

        return [
            'exercice_annee' => $exerciceAnnee,
            'unite_saisie' => 'MILLIONS',
            'nb_lignes' => \count($lignes),
            'lignes' => $lignes,
            'controle' => $controle,
            'message' => null,
        ];
    }

    /**
     * La saisie directe est remplacée par la chaîne du mois et ses ajustements : elle compterait deux fois.
     *
     * @param list<array{code: string, mois: list<string|float|int>}> $lignes
     *
     * @return never
     */
    public function enregistrer(int $exerciceAnnee, array $lignes): array
    {
        throw new ConflitMetierException('Les impôts viennent maintenant de Recettes › Fiscales › Traitement du mois. Pour corriger un montant, saisissez un ajustement.');
    }

    /**
     * @return array<string, list<string>>
     */
    private function indexMontants(int $exerciceAnnee): array
    {
        $out = [];
        foreach ($this->montantMensuelRepository->listerParExercice($exerciceAnnee) as $e) {
            if (!\in_array($e->getOrigine(), [OrigineMontantMensuel::AUTO, OrigineMontantMensuel::MANUEL], true)) {
                continue;
            }
            $code = $e->getRubriqueCode();
            if (!isset($out[$code])) {
                $out[$code] = array_fill(0, 12, '0.00');
            }
            $mois = $e->getMois();
            if ($mois >= 1 && $mois <= 12) {
                $out[$code][$mois - 1] = bcadd($out[$code][$mois - 1], $e->getMontant(), 2);
            }
        }

        return $out;
    }

    /**
     * Contrôle « Montant Impôt RD » (ligne 106) face à la ligne 107 — affiché, non bloquant.
     *
     * @param array<string, list<string>> $index
     *
     * @return array<string, mixed>
     */
    private function controleMontantImpotRd(array $index): array
    {
        // Approximation : somme de tous les codes IMPOTS vs vide (107 = contrôle externe RD).
        $total = '0.00';
        foreach (ImpotsNomenclature::lignes() as $m) {
            foreach ($index[$m['code']] ?? [] as $v) {
                $total = bcadd($total, $v, 2);
            }
        }

        return [
            'libelle' => 'Montant Impôt RD (somme SOURCE=IMPOTS) face à la ligne 107',
            'montant_impot_rd_fcfa' => $total,
            'ligne_107_fcfa' => null,
            'ecart_fcfa' => null,
            'message' => 'Contrôle non bloquant : comparer au total ligne 107 du RD Model lorsqu\'il est disponible.',
        ];
    }
}
