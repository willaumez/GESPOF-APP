<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Shared\Config\AppConfig;
use App\Shared\Exception\DonneesInvalidesException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Cache\Adapter\TagAwareAdapterInterface;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * Cache des lectures Oracle SOF (pool `sof.oracle.cache`, config/packages/cache.yaml).
 *
 * Jetable : la copie persistante des données est dans PostgreSQL (sof_oracle_snapshot,
 * tables métier, sof_page_snapshot). Vider ce cache ne fait rien perdre.
 *
 * - Fraîcheur : calculée sur la date d'extraction (AppConfig::oracleFraicheurSecondes),
 *   pas sur la durée de vie du cache.
 * - Conservation : deux cycles. Si une relecture échoue, l'ancienne valeur est servie
 *   (stale-while-error) ; si un autre processus est en train de relire, aussi
 *   (stale-while-revalidate).
 * - Verrou par clé (sof.lock.factory) : deux processus ne lisent jamais la même chose dans
 *   Oracle en même temps ; le second attend, puis réutilise le résultat du premier.
 */
final class SofOracleLignesCache
{
    private const PREFIXE_VERROU = 'sof_oracle_cache:';

    /** Durée du verrou : au-delà d'une extraction Oracle (timeout 600 s), avec marge. */
    private const VERROU_TTL_SECONDES = 3600.0;

    public function __construct(
        #[Autowire(service: 'sof.oracle.cache')]
        private readonly TagAwareAdapterInterface $cache,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
        private readonly AppConfig $config,
        private readonly ClockInterface $horloge,
        private readonly LoggerInterface $logger,
        private readonly ?AnnulationChargements $annulation = null,
    ) {
    }

    /**
     * Lecture via le cache. $relire = true : relit la source même si la valeur est fraîche
     * (Actualiser, « Relire Oracle maintenant »).
     *
     * @template T of array
     *
     * @param callable(): T          $factory
     * @param list<string>           $tags
     * @param (callable(T): bool)|null $conserver false : valeur renvoyée sans être mise en cache
     *                                            (ex. extraction partielle, un compte en erreur)
     *
     * @return T
     */
    public function obtenir(string $cle, callable $factory, bool $relire = false, array $tags = [], ?callable $conserver = null): array
    {
        /** @var T $valeur */
        $valeur = $this->obtenirAvecDate($cle, $factory, $relire, $tags, $conserver)['valeur'];

        return $valeur;
    }

    /**
     * Comme {@see obtenir()}, avec la date d'extraction et l'origine de la valeur.
     *
     * @template T of array
     *
     * @param callable(): T            $factory
     * @param list<string>             $tags
     * @param (callable(T): bool)|null $conserver
     *
     * @return array{valeur: T, extrait_le: \DateTimeImmutable, depuis_cache: bool}
     */
    public function obtenirAvecDate(
        string $cle,
        callable $factory,
        bool $relire = false,
        array $tags = [],
        ?callable $conserver = null,
    ): array {
        $demandeLe = $this->horloge->now();
        $entree = $this->lire($cle);
        if (!$relire && $entree !== null && $this->estFraiche($entree['extrait_le'])) {
            return [...$entree, 'depuis_cache' => true];
        }

        $verrou = $this->verrous->createLock(self::PREFIXE_VERROU.$cle, self::VERROU_TTL_SECONDES);
        // Valeur périmée et relecture déjà en cours ailleurs : servir l'ancienne valeur sans attendre.
        if (!$relire && $entree !== null && !$verrou->acquire(false)) {
            return [...$entree, 'depuis_cache' => true];
        }
        if (!$verrou->isAcquired()) {
            $verrou->acquire(true);
        }

        try {
            // Pendant l'attente du verrou, un autre processus a pu relire la même clé.
            $entree = $this->lire($cle);
            if ($entree !== null && ($relire
                ? $entree['extrait_le'] > $demandeLe
                : $this->estFraiche($entree['extrait_le']))
            ) {
                return [...$entree, 'depuis_cache' => true];
            }

            $this->annulation?->verifier();
            try {
                $valeur = $factory();
            } catch (DonneesInvalidesException $e) {
                // Erreur métier (paramètres, période) : jamais masquée par une ancienne valeur.
                // Une panne Oracle (LectureOracleException) l'est, comme les erreurs techniques.
                if (!$e instanceof LectureOracleException || $relire || $entree === null) {
                    throw $e;
                }
                $this->signalerAncienneValeur($cle, $entree['extrait_le'], $e);

                return [...$entree, 'depuis_cache' => true];
            } catch (\Throwable $e) {
                if ($relire || $entree === null) {
                    throw $e;
                }
                $this->signalerAncienneValeur($cle, $entree['extrait_le'], $e);

                return [...$entree, 'depuis_cache' => true];
            }

            $this->annulation?->verifier();

            $extraitLe = $this->horloge->now();
            if ($conserver === null || $conserver($valeur)) {
                $this->enregistrer($cle, $valeur, $extraitLe, $tags);
            }

            return ['valeur' => $valeur, 'extrait_le' => $extraitLe, 'depuis_cache' => false];
        } finally {
            $verrou->release();
        }
    }

    /** Date d'extraction de la valeur en cache, ou null si absente. */
    public function dateExtraction(string $cle): ?\DateTimeImmutable
    {
        return $this->lire($cle)['extrait_le'] ?? null;
    }

    public function estFraiche(\DateTimeImmutable $extraitLe): bool
    {
        return $this->horloge->now()->getTimestamp() - $extraitLe->getTimestamp() < $this->config->oracleFraicheurSecondes();
    }

    public function invalider(string $cle): void
    {
        $this->cache->deleteItem($cle);
    }

    /**
     * @param list<string> $tags ex. sof_ora_preset_dc-xrgv, sof_ora_plage_20220101_20220331
     */
    public function invaliderTags(array $tags): void
    {
        if ($tags !== []) {
            $this->cache->invalidateTags($tags);
        }
    }

    /** Supprime les fichiers expirés (le stockage fichier ne le fait pas seul). */
    public function purger(): bool
    {
        return $this->cache instanceof PruneableInterface && $this->cache->prune();
    }

    /**
     * Tags standard d'une lecture par preset et plage.
     *
     * @return list<string>
     */
    public static function tags(string $preset, \DateTimeInterface $debut, \DateTimeInterface $fin): array
    {
        return [
            'sof_ora_preset_'.$preset,
            'sof_ora_plage_'.$debut->format('Ymd').'_'.$fin->format('Ymd'),
        ];
    }

    /**
     * Clé d'une lecture Oracle de page (pages qui lisent Oracle à l'ouverture : douanes,
     * pétrole, TVA, états de liquidation), par plage.
     */
    public static function cleLecture(string $cible, \DateTimeInterface $debut, \DateTimeInterface $fin): string
    {
        return 'sof.ora.lecture.'.$cible.'.'.$debut->format('Ymd').'.'.$fin->format('Ymd');
    }

    /**
     * @return list<string>
     */
    public static function tagsLecture(string $cible, \DateTimeInterface $debut, \DateTimeInterface $fin): array
    {
        return [
            'sof_ora_lecture_'.$cible,
            'sof_ora_plage_'.$debut->format('Ymd').'_'.$fin->format('Ymd'),
        ];
    }

    private function signalerAncienneValeur(string $cle, \DateTimeImmutable $extraitLe, \Throwable $e): void
    {
        $this->logger->warning('Cache Oracle SOF : relecture de {cle} en échec, ancienne valeur du {date} servie.', [
            'cle' => $cle,
            'date' => $extraitLe->format(\DateTimeInterface::ATOM),
            'exception' => $e,
        ]);
    }

    /**
     * @return array{valeur: array<mixed>, extrait_le: \DateTimeImmutable}|null
     */
    private function lire(string $cle): ?array
    {
        $item = $this->cache->getItem($cle);
        if (!$item->isHit()) {
            return null;
        }
        $brut = $item->get();
        if (!\is_array($brut) || !\is_array($brut['v'] ?? null) || !($brut['le'] ?? null) instanceof \DateTimeImmutable) {
            return null;
        }

        return ['valeur' => $brut['v'], 'extrait_le' => $brut['le']];
    }

    /**
     * @param array<mixed> $valeur
     * @param list<string> $tags
     */
    private function enregistrer(string $cle, array $valeur, \DateTimeImmutable $extraitLe, array $tags): void
    {
        $item = $this->cache->getItem($cle);
        $item->set(['v' => $valeur, 'le' => $extraitLe]);
        $item->expiresAfter($this->config->oracleCacheConservationSecondes());
        if ($tags !== [] && $item instanceof ItemInterface) {
            $item->tag($tags);
        }
        $this->cache->save($item);
    }
}
