<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DiffBrouillonCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;

/**
 * Les 8 tables de fléchage telles que la page simple les montre : version en vigueur à une
 * date, brouillon éventuel, version dont part le brouillon, et l'état de chaque règle du
 * brouillon (ajoutée, modifiée).
 */
class TablesFlechageLecteur
{
    public function __construct(
        private readonly ReferentielLecteur $lecteur,
        private readonly ReferentielVersionRepository $versionRepository,
    ) {
    }

    /**
     * @return array{
     *   code: string,
     *   en_vigueur: ?ReferentielVersion,
     *   brouillon: ?ReferentielVersion,
     *   base: ?ReferentielVersion,
     *   table: ?TableDecision,
     *   table_base: ?TableDecision,
     *   avec_brouillon: bool,
     *   etats: array<string, string>
     * }
     */
    public function vue(string $code, \DateTimeImmutable $date, bool $avecBrouillon): array
    {
        $ref = $this->lecteur->referentiel($code);
        $enVigueur = $this->lecteur->versionEnVigueur($code, $date);
        $brouillon = $this->versionRepository->findBrouillon($ref);
        $base = $this->versionRepository->dernierePubliee($ref);

        $tableBase = $base instanceof ReferentielVersion ? $this->lecteur->compiler($base) : null;
        $utiliseBrouillon = $avecBrouillon && $brouillon instanceof ReferentielVersion;
        if ($utiliseBrouillon) {
            $table = $this->lecteur->compiler($brouillon);
            $etats = DiffBrouillonCalcul::etats($tableBase, $table);
        } else {
            $table = $enVigueur instanceof ReferentielVersion ? $this->lecteur->compiler($enVigueur) : null;
            $etats = [];
        }

        return [
            'code' => $code,
            'en_vigueur' => $enVigueur,
            'brouillon' => $brouillon,
            'base' => $base,
            'table' => $table,
            'table_base' => $tableBase,
            'avec_brouillon' => $utiliseBrouillon,
            'etats' => $etats,
        ];
    }

    /**
     * Brouillons en cours des tables de fléchage, par code.
     *
     * @return array<string, ReferentielVersion>
     */
    public function brouillons(): array
    {
        $out = [];
        foreach (OngletsFlechage::TABLES as $code) {
            $b = $this->versionRepository->findBrouillon($this->lecteur->referentiel($code));
            if ($b instanceof ReferentielVersion) {
                $out[$code] = $b;
            }
        }

        return $out;
    }

    /** Table compilée d'un brouillon (relue : le brouillon a pu changer dans la requête). */
    public function compilerBrouillon(ReferentielVersion $brouillon): TableDecision
    {
        $this->lecteur->viderCache();

        return $this->lecteur->compiler($brouillon);
    }

    /**
     * Bandeau d'état : « version N du JJ/MM/AAAA », où N compte les dates d'effet publiées des
     * tables de fléchage jusqu'à la date ; brouillon : tables et nombre de modifications.
     *
     * @return array{date: string, version: ?array{numero: int, date_effet: string}, brouillon: ?array<string, mixed>}
     */
    public function etat(\DateTimeImmutable $date): array
    {
        $dates = [];
        foreach (OngletsFlechage::TABLES as $code) {
            foreach ($this->versionRepository->listerPourReferentiel($this->lecteur->referentiel($code)) as $v) {
                if ($v->getStatut() !== StatutVersionReferentiel::BROUILLON && $v->getPublieLe() !== null
                    && $v->getDateEffet() <= $date) {
                    $dates[$v->getDateEffet()->format('Y-m-d')] = true;
                }
            }
        }
        ksort($dates);
        $derniere = array_key_last($dates);

        $brouillons = $this->brouillons();
        $modifications = 0;
        $tables = [];
        foreach ($brouillons as $code => $b) {
            $base = $this->versionRepository->dernierePubliee($b->getReferentiel());
            $modifications += \count(DiffBrouillonCalcul::diff(
                $base instanceof ReferentielVersion ? $this->lecteur->compiler($base) : null,
                $this->lecteur->compiler($b),
            ));
            $tables[] = [
                'code' => $code,
                'numero' => $b->getNumero(),
                'date_effet' => $b->getDateEffet()->format('Y-m-d'),
            ];
        }

        return [
            'date' => $date->format('Y-m-d'),
            'version' => $derniere !== null ? ['numero' => \count($dates), 'date_effet' => (string) $derniere] : null,
            'brouillon' => $brouillons !== [] ? ['tables' => $tables, 'modifications' => $modifications] : null,
        ];
    }
}
