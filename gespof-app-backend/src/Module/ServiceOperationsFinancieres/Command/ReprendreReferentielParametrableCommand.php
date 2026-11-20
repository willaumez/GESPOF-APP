<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Service\Parametrable\ReprendreReferentielParametrableService;
use App\Shared\Exception\DonneesInvalidesException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:referentiel:parametrable:reprendre',
    description: 'Reprend les référentiels paramétrables SOF depuis resources/sof/parametrable (idempotent).',
)]
final class ReprendreReferentielParametrableCommand extends Command
{
    public function __construct(
        private readonly ReprendreReferentielParametrableService $reprendreService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dossier', null, InputOption::VALUE_REQUIRED, 'Dossier CSV paramétrable (défaut : resources/sof/parametrable)')
            ->addOption('sans-publication', null, InputOption::VALUE_NONE, 'Charge les données sans publier les versions');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sansPublication = (bool) $input->getOption('sans-publication');
        $dossier = $input->getOption('dossier');

        try {
            $rapport = $this->reprendreService->reprendre(
                $sansPublication,
                $dossier !== null && $dossier !== '' ? (string) $dossier : null,
            );
        } catch (DonneesInvalidesException $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->title(($sansPublication ? '[sans publication] ' : '').'Reprise référentiels paramétrables');
        $io->writeln(sprintf(
            'Créés : %d · Modifiés : %d · Ignorés : %d',
            $rapport['crees'],
            $rapport['modifies'],
            $rapport['ignores'],
        ));

        if ($rapport['tables'] !== []) {
            $io->section('Par table');
            $lignes = [];
            foreach ($rapport['tables'] as $code => $t) {
                $cas = $t['cas'] ?? '—';
                $nr = $t['non_regression'] ?? null;
                if (\is_array($nr)) {
                    $lignes[] = [$code, $cas, $nr['identiques'] ?? 0, $nr['ecarts'] ?? 0, \count($nr['regles_non_couvertes'] ?? [])];
                } else {
                    $lignes[] = [$code, $cas, '—', '—', $t['version'] ?? '—'];
                }
            }
            $io->table(['Table', 'Cas', 'Identiques', 'Écarts', 'Règles non couv. / statut'], $lignes);
        }

        foreach (array_slice($rapport['details'], 0, 30) as $l) {
            $io->writeln('  · '.$l);
        }

        $io->success('Reprise terminée.');

        return Command::SUCCESS;
    }
}