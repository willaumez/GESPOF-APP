<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\DrhpMontantsReference;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Montant DRHP du mois → code SROT 200 (lot 14 A).
 */
class DgiDrhpService
{
    public function __construct(
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly EntityManagerInterface $em,
        private readonly RdModelCumulService $rdModelCumulService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceAnnee): array
    {
        $index = [];
        foreach ($this->montantMensuelRepository->listerParExercice($exerciceAnnee, OrigineMontantMensuel::AUTO) as $m) {
            if ($m->getRubriqueCode() !== DrhpMontantsReference::CODE_SROT) {
                continue;
            }
            $index[$m->getMois()] = $m->getMontant();
        }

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

        foreach ($this->montantMensuelRepository->listerParExercice($exerciceAnnee, OrigineMontantMensuel::AUTO) as $e) {
            if ($e->getRubriqueCode() === DrhpMontantsReference::CODE_SROT) {
                $this->em->remove($e);
            }
        }
        $this->em->flush();

        foreach ($lignes as $i => $raw) {
            $mois = (int) ($raw['mois'] ?? 0);
            if ($mois < 1 || $mois > 12) {
                throw new DonneesInvalidesException(sprintf('Ligne %d : mois invalide.', $i + 1));
            }
            if (isset($raw['montant_millions']) && $raw['montant_millions'] !== '' && $raw['montant_millions'] !== null) {
                $fcfa = bcmul(Montant::normaliser((string) $raw['montant_millions']), '1000000', 2);
            } else {
                $fcfa = Montant::normaliser((string) ($raw['montant_fcfa'] ?? '0'));
            }
            if (bccomp($fcfa, '0.00', 2) === 0) {
                continue;
            }
            $this->em->persist(new MontantMensuel(
                $exerciceAnnee,
                DrhpMontantsReference::CODE_SROT,
                $mois,
                OrigineMontantMensuel::AUTO,
                $fcfa,
            ));
        }
        $this->em->flush();
        $this->rdModelCumulService->recalculerAuto($exerciceAnnee);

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
