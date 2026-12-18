<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\DrhpMontantsReference;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\TraitementFiscalService;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Montant DRHP du mois → ligne SROT des recettes à répartir. Conservé dans sof_fiscal_saisie et
 * reporté par la chaîne des recettes fiscales, si ses paramètres le demandent.
 */
class DgiDrhpService
{
    public function __construct(
        private readonly TraitementFiscalService $traitementFiscal,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceAnnee): array
    {
        $index = $this->traitementFiscal->montantsDrhp($exerciceAnnee);
        $mois = [];
        $cumul = '0.00';
        for ($m = 1; $m <= 12; ++$m) {
            $fcfa = $index[$m] ?? '0.00';
            $mois[] = [
                'mois' => $m,
                'fcfa' => $fcfa,
                'millions' => bcdiv($fcfa, '1000000', 6),
            ];
            $cumul = bcadd($cumul, $fcfa, 2);
        }

        return [
            'exercice_annee' => $exerciceAnnee,
            'code_srot' => DrhpMontantsReference::CODE_SROT,
            'mois' => $mois,
            'cumul_fcfa' => $cumul,
            'cumul_millions' => bcdiv($cumul, '1000000', 6),
            'reference_2025_cumul_nov_m' => DrhpMontantsReference::CUMUL_NOV_M,
            'ventilation_active' => false,
            'note' => 'DRHP → code 200. Ventilation par nature désactivée (dgi.ventilation_active=false).',
        ];
    }

    /**
     * @param list<array{mois: int, montant_fcfa?: string, montant_millions?: string, justificatif?: string}> $lignes
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $exerciceAnnee, array $lignes): array
    {
        if ($lignes === []) {
            throw new DonneesInvalidesException('Aucune ligne DRHP.');
        }

        $parMois = [];
        foreach ($lignes as $i => $raw) {
            $mois = (int) ($raw['mois'] ?? 0);
            if ($mois < 1 || $mois > 12) {
                throw new DonneesInvalidesException(sprintf('Ligne %d : mois invalide.', $i + 1));
            }
            $fcfa = ($raw['montant_millions'] ?? '') !== ''
                ? bcmul(Montant::normaliser((string) $raw['montant_millions']), '1000000', 2)
                : Montant::normaliser((string) ($raw['montant_fcfa'] ?? '0'));
            $justificatif = trim((string) ($raw['justificatif'] ?? ''));
            $parMois[$mois] = ['montant' => $fcfa, 'motif' => $justificatif !== '' ? mb_substr($justificatif, 0, 500) : null];
        }
        $this->traitementFiscal->enregistrerDrhp($exerciceAnnee, $parMois);

        return $this->obtenir($exerciceAnnee);
    }

    /**
     * Charge la série de référence 2025 (critères d'acceptation).
     *
     * @return array<string, mixed>
     */
    public function chargerReference2025(): array
    {
        $lignes = [];
        foreach (DrhpMontantsReference::serieFcfa(2025) as $mois => $fcfa) {
            $lignes[] = ['mois' => $mois, 'montant_fcfa' => $fcfa];
        }

        return $this->enregistrer(2025, $lignes);
    }
}
