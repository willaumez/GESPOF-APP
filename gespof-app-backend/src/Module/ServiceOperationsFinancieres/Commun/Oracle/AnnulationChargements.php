<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Annulation des chargements en cours, d'un processus à l'autre : le web note l'heure de la
 * demande, et chaque worker la compare au début de son travail, avant et après chaque lecture
 * Oracle. Une requête Oracle partie ne peut pas être coupée ; son résultat n'est pas utilisé.
 *
 * Hors d'un worker (`suivre()` jamais appelé), `verifier()` ne fait rien.
 */
final class AnnulationChargements
{
    private const CLE_DEMANDE = 'annulation_demandee';
    private const CLE_HISTORIQUE = 'historique_efface';
    private const DUREE = 7 * 86400;

    private ?float $debut = null;

    public function __construct(
        #[Autowire(service: 'sof.prechargement.etat')]
        private readonly CacheItemPoolInterface $pool,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $travail
     *
     * @return T
     */
    public function suivre(callable $travail): mixed
    {
        if ($this->debut !== null) {
            return $travail();
        }
        $this->debut = microtime(true);
        try {
            return $travail();
        } finally {
            $this->debut = null;
        }
    }

    public function verifier(): void
    {
        if ($this->debut !== null && $this->demandeeDepuis($this->debut)) {
            throw new ChargementAnnuleException();
        }
    }

    public function demandeeDepuis(float $moment): bool
    {
        return ($this->lire(self::CLE_DEMANDE) ?? 0.0) >= $moment;
    }

    public function demander(): void
    {
        $this->ecrire(self::CLE_DEMANDE);
    }

    public function demandeeLe(): ?int
    {
        return ($t = $this->lire(self::CLE_DEMANDE)) !== null ? (int) $t : null;
    }

    /** Les chargements terminés jusqu'ici ne sont plus listés. Rien n'est supprimé en base. */
    public function effacerHistorique(): void
    {
        $this->ecrire(self::CLE_HISTORIQUE);
    }

    public function historiqueEffaceLe(): ?int
    {
        return ($t = $this->lire(self::CLE_HISTORIQUE)) !== null ? (int) $t : null;
    }

    private function lire(string $cle): ?float
    {
        $item = $this->pool->getItem($cle);

        return $item->isHit() ? (float) $item->get() : null;
    }

    private function ecrire(string $cle): void
    {
        $item = $this->pool->getItem($cle);
        $item->set(microtime(true));
        $item->expiresAfter(self::DUREE);
        $this->pool->save($item);
    }
}
