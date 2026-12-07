<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Periode\Service\ExerciceClotureOuvertureService;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:exercice:cloturer',
    description: 'Lot 17 — clôture un exercice (exige décembre publié, sauf --provisoire).',
)]
final class ExerciceCloturerCommand extends Command
{
    public function __construct(
        private readonly ExerciceClotureOuvertureService $service,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('annee', InputArgument::REQUIRED, 'Exercice à clôturer')
            ->addOption('provisoire', null, InputOption::VALUE_NONE, 'Clôture provisoire (bandeau)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $annee = (int) $input->getArgument('annee');
        $provisoire = (bool) $input->getOption('provisoire');

        try {
            $res = $this->service->cloturer($annee, $provisoire);
        } catch (DonneesInvalidesException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Exercice %d clôturé%s (%d périodes verrouillées).',
            $annee,
            $provisoire ? ' (provisoire)' : '',
            $res['periodes_verrouillees'],
        ));
        if ($res['bandeau'] !== null) {
            $io->warning($res['bandeau']);
        }

        return Command::SUCCESS;
    }
}
