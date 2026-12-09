<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support\ImpotsNomenclature;
use App\Module\ServiceOperationsFinancieres\Srot\Service\RdModelCumulService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Recettes › Impôts (saisie) — SOURCE=IMPOTS, millions → montant_mensuel MANUEL (lot 7 / E-04).
 */
class ImpotsSaisieService
{
    private const MILLION = '1000000';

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
        $modele = ImpotsNomenclature::lignes();
        $index = $this->indexManuels($exerciceAnnee);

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
     * @param list<array{code: string, mois: list<string|float|int>}> $lignes mois en millions
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $exerciceAnnee, array $lignes): array
    {
        $codesOk = [];
        foreach (ImpotsNomenclature::lignes() as $m) {
            $codesOk[$m['code']] = true;
        }
        if ($lignes === []) {
            throw new DonneesInvalidesException('Aucune ligne fournie.');
        }

        /** @var array<string, list<mixed>> $parCode */
        $parCode = [];
        foreach ($lignes as $i => $raw) {
            $n = $i + 1;
            $code = trim((string) ($raw['code'] ?? ''));
            if ($code === '' || !isset($codesOk[$code])) {
                throw new DonneesInvalidesException(sprintf('Ligne %d : code IMPOTS inconnu.', $n));
            }
            $mois = $raw['mois'] ?? null;
            if (!\is_array($mois) || \count($mois) !== 12) {
                throw new DonneesInvalidesException(sprintf('Ligne %d : 12 mois requis (millions).', $n));
            }
            $parCode[$code] = $mois;
        }

        foreach ($this->montantMensuelRepository->listerParExercice($exerciceAnnee, OrigineMontantMensuel::MANUEL) as $e) {
            if (isset($parCode[$e->getRubriqueCode()])) {
                $this->em->remove($e);
            }
        }
        $this->em->flush();

        foreach ($parCode as $code => $mois) {
            for ($m = 1; $m <= 12; ++$m) {
                $brut = $mois[$m - 1];
                $brut = is_string($brut) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], $brut) : $brut;
                if ($brut === null || $brut === '' || !is_numeric((string) $brut)) {
                    continue;
                }
                $millions = Montant::normaliser((string) $brut);
                if (bccomp($millions, '0.00', 2) === 0) {
                    continue;
                }
                $fcfa = bcmul($millions, self::MILLION, 2);
                $this->em->persist(new MontantMensuel(
                    $exerciceAnnee,
                    $code,
                    $m,
                    OrigineMontantMensuel::MANUEL,
                    $fcfa,
                ));
            }
        }
        $this->em->flush();
        $codesTouches = $parCode;

        $this->rdModelCumulService->recalculerAuto($exerciceAnnee);

        $etat = $this->obtenir($exerciceAnnee);
        $etat['nb_codes_enregistres'] = \count($codesTouches);

        return $etat;
    }

    /**
     * @return array<string, list<string>>
     */
    private function indexManuels(int $exerciceAnnee): array
    {
        $out = [];
        foreach ($this->montantMensuelRepository->listerParExercice($exerciceAnnee, OrigineMontantMensuel::MANUEL) as $e) {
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
