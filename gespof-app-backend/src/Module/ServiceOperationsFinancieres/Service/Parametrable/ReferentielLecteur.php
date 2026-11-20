<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Service\Parametrable;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ChaineFlechageRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Repository\Parametrable\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\ChaineFlechageMoteur;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\EtapeChaine;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\TableDecision;
use App\Shared\Exception\DonneesInvalidesException;

/**
 * Lecture des référentiels paramétrables en base (versions publiées).
 */
class ReferentielLecteur
{
    /** @var array<int, TableDecision> */
    private array $cacheTables = [];

    public function __construct(
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly ChaineFlechageRepository $chaineRepository,
    ) {
    }

    public function referentiel(string $code): Referentiel
    {
        return $this->referentielRepository->findOneByCode($code)
            ?? throw new DonneesInvalidesException(sprintf('Référentiel « %s » introuvable.', $code));
    }

    public function versionEnVigueur(string $code, \DateTimeImmutable $date, ?int $exerciceAnnee = null): ?ReferentielVersion
    {
        $ref = $this->referentiel($code);

        return $this->versionRepository->versionEnVigueur($ref, $date, $exerciceAnnee);
    }

    /**
     * @return list<ReferentielLigne>
     */
    public function lignes(string $code, \DateTimeImmutable $date): array
    {
        $version = $this->versionEnVigueur($code, $date);
        if ($version === null) {
            return [];
        }

        return $this->ligneRepository->listerPourVersion($version);
    }

    /**
     * Lit une valeur de PARAMETRES_EXERCICE (clé = code paramètre).
     */
    public function parametre(string $parametre, \DateTimeImmutable $date, ?string $defaut = null): ?string
    {
        foreach ($this->lignes('PARAMETRES_EXERCICE', $date) as $ligne) {
            $v = $ligne->getValeurs();
            if (($v['PARAMETRE'] ?? '') === $parametre) {
                $valeur = $v['VALEUR'] ?? null;

                return $valeur !== null && $valeur !== '' ? (string) $valeur : $defaut;
            }
        }

        return $defaut;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function lignesValeurs(string $code, \DateTimeImmutable $date): array
    {
        return array_map(
            static fn (ReferentielLigne $l): array => $l->getValeurs(),
            $this->lignes($code, $date),
        );
    }

    public function compiler(ReferentielVersion $version): TableDecision
    {
        $id = $version->getId();
        if ($id !== null && $version->getStatut() === StatutVersionReferentiel::PUBLIEE && isset($this->cacheTables[$id])) {
            return $this->cacheTables[$id];
        }

        $ref = $version->getReferentiel();
        if ($ref->getNature() !== NatureReferentiel::TABLE_DECISION) {
            throw new DonneesInvalidesException('Seules les tables de décision peuvent être compilées.');
        }

        $colonnesEnt = $this->colonneRepository->listerPourReferentiel($ref, $version->getDateEffet());
        $defs = array_map(
            static fn (ReferentielColonne $c): DefinitionColonne => new DefinitionColonne(
                code: $c->getCode(),
                role: $c->getRole(),
                type: $c->getType(),
                expression: $c->getExpression(),
                ordre: $c->getOrdre(),
            ),
            $colonnesEnt,
        );

        $regles = [];
        foreach ($this->ligneRepository->listerPourVersion($version) as $ligne) {
            $cellules = [];
            foreach ($ligne->getValeurs() as $k => $v) {
                $cellules[(string) $k] = (string) $v;
            }
            $regles[] = new RegleDecision(
                priorite: (int) ($ligne->getPriorite() ?? 0),
                variante: $ligne->getVariante(),
                cellules: $cellules,
                motif: $ligne->getMotif(),
                cle: $ligne->getCle(),
            );
        }

        $table = new TableDecision($ref->getCode(), $defs, $regles, $version->getId());
        if ($id !== null && $version->getStatut() === StatutVersionReferentiel::PUBLIEE) {
            $this->cacheTables[$id] = $table;
        }

        return $table;
    }

    public function compilerPourDate(string $code, \DateTimeImmutable $date): TableDecision
    {
        $version = $this->versionEnVigueur($code, $date)
            ?? throw new DonneesInvalidesException(sprintf('Aucune version en vigueur pour « %s » à cette date.', $code));

        return $this->compiler($version);
    }

    /**
     * @return list<EtapeChaine>
     */
    public function chaine(string $nom): array
    {
        $etapes = [];
        foreach ($this->chaineRepository->listerParChaine($nom) as $e) {
            $mapping = [];
            foreach ($e->getMappingEntrees() as $k => $v) {
                $mapping[(string) $k] = (string) $v;
            }
            $etapes[] = new EtapeChaine(
                etape: $e->getEtape(),
                table: $e->getReferentiel()->getCode(),
                mappingEntrees: $mapping,
                sortie: $e->getSortie(),
                condition: $e->getConditionEtape(),
            );
        }
        if ($etapes === []) {
            throw new DonneesInvalidesException(sprintf('Chaîne « %s » introuvable.', $nom));
        }

        return $etapes;
    }

    /**
     * @param list<string> $tables
     *
     * @return array<string, TableDecision>
     */
    public function compilerTables(array $tables, \DateTimeImmutable $date): array
    {
        $out = [];
        foreach ($tables as $code) {
            $out[$code] = $this->compilerPourDate($code, $date);
        }

        return $out;
    }

    public function viderCache(): void
    {
        $this->cacheTables = [];
    }

    public static function calculerEmpreinte(ReferentielVersion $version, iterable $lignes): string
    {
        $payload = [];
        /** @var ReferentielLigne $ligne */
        foreach ($lignes as $ligne) {
            $payload[] = [
                'cle' => $ligne->getCle(),
                'priorite' => $ligne->getPriorite(),
                'variante' => $ligne->getVariante()->value,
                'valeurs' => $ligne->getValeurs(),
                'actif' => $ligne->isActif(),
            ];
        }
        usort($payload, static fn (array $a, array $b): int => strcmp($a['cle'], $b['cle']));

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }
}