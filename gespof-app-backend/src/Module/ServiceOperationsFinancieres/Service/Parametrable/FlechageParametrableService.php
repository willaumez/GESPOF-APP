<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service\Parametrable;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\ChaineFlechageMoteur;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\ResultatApplication;

class FlechageParametrableService
{
    public function __construct(
        private readonly ReferentielLecteur $lecteur,
        private readonly FlechageDeterministeService $flechageDeterministeService,
        private readonly ExerciceRepository $exerciceRepository,
    ) {
    }

    /**
     * @param array<string, mixed> $entrees
     * @param array<string, mixed> $parametres
     */
    public function appliquer(
        string $table,
        array $entrees,
        \DateTimeImmutable $date,
        ?VarianteRegle $variante = null,
        array $parametres = [],
    ): ResultatApplication {
        $variante ??= VarianteRegle::depuisCompatExcel($this->flechageDeterministeService->compatExcel());
        $params = $parametres !== [] ? $parametres : $this->parametresPourDate($date);

        return $this->lecteur->compilerPourDate($table, $date)->appliquer($entrees, $variante, $params);
    }

    /**
     * @param array<string, mixed> $entrees
     * @param array<string, mixed> $parametres
     *
     * @return array{contexte: array<string, mixed>, trace: list<array<string, mixed>>}
     */
    public function executerChaine(
        string $chaine,
        array $entrees,
        \DateTimeImmutable $date,
        ?VarianteRegle $variante = null,
        array $parametres = [],
    ): array {
        $variante ??= VarianteRegle::depuisCompatExcel($this->flechageDeterministeService->compatExcel());
        $params = $parametres !== [] ? $parametres : $this->parametresPourDate($date);
        $etapes = $this->lecteur->chaine($chaine);
        $codes = array_unique(array_map(static fn ($e) => $e->table, $etapes));
        $tables = $this->lecteur->compilerTables($codes, $date);

        return ChaineFlechageMoteur::executer($etapes, $tables, $entrees, $variante, $params);
    }

    /**
     * @return array{annee: int, annee2: string, prefixe_ad: int}
     */
    public function parametresPourDate(\DateTimeImmutable $date): array
    {
        $annee = (int) $date->format('Y');
        $exercice = $this->exerciceRepository->findByAnnee($annee);
        if ($exercice instanceof Exercice) {
            return [
                'annee' => $annee,
                'annee2' => sprintf('%02d', $annee % 100),
                'prefixe_ad' => $exercice->getPrefixeAd(),
            ];
        }

        return [
            'annee' => $annee,
            'annee2' => sprintf('%02d', $annee % 100),
            'prefixe_ad' => $annee % 100,
        ];
    }
}