<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Parametrage\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Consolidation\MontantMensuelRepository;
use App\Module\ServiceOperationsFinancieres\Commun\Support\Montant;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\MontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\OrigineMontantMensuel;
use App\Module\ServiceOperationsFinancieres\Enum\SensMontantCompte;
use App\Module\ServiceOperationsFinancieres\Srot\Support\SensRubrique;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Exécution N-1 — stockée en origine N1 sur l'exercice courant (ECARTS E-24).
 * Ne se mélange plus aux montants MANUEL/AUTO de l'exercice N-1.
 */
class ExecutionN1Service
{
    public function __construct(
        private readonly MontantMensuelRepository $montantMensuelRepository,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenir(int $exerciceCourant): array
    {
        $anneeN1 = $exerciceCourant - 1;
        $rows = $this->montantMensuelRepository->listerParExercice(
            $exerciceCourant,
            OrigineMontantMensuel::N1,
        );

        // Migration douce : anciens enregistrements MANUEL sur N-1.
        if ($rows === []) {
            $rows = $this->montantMensuelRepository->listerParExercice(
                $anneeN1,
                OrigineMontantMensuel::MANUEL,
            );
        }

        /** @var array<string, array{rubrique_code: string, mois: list<string>}> $parRubrique */
        $parRubrique = [];
        foreach ($rows as $m) {
            if (!self::affiche($m)) {
                continue;
            }
            $code = $m->getRubriqueCode();
            if (!isset($parRubrique[$code])) {
                $parRubrique[$code] = [
                    'rubrique_code' => $code,
                    'mois' => array_fill(0, 12, '0.00'),
                ];
            }
            $parRubrique[$code]['mois'][$m->getMois() - 1] = $m->getMontant();
        }

        return [
            'exercice_courant' => $exerciceCourant,
            'exercice_n1' => $anneeN1,
            'origine' => OrigineMontantMensuel::N1->value,
            'lignes' => array_values($parRubrique),
        ];
    }

    /**
     * Remplace les montants N1 de l'exercice courant. Montants attendus en FCFA.
     *
     * @param array<string, mixed> $donnees
     *
     * @return array<string, mixed>
     */
    public function enregistrer(int $exerciceCourant, array $donnees): array
    {
        $lignes = $donnees['lignes'] ?? null;
        if (!is_array($lignes)) {
            throw new DonneesInvalidesException('Le tableau « lignes » est obligatoire.');
        }

        foreach ($this->montantMensuelRepository->listerParExercice($exerciceCourant, OrigineMontantMensuel::N1) as $m) {
            if (self::affiche($m)) {
                $this->em->remove($m);
            }
        }
        $this->em->flush();

        foreach ($lignes as $raw) {
            if (!is_array($raw)) {
                continue;
            }
            $code = trim((string) ($raw['rubrique_code'] ?? ''));
            if ($code === '') {
                throw new DonneesInvalidesException('rubrique_code obligatoire.');
            }
            $mois = $raw['mois'] ?? [];
            if (!is_array($mois)) {
                $mois = [];
            }
            for ($m = 1; $m <= 12; ++$m) {
                $idx = $m - 1;
                $valeur = isset($mois[$idx]) ? (string) $mois[$idx] : (isset($mois[$m]) ? (string) $mois[$m] : '0');
                $montant = Montant::normaliser($valeur);
                if (bccomp($montant, '0', 2) === 0) {
                    continue;
                }
                $this->em->persist(new MontantMensuel(
                    $exerciceCourant,
                    SensRubrique::pour($code, SensMontantCompte::RECETTE),
                    $code,
                    $m,
                    OrigineMontantMensuel::N1,
                    $montant,
                ));
            }
        }

        $this->em->flush();

        return $this->obtenir($exerciceCourant);
    }

    /** Un code partagé n'est montré que pour les recettes, seules saisies sur cette page. */
    private static function affiche(MontantMensuel $m): bool
    {
        return $m->getSens() === SensMontantCompte::RECETTE || !SensRubrique::partage($m->getRubriqueCode());
    }
}
