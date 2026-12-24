<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service;

use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\Referentiel;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielLigne;
use App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielVersion;
use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\StatutVersionReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ChaineFlechageRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielColonneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielLigneRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielVersionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\DefinitionColonne;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\EtapeChaine;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\RegleDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\SourceTableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Exception\AucuneVersionEnVigueurException;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Lecture des référentiels paramétrables en base (versions publiées).
 *
 * Caches request-scoped : le fléchage ligne à ligne (exéc. dépenses) ne doit
 * pas relancer N× les mêmes SELECT sof_referentiel / version / chaîne.
 */
class ReferentielLecteur implements ResetInterface
{
    /** @var array<string, Referentiel> */
    private array $cacheReferentiels = [];

    /** @var array<string, ReferentielVersion|null> */
    private array $cacheVersions = [];

    /** @var array<int, TableDecision> */
    private array $cacheTables = [];

    /** @var array<string, TableDecision> */
    private array $cacheTablesParCodeDate = [];

    /** @var array<string, list<EtapeChaine>> */
    private array $cacheChaines = [];

    /** @var array<int, list<ReferentielLigne>> */
    private array $cacheLignes = [];

    public function __construct(
        private readonly ReferentielRepository $referentielRepository,
        private readonly ReferentielVersionRepository $versionRepository,
        private readonly ReferentielColonneRepository $colonneRepository,
        private readonly ReferentielLigneRepository $ligneRepository,
        private readonly ChaineFlechageRepository $chaineRepository,
        /** @var iterable<SourceTableDecision> tables tenues par un référentiel métier (REGLEMENTS) */
        #[AutowireIterator(SourceTableDecision::TAG)]
        private readonly iterable $sources = [],
    ) {
    }

    public function referentiel(string $code): Referentiel
    {
        if (isset($this->cacheReferentiels[$code])) {
            return $this->cacheReferentiels[$code];
        }

        $ref = $this->referentielRepository->findOneByCode($code)
            ?? throw new DonneesInvalidesException(sprintf('Référentiel « %s » introuvable.', $code));

        return $this->cacheReferentiels[$code] = $ref;
    }

    public function versionEnVigueur(string $code, \DateTimeImmutable $date, ?int $exerciceAnnee = null): ?ReferentielVersion
    {
        $cle = $code.'|'.$date->format('Y-m-d').'|'.($exerciceAnnee ?? '');
        if (\array_key_exists($cle, $this->cacheVersions)) {
            return $this->cacheVersions[$cle];
        }

        $ref = $this->referentiel($code);

        return $this->cacheVersions[$cle] = $this->versionRepository->versionEnVigueur($ref, $date, $exerciceAnnee);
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

        return $this->lignesPourVersion($version);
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
        foreach ($this->lignesPourVersion($version) as $ligne) {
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
        $cle = $code.'|'.$date->format('Y-m-d');
        if (isset($this->cacheTablesParCodeDate[$cle])) {
            return $this->cacheTablesParCodeDate[$cle];
        }
        // Table tenue par un référentiel métier : elle n'est pas datée, ses versions paramétrables
        // ne s'appliquent plus.
        foreach ($this->sources as $source) {
            if ($source->code() === $code) {
                return $this->cacheTablesParCodeDate[$cle] = $source->compiler();
            }
        }

        $version = $this->versionEnVigueur($code, $date)
            ?? throw new AucuneVersionEnVigueurException($code, $date);

        return $this->cacheTablesParCodeDate[$cle] = $this->compiler($version);
    }

    /**
     * @return list<EtapeChaine>
     */
    public function chaine(string $nom): array
    {
        if (isset($this->cacheChaines[$nom])) {
            return $this->cacheChaines[$nom];
        }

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

        return $this->cacheChaines[$nom] = $etapes;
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

    /**
     * Workers Messenger : caches vidés entre deux messages (kernel.reset), sinon une version
     * publiée entre-temps ne serait pas vue par un worker déjà démarré.
     */
    public function reset(): void
    {
        $this->viderCache();
    }

    public function viderCache(): void
    {
        $this->cacheReferentiels = [];
        $this->cacheVersions = [];
        $this->cacheTables = [];
        $this->cacheTablesParCodeDate = [];
        $this->cacheChaines = [];
        $this->cacheLignes = [];
    }

    /**
     * @return list<ReferentielLigne>
     */
    private function lignesPourVersion(ReferentielVersion $version): array
    {
        $id = $version->getId();
        if ($id !== null && isset($this->cacheLignes[$id])) {
            return $this->cacheLignes[$id];
        }

        $lignes = $this->ligneRepository->listerPourVersion($version);
        if ($id !== null) {
            $this->cacheLignes[$id] = $lignes;
        }

        return $lignes;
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
