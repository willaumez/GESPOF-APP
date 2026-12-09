<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Depenses\EventListener;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Commun\Page\Repository\PageSnapshotRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Event\TableFlechagePubliee;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Après la publication d'une version de règles de fléchage : les pages calculées avec les règles
 * (Dépenses automatisées, Exécution des dépenses) dont la plage finit à partir de la date d'effet
 * sont retirées de sof_page_snapshot. Elles sont recalculées à la prochaine lecture depuis les
 * instantanés Oracle en base, puis par la synchronisation de fond.
 *
 * Rien n'est recalculé ici : les lignes fléchées (ligne_flechee) des périodes ouvertes restent
 * à recalculer à la main (GET …/regles-flechage/impact, bouton « Recalculer ») ; les périodes
 * clôturées ne sont jamais recalculées automatiquement.
 */
#[AsEventListener(event: TableFlechagePubliee::class)]
final class InvalidationFlechageListener
{
    /** Pages dont le contenu dépend des règles de fléchage. */
    public const PAGES = [
        SofPageOracleCatalogue::DEPENSES_ORDONNANCES,
        SofPageOracleCatalogue::DEPENSES_AVANCES,
        SofPageOracleCatalogue::DEPENSES_CDEL,
        SofPageOracleCatalogue::DEPENSES_CORRESPONDANTS,
        SofPageOracleCatalogue::EXECUTION_DEPENSES,
    ];

    public function __construct(
        private readonly PageSnapshotRepository $pageSnapshotRepository,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(TableFlechagePubliee $evenement): void
    {
        $retirees = $this->pageSnapshotRepository->supprimerPagesDepuis(self::PAGES, $evenement->dateEffet);

        $this->logger->info('Règles de fléchage publiées : pages recalculées à la prochaine lecture.', [
            'table' => $evenement->table,
            'version' => $evenement->numero,
            'date_effet' => $evenement->dateEffet->format('Y-m-d'),
            'pages_retirees' => $retirees,
        ]);
    }
}
