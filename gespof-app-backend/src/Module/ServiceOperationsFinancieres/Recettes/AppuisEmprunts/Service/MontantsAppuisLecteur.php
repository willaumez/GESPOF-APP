<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Service;

use App\Module\ServiceOperationsFinancieres\Depenses\Support\SourceCopieImputations;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\LigneAppuiEmprunt;
use App\Module\ServiceOperationsFinancieres\Recettes\AppuisEmprunts\Repository\TraitementAppuisEmpruntsRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAppuisEmpruntsRepository;

/**
 * Copie, en lecture seule, des opérations saisies dans les lignes de rôle CHAINE du modèle Imputations :
 * une ligne « Saisie » active du référentiel remplit la ligne de son CodeM (65 à 68), un bailleur
 * remplit sa ligne (70 à 75). Les autres lignes ne sont pas renvoyées.
 */
final class MontantsAppuisLecteur implements SourceCopieImputations
{
    public function __construct(
        private readonly ReferentielAppuisEmpruntsRepository $referentiel,
        private readonly TraitementAppuisEmpruntsRepository $repository,
    ) {
    }

    public function copieDesLignes(int $annee, array $lignes): array
    {
        $parCode = [];
        foreach ($lignes as $numero => $l) {
            if ($l['code_srot'] !== null) {
                $parCode[$l['code_srot']] = $numero;
            }
        }
        $cibles = [];
        foreach ($this->referentiel->toutesLesLignes() as $ligne) {
            $numero = $ligne['code_m'] !== null ? ($parCode[$ligne['code_m']['code']] ?? null) : null;
            if ($ligne['actif'] && $ligne['alimentation']['code'] === LigneAppuiEmprunt::SAISIE && $numero !== null) {
                $cibles[$numero] = ['ligne', $ligne['id']];
            }
        }
        foreach ($this->referentiel->paginer('bailleurs', ['statut' => 'tous', 'par_page' => null])['items'] as $bailleur) {
            $numero = $bailleur['ligne_imputations']['ligne'] ?? null;
            if ($numero !== null && isset($lignes[$numero]) && !isset($cibles[$numero])) {
                $cibles[$numero] = ['bailleur', $bailleur['id']];
            }
        }
        if ($cibles === []) {
            return [];
        }

        $parLigne = $this->repository->sommesParLigne($annee);
        $parBailleur = $this->repository->sommesParBailleur($annee);
        $out = [];
        foreach ($cibles as $numero => [$genre, $id]) {
            for ($mois = 1; $mois <= 12; ++$mois) {
                $out[$numero][] = $genre === 'ligne'
                    ? ($parLigne[$id][$mois]['montant'] ?? '0.00')
                    : ($parBailleur[$id][$mois] ?? '0.00');
            }
        }

        return $out;
    }
}
