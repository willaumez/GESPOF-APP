<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service;

use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Repository\TraitementRetenuesRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\TraitementRetenuesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielRetenuesRepository;

/**
 * Montants de la chaîne des retenues pension et CNAMGS, par compte actif et par mois : part retenue des
 * mouvements, plus les ajustements. C'est ce que la chaîne reporte dans la SROT, et ce que la page
 * Imputations montre en copie, en lecture seule (lignes de rôle CHAINE).
 */
final class MontantsRetenuesLecteur
{
    public function __construct(
        private readonly TraitementRetenuesRepository $repository,
        private readonly ReferentielRetenuesRepository $referentiel,
    ) {
    }

    /**
     * @return array<string, array<int, string>> compte actif → mois (1 à 12) → montant
     */
    public function parCompte(int $annee): array
    {
        $actifs = [];
        foreach ($this->referentiel->tousLesComptes() as $c) {
            if ($c['actif']) {
                $actifs[$c['compte']] = true;
            }
        }
        $execution = $this->repository->trouverExecution($annee);
        $retenus = $execution === null ? [] : array_map(
            static fn (array $l): array => ['compte' => $l['compte'], 'mois' => $l['mois'], 'retenu' => $l['retenu']],
            $this->repository->parCompteMois((int) $execution->getId(), 12),
        );
        $ajustements = array_map(
            static fn (array $a): array => ['compte' => (string) $a['compte'], 'mois' => (int) $a['mois'], 'montant' => (string) $a['montant']],
            $this->repository->ajustements($annee),
        );

        return array_intersect_key(Calcul::montantsDuMois($retenus, $ajustements), $actifs);
    }

    /**
     * Copie pour des lignes du modèle Imputations : le compte est celui du libellé (« Régime Général (4311-1) »).
     *
     * @param array<int, string> $libelles numéro de ligne → libellé
     *
     * @return array<int, list<string>> numéro de ligne → 12 montants (janvier à décembre)
     */
    public function copieDesLignes(int $annee, array $libelles): array
    {
        $parCompte = $libelles === [] ? [] : $this->parCompte($annee);
        $out = [];
        foreach ($libelles as $ligne => $libelle) {
            $compte = Calcul::compteDuLibelle($libelle);
            for ($mois = 1; $mois <= 12; ++$mois) {
                $out[$ligne][] = $compte !== null ? ($parCompte[$compte][$mois] ?? '0.00') : '0.00';
            }
        }

        return $out;
    }
}
