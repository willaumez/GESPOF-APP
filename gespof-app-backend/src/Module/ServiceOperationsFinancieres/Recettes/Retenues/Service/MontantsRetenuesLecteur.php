<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Service;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\SourceCopieImputations;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Repository\TraitementRetenuesRepository;
use App\Module\ServiceOperationsFinancieres\Recettes\Retenues\Support\TraitementRetenuesCalcul as Calcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielRetenuesRepository;

/**
 * Montants de la chaîne des retenues pension et CNAMGS, par compte actif et par mois : part retenue des
 * mouvements, plus les ajustements. C'est ce que la chaîne reporte dans la SROT, et ce que la page
 * Imputations montre en copie, en lecture seule (lignes de rôle CHAINE).
 */
final class MontantsRetenuesLecteur implements SourceCopieImputations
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
     * Copie pour les lignes du modèle Imputations dont le libellé porte un compte (« Régime Général
     * (4311-1) ») ; les autres lignes ne sont pas renvoyées.
     */
    public function copieDesLignes(int $annee, array $lignes): array
    {
        $comptes = array_filter(array_map(static fn (array $l): ?string => Calcul::compteDuLibelle($l['libelle']), $lignes));
        $parCompte = $comptes === [] ? [] : $this->parCompte($annee);
        $out = [];
        foreach ($comptes as $ligne => $compte) {
            for ($mois = 1; $mois <= 12; ++$mois) {
                $out[$ligne][] = $parCompte[$compte][$mois] ?? '0.00';
            }
        }

        return $out;
    }
}
