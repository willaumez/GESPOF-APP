<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Repository\ExerciceRepository;
use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\ChaineFlechageMoteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\EtapeChaine;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\ResultatApplication;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;

class FlechageParametrableService
{
    /** @var array<int, array{annee: int, annee2: string, prefixe_ad: int}> */
    private array $cacheParametres = [];

    private ?VarianteRegle $varianteCache = null;

    /**
     * @var array<string, array{0: list<EtapeChaine>, 1: array<string, TableDecision>}>
     */
    private array $cacheChainesCompilees = [];

    public function __construct(
        private readonly ReferentielLecteur $lecteur,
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
        $variante ??= $this->varianteParDefaut();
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
        $variante ??= $this->varianteParDefaut();
        $params = $parametres !== [] ? $parametres : $this->parametresPourDate($date);

        $cle = $chaine.'|'.$date->format('Y-m-d');
        if (!isset($this->cacheChainesCompilees[$cle])) {
            $etapes = $this->lecteur->chaine($chaine);
            $codes = array_values(array_unique(array_map(static fn (EtapeChaine $e): string => $e->table, $etapes)));
            $this->cacheChainesCompilees[$cle] = [
                $etapes,
                $this->lecteur->compilerTables($codes, $date),
            ];
        }
        [$etapes, $tables] = $this->cacheChainesCompilees[$cle];

        return ChaineFlechageMoteur::executer($etapes, $tables, $entrees, $variante, $params);
    }

    /**
     * @return array{annee: int, annee2: string, prefixe_ad: int}
     */
    public function parametresPourDate(\DateTimeImmutable $date): array
    {
        $annee = (int) $date->format('Y');
        if (isset($this->cacheParametres[$annee])) {
            return $this->cacheParametres[$annee];
        }

        $exercice = $this->exerciceRepository->findByAnnee($annee);
        if ($exercice instanceof Exercice) {
            return $this->cacheParametres[$annee] = [
                'annee' => $annee,
                'annee2' => sprintf('%02d', $annee % 100),
                'prefixe_ad' => $exercice->getPrefixeAd(),
            ];
        }

        return $this->cacheParametres[$annee] = [
            'annee' => $annee,
            'annee2' => sprintf('%02d', $annee % 100),
            'prefixe_ad' => $annee % 100,
        ];
    }

    private function varianteParDefaut(): VarianteRegle
    {
        if ($this->varianteCache instanceof VarianteRegle) {
            return $this->varianteCache;
        }

        $env = $_ENV['SOF_COMPAT_EXCEL'] ?? $_SERVER['SOF_COMPAT_EXCEL'] ?? 'true';
        $compat = filter_var($env, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;

        return $this->varianteCache = VarianteRegle::depuisCompatExcel($compat);
    }
}
