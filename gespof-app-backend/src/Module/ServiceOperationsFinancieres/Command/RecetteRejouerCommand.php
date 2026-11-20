<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Service\Recette\RecetteRejouerService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:recette:rejouer',
    description: 'Lot 16 — rejoue la recette SOF (migrations, reprises, imports, comparaison classeur).',
)]
final class RecetteRejouerCommand extends Command
{
    public function __construct(
        private readonly RecetteRejouerService $recetteRejouerService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('exercice', null, InputOption::VALUE_REQUIRED, 'Exercice', '2025')
            ->addOption('jusqu-a', null, InputOption::VALUE_REQUIRED, 'Mois inclus (1-12)', '11')
            ->addOption('base', null, InputOption::VALUE_REQUIRED, 'Nom logique de la base (doc)', 'recette')
            ->addOption('mode', null, InputOption::VALUE_REQUIRED, 'criteres|complet', 'criteres')
            ->addOption('avec-migrations', null, InputOption::VALUE_NONE, 'Exécute doctrine:migrations:migrate avant la comparaison')
            ->addOption('avec-reprises', null, InputOption::VALUE_NONE, 'Lance les reprises de référentiels');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $exercice = (int) $input->getOption('exercice');
        $jusquA = (int) $input->getOption('jusqu-a');
        $mode = (string) $input->getOption('mode');
        $base = (string) $input->getOption('base');
        $app = $this->getApplication();

        $io->title(sprintf('Recette SOF %d jusqu\'à %02d (base=%s, mode=%s)', $exercice, $jusquA, $base, $mode));

        if ($input->getOption('avec-migrations') && $app !== null) {
            $io->section('Migrations');
            $code = $app->find('doctrine:migrations:migrate')->run(
                new ArrayInput(['--no-interaction' => true]),
                $output,
            );
            if ($code !== 0) {
                $io->error('Migrations en échec.');

                return Command::FAILURE;
            }
        }

        if (($input->getOption('avec-reprises') || $mode === 'complet') && $app !== null) {
            $io->section('Reprises référentiels');
            foreach ([
                ['sof:referentiel:parametrable:reprendre', ['--listes' => true]],
                ['sof:referentiel:reprendre', ['nom' => 'nomenclature-recettes']],
                ['sof:referentiel:reprendre', ['nom' => 'nomenclature-depenses']],
            ] as [$name, $args]) {
                $io->text($name);
                try {
                    $app->find($name)->run(new ArrayInput($args), $output);
                } catch (\Throwable $e) {
                    $io->warning($e->getMessage());
                }
            }
        }

        $res = $this->recetteRejouerService->rejouer($exercice, $jusquA, $mode);

        $io->section('Résultat');
        $io->listing($res['etapes']);
        $io->table(
            ['OK', 'Acceptés', 'Non acceptés', 'Durée (s)'],
            [[
                (string) $res['resume']['nb_ok'],
                (string) $res['resume']['nb_acceptes'],
                (string) $res['resume']['nb_non_acceptes'],
                (string) $res['duree_sec'],
            ]],
        );
        $io->text('Rapport : '.$res['rapport_path']);
        $io->text('Écarts  : '.$res['ecarts_path']);

        if (!$res['ok']) {
            $io->error('Écarts non acceptés — voir ecarts.csv');

            return Command::FAILURE;
        }

        $io->success('Recette verte.');

        return Command::SUCCESS;
    }
}
