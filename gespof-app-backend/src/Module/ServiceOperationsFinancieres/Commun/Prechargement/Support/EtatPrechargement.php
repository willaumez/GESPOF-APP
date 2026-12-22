<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Support;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Cache\PruneableInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Lock\LockFactory;

/**
 * État du préchargement SOF, dans le pool `sof.prechargement.etat` (aucune table) :
 *  - la chaîne de cycles (active ou arrêtée, prochain cycle, identifiant) ;
 *  - le registre des plages consultées (topbar) et la dernière plage de chaque utilisateur ;
 *  - par unité (page ou lecture × plage) : en file depuis, dernière synchronisation.
 * Perdre cet état (cache:pool:clear) ne fait rien perdre : le prochain cycle le reconstruit.
 */
final class EtatPrechargement
{
    private const CLE_CHAINE = 'chaine';
    private const CLE_PLAGES = 'plages';
    private const DUREE_PLAGE_UTILISATEUR = 30 * 86400;
    private const DUREE_UNITE = 7 * 86400;

    public function __construct(
        #[Autowire(service: 'sof.prechargement.etat')]
        private readonly CacheItemPoolInterface $pool,
        #[Autowire(service: 'sof.lock.factory')]
        private readonly LockFactory $verrous,
    ) {
    }

    /**
     * @return array{id?: string|null, statut?: string, motif?: string|null, jusqua?: int|null, prochain?: int|null, dernier_cycle?: int|null, sessions?: int, plages?: list<array<string, mixed>>}
     */
    public function chaine(): array
    {
        $valeur = $this->lire(self::CLE_CHAINE);

        return \is_array($valeur) ? $valeur : [];
    }

    /**
     * @param array<string, mixed> $chaine
     */
    public function enregistrerChaine(array $chaine): void
    {
        $this->ecrire(self::CLE_CHAINE, $chaine, null);
    }

    /**
     * @return array<string, array{debut: string, fin: string, vue_le: int, precharge_le?: int|null}>
     */
    public function plages(): array
    {
        $valeur = $this->lire(self::CLE_PLAGES);

        return \is_array($valeur) ? $valeur : [];
    }

    /**
     * Modifie le registre des plages sous verrou (plusieurs php-cgi et workers l'écrivent).
     *
     * @param callable(array<string, array{debut: string, fin: string, vue_le: int, precharge_le?: int|null}>): array<string, array{debut: string, fin: string, vue_le: int, precharge_le?: int|null}> $modification
     */
    public function modifierPlages(callable $modification): void
    {
        $verrou = $this->verrous->createLock('sof_prechargement_plages', 10.0);
        $verrou->acquire(true);
        try {
            $this->ecrire(self::CLE_PLAGES, $modification($this->plages()), null);
        } finally {
            $verrou->release();
        }
    }

    /**
     * @return array{debut: string, fin: string}|null
     */
    public function dernierePlageUtilisateur(int $utilisateurId): ?array
    {
        $valeur = $this->lire('plage_utilisateur.'.$utilisateurId);

        return \is_array($valeur) && isset($valeur['debut'], $valeur['fin'])
            ? ['debut' => (string) $valeur['debut'], 'fin' => (string) $valeur['fin']]
            : null;
    }

    public function noterPlageUtilisateur(int $utilisateurId, string $debut, string $fin): void
    {
        $actuelle = $this->dernierePlageUtilisateur($utilisateurId);
        if ($actuelle === ['debut' => $debut, 'fin' => $fin]) {
            return;
        }
        $this->ecrire('plage_utilisateur.'.$utilisateurId, ['debut' => $debut, 'fin' => $fin], self::DUREE_PLAGE_UTILISATEUR);
    }

    public static function cleUnite(string $type, string $code, string $debut, string $fin): string
    {
        return sprintf('unite.%s.%s.%s.%s', $type, $code, str_replace('-', '', $debut), str_replace('-', '', $fin));
    }

    /**
     * @return array{en_file_depuis?: int|null, derniere?: array<string, mixed>|null}|null
     */
    public function unite(string $cle): ?array
    {
        $valeur = $this->lire($cle);

        return \is_array($valeur) ? $valeur : null;
    }

    public function marquerEnFile(string $cle, int $maintenant): void
    {
        $unite = $this->unite($cle) ?? [];
        $unite['en_file_depuis'] = $maintenant;
        $this->ecrire($cle, $unite, self::DUREE_UNITE);
    }

    /** Chargement annulé avant d'avoir commencé : la dernière synchronisation reste connue. */
    public function retirerDeLaFile(string $cle): void
    {
        $unite = $this->unite($cle) ?? [];
        $unite['en_file_depuis'] = null;
        $this->ecrire($cle, $unite, self::DUREE_UNITE);
    }

    /**
     * @param array<string, mixed> $resultat statut, message, ecarts, le, duree…
     */
    public function terminerUnite(string $cle, array $resultat): void
    {
        $unite = $this->unite($cle) ?? [];
        $unite['en_file_depuis'] = null;
        $unite['derniere'] = $resultat;
        $this->ecrire($cle, $unite, self::DUREE_UNITE);
    }

    public function purger(): bool
    {
        return $this->pool instanceof PruneableInterface && $this->pool->prune();
    }

    private function lire(string $cle): mixed
    {
        $item = $this->pool->getItem($cle);

        return $item->isHit() ? $item->get() : null;
    }

    private function ecrire(string $cle, mixed $valeur, ?int $duree): void
    {
        $item = $this->pool->getItem($cle);
        $item->set($valeur);
        $item->expiresAfter($duree);
        $this->pool->save($item);
    }
}
