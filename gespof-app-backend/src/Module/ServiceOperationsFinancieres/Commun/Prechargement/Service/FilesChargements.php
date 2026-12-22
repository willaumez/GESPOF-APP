<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\Messenger\Exception\MessageDecodingFailedException;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/** Messages des files de chargement SOF (table messenger_messages). Un message terminé en sort. */
final class FilesChargements
{
    /** @var array<string, string> */
    public const LIBELLES = [
        PrechargementSofService::FILE_PRIORITAIRE => 'Période choisie (prioritaire)',
        'sof_prechargement' => 'Cycle automatique (toutes les 30 min)',
        'sof_page_active' => 'Page ouverte (worker réservé)',
        'sof_long' => 'Actualiser et productions',
    ];
    private const MESSAGES_MAX = 500;

    public function __construct(
        private readonly Connection $connexion,
        private readonly WorkerVivantMiddleware $vivant,
        private readonly ClockInterface $horloge,
    ) {
    }

    /**
     * `perdu` : pris par un worker qui n'existe plus.
     *
     * @return list<array{id: int, file: string, contenu: object|null, disponible_le: int, pris_le: int|null, perdu: bool}>
     */
    public function lister(): array
    {
        $lignes = $this->connexion->fetchAllAssociative(
            'SELECT id, body, queue_name, available_at, delivered_at FROM messenger_messages
             WHERE queue_name IN (:files) ORDER BY id LIMIT '.self::MESSAGES_MAX,
            ['files' => array_keys(self::LIBELLES)],
            ['files' => ArrayParameterType::STRING],
        );
        $serialiseur = new PhpSerializer();
        // Messenger écrit ses dates en UTC, quel que soit le fuseau de l'application.
        $utc = new \DateTimeZone('UTC');

        $maintenant = $this->horloge->now()->getTimestamp();

        return array_map(function (array $l) use ($serialiseur, $utc, $maintenant): array {
            try {
                $contenu = $serialiseur->decode(['body' => (string) $l['body']])->getMessage();
            } catch (MessageDecodingFailedException) {
                $contenu = null;
            }

            $prisLe = $l['delivered_at'] !== null ? (new \DateTimeImmutable((string) $l['delivered_at'], $utc))->getTimestamp() : null;

            return [
                'id' => (int) $l['id'],
                'file' => (string) $l['queue_name'],
                'contenu' => $contenu,
                'disponible_le' => (new \DateTimeImmutable((string) $l['available_at'], $utc))->getTimestamp(),
                'pris_le' => $prisLe,
                'perdu' => $prisLe !== null && $this->vivant->estAbandonne((int) $l['id'], $prisLe, $maintenant),
            ];
        }, $lignes);
    }

    /**
     * Retire un message de sa file. $priseAttendue : état lu par lister() ; false si un worker l'a
     * pris ou terminé entre-temps.
     */
    public function retirer(int $id, bool $priseAttendue): bool
    {
        return $this->connexion->executeStatement(
            'DELETE FROM messenger_messages WHERE id = :id AND delivered_at IS '.($priseAttendue ? 'NOT NULL' : 'NULL'),
            ['id' => $id],
        ) === 1;
    }
}
