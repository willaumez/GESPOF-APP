<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceClotureOuvertureService;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:exercice:ouvrir',
    description: 'Lot 17 — ouvre N+1 depuis l\'exercice source (12 périodes, N1, assistant).',
)]
final class ExerciceOuvrirCommand extends Command
{
    public function __construct(
        private readonly ExerciceClotureOuvertureService $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('annee_source', InputArgument::REQUIRED, 'Exercice N à partir duquel ouvrir N+1');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $annee = (int) $input->getArgument('annee_source');

        try {
            $res = $this->service->ouvrir($annee);
        } catch (DonneesInvalidesException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Exercice %d ouvert · %d mois ouvert · @annee2=%d · topbar %s',
            $res['exercice']['annee'],
            $res['periodes_creees'],
            $res['annee2'],
            $res['topbar_cible'],
        ));
        $io->table(
            ['Code', 'Libellé', 'État'],
            array_map(
                static fn (array $r): array => [$r['code'], $r['libelle'], $r['etat']],
                $res['assistant']['referentiels'],
            ),
        );

        return Command::SUCCESS;
    }
}
