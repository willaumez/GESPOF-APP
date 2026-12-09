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
use Symfony\Contracts\Service\ResetInterface;

class FlechageParametrableService implements ResetInterface
{
    /** @var array<int, array{annee: int, annee2: string, prefixe_ad: int}> */
    private array $cacheParametres = [];

    /**
     * @var array<string, array{0: list<EtapeChaine>, 1: array<string, TableDecision>}>
     */
    private array $cacheChainesCompilees = [];

    /**
     * Tables appliquées à la place des versions en vigueur, le temps d'un avecTables()
     * (testeur et simulation sur un brouillon).
     *
     * @var array<string, TableDecision>
     */
    private array $surcharges = [];

    public function __construct(
        private readonly ReferentielLecteur $lecteur,
        private readonly ExerciceRepository $exerciceRepository,
        private readonly VarianteFlechageService $variantes,
    ) {
    }

    public function reset(): void
    {
        $this->cacheParametres = [];
        $this->cacheChainesCompilees = [];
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
        $variante ??= $this->variantes->variante($date);
        $params = $parametres !== [] ? $parametres : $this->parametresPourDate($date);
        $compilee = $this->surcharges[$table] ?? $this->lecteur->compilerPourDate($table, $date);

        return $compilee->appliquer($entrees, $variante, $params);
    }

    /**
     * Exécute $traitement en appliquant ces tables à la place des versions en vigueur
     * (brouillon, table modifiée en mémoire). Le moteur et les versions publiées ne changent pas.
     *
     * @template T
     *
     * @param array<string, TableDecision> $tables code de table → table à appliquer
     * @param callable(): T                $traitement
     *
     * @return T
     */
    public function avecTables(array $tables, callable $traitement): mixed
    {
        $avant = $this->surcharges;
        $this->surcharges = $tables + $avant;
        try {
            return $traitement();
        } finally {
            $this->surcharges = $avant;
        }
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
        $variante ??= $this->variantes->variante($date);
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
        if ($this->surcharges !== []) {
            foreach (array_keys($tables) as $code) {
                if (isset($this->surcharges[$code])) {
                    $tables[$code] = $this->surcharges[$code];
                }
            }
        }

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
}
