<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use App\Module\ServiceOperationsFinancieres\Message\CyclePrechargementSofMessage;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:prechargement:lancer',
    description: 'Exécute un cycle de préchargement SOF maintenant (les synchronisations partent sur les workers sof_prechargement).',
)]
final class LancerPrechargementCommand extends Command
{
    public function __construct(
        private readonly PrechargementSofService $prechargement,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'Début de plage AAAA-MM-JJ (sinon : plages actives)')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'Fin de plage AAAA-MM-JJ');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $debut = $input->getOption('debut');
        $fin = $input->getOption('fin');
        if (($debut === null) !== ($fin === null)) {
            $io->error('Indiquez --debut et --fin ensemble.');

            return Command::INVALID;
        }

        $resultat = $this->prechargement->executerCycle(new CyclePrechargementSofMessage(
            \is_string($debut) ? $debut : null,
            \is_string($fin) ? $fin : null,
            CyclePrechargementSofMessage::MANUEL,
        ));

        $io->definitionList(
            ['Statut' => $resultat['statut']],
            ['Sessions SOF actives' => (string) $resultat['sessions']],
            ['Messages envoyés' => (string) $resultat['envoyes']],
        );
        foreach ($resultat['plages'] as $p) {
            $io->writeln(sprintf(
                ' - %s → %s · période %s · %s · %d envoi(s)',
                $p['debut'],
                $p['fin'],
                $p['periode'],
                $p['pages_ecrites'] ? 'pages écrites' : 'lectures seules',
                $p['envoyes'],
            ));
        }

        return Command::SUCCESS;
    }
}
