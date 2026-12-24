<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Support;

use App\Module\ServiceOperationsFinancieres\Commun\TraitementDiffere\ProgressionTraitementDiffere;
use App\Module\ServiceOperationsFinancieres\Entite\Import\AnomalieImport;
use App\Module\ServiceOperationsFinancieres\Entite\Import\LotImport;
use App\Module\ServiceOperationsFinancieres\Enum\StatutLotImport;
use App\Module\ServiceOperationsFinancieres\Imports\Service\LotRemplacementService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Middleware\Debug\DebugDataHolder;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Écriture d'un lot d'import au fil de la lecture du fichier : les lignes acceptées sont insérées par
 * paquets, sans tout garder en mémoire, dans une seule transaction.
 *
 * Le lot est créé au début avec un statut transitoire (ANNULE) que le remplacement des lots précédents
 * ne touche pas, et qu'on ne voit pas hors de la transaction. À la fin seulement, les lots précédents
 * sont remplacés et le nouveau devient actif. Une erreur à mi-chemin annule tout : l'ancien lot reste
 * actif.
 */
final class EcritureLotParPaquets
{
    public const TAILLE_PAQUET = 2000;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LotRemplacementService $lotRemplacementService,
        /**
         * En debug (dev), journal des requêtes du profiler : il garde chaque requête avec ses paramètres,
         * des centaines de Mo pour un gros fichier. Vidé après chaque paquet (en production, il reste vide).
         */
        #[Autowire(service: 'doctrine.debug_data_holder')]
        private readonly ?DebugDataHolder $journalSqlDebug = null,
        /** Avancement affiché par le traitement différé (lignes lues), s'il y en a un. */
        private readonly ?ProgressionTraitementDiffere $progression = null,
    ) {
    }

    /**
     * @param iterable<array<string, mixed>>                     $lignes  lignes acceptées, contrôlées par le service pendant la lecture
     * @param callable(int, list<array<string, mixed>>): int     $inserer insère un paquet dans le lot, rend le nombre de lignes écrites
     * @param callable(int): array{
     *     montant_total: string,
     *     parametres?: array<string, mixed>,
     *     anomalies?: list<array{ligne: int, colonne?: ?string, motif: string}>,
     *     lot_vide?: ?string
     * } $bilan lu après la dernière ligne, avec le nombre de lignes écrites ; « lot_vide » (un motif)
     *   accepte un lot sans ligne, refusé sinon
     *
     * @return array{lot_id: int, nb_lignes: int}
     */
    public function ecrire(LotImport $lot, string $source, iterable $lignes, callable $inserer, callable $bilan): array
    {
        /** @var array{lot_id: int, nb_lignes: int} */
        return $this->em->wrapInTransaction(function () use ($lot, $source, $lignes, $inserer, $bilan): array {
            $lot->setStatut(StatutLotImport::ANNULE);
            $lot->setNbLignes(0);
            $this->em->persist($lot);
            $this->em->flush();
            $id = $lot->getId() ?? throw new DonneesInvalidesException('Échec de création du lot d’import.');

            $paquet = [];
            $lues = 0;
            $ecrites = 0;
            $totalEstime = $this->progression !== null ? $this->lignesDuLotPrecedent($source, $id) : null;
            foreach ($lignes as $ligne) {
                $paquet[] = $ligne;
                ++$lues;
                if (\count($paquet) >= self::TAILLE_PAQUET) {
                    $ecrites += $inserer($id, $paquet);
                    $paquet = [];
                    $this->journalSqlDebug?->reset();
                    $this->progression?->lignesLues($lues, $totalEstime);
                }
            }
            if ($paquet !== []) {
                $ecrites += $inserer($id, $paquet);
            }
            if ($ecrites !== $lues) {
                throw new DonneesInvalidesException(sprintf('Import incomplet : %d ligne(s) attendue(s), %d enregistrée(s).', $lues, $ecrites));
            }

            $resultat = $bilan($ecrites);
            // Refuse un lot vide (sauf motif du service), puis supprime les lots précédents de la source
            // (le nouveau est encore ANNULE).
            $motifLotVide = $ecrites === 0 ? ($resultat['lot_vide'] ?? null) : null;
            $this->lotRemplacementService->remplacerPrecedents($lot->getPeriode(), $source, $ecrites, $motifLotVide !== null, $motifLotVide);
            if ($motifLotVide !== null) {
                $resultat['parametres'] = ($resultat['parametres'] ?? []) + ['lot_vide' => $motifLotVide];
            }

            $lot->setParametres(array_merge($lot->getParametres(), $resultat['parametres'] ?? []));
            $lot->setMontantTotal($resultat['montant_total']);
            $lot->setNbLignes($ecrites);
            $lot->setStatut(StatutLotImport::ACTIF);
            foreach ($resultat['anomalies'] ?? [] as $a) {
                $colonne = $a['colonne'] ?? null;
                $this->em->persist(new AnomalieImport($lot, (int) $a['ligne'], (string) $a['motif'], \is_string($colonne) && $colonne !== '' ? $colonne : null));
            }
            $this->em->flush();

            return ['lot_id' => $id, 'nb_lignes' => $ecrites];
        });
    }

    /** Nombre de lignes du dernier lot actif de la source : repère pour estimer l'avancement. */
    private function lignesDuLotPrecedent(string $source, int $nouveau): ?int
    {
        $n = $this->em->getConnection()->fetchOne(
            "SELECT nb_lignes FROM sof_lot_import WHERE parametres->>'source' = :s AND statut = :actif AND id <> :id ORDER BY id DESC LIMIT 1",
            ['s' => $source, 'actif' => StatutLotImport::ACTIF->value, 'id' => $nouveau],
        );

        return is_numeric($n) && (int) $n > 0 ? (int) $n : null;
    }

    /**
     * Suite d'un générateur déjà avancé (après la recherche des en-têtes) : les lignes qui suivent la
     * ligne courante. Un générateur commencé ne se relit pas avec foreach.
     *
     * @template T
     *
     * @param \Generator<int, T> $lignes
     *
     * @return \Generator<int, T>
     */
    public static function suite(\Generator $lignes): \Generator
    {
        $lignes->next();
        while ($lignes->valid()) {
            yield $lignes->key() => $lignes->current();
            $lignes->next();
        }
    }
}
