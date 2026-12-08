<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Module\ServiceOperationsFinancieres\Commun\Prechargement\Service\PrechargementSofService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'sof:prechargement:etat',
    description: 'Affiche l\'état du préchargement SOF (chaîne de cycles, plages, dernières synchronisations).',
)]
final class EtatPrechargementCommand extends Command
{
    public function __construct(
        private readonly PrechargementSofService $prechargement,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $etat = $this->prechargement->etat();
        $chaine = $etat['chaine'];
        $heure = static fn (mixed $ts): string => \is_int($ts) ? date('d/m H:i:s', $ts) : '—';

        $io->section('Chaîne de cycles');
        $io->definitionList(
            ['Statut' => (string) ($chaine['statut'] ?? 'jamais démarrée').(isset($chaine['motif']) && $chaine['motif'] ? ' ('.$chaine['motif'].')' : '')],
            ['Dernier cycle' => $heure($chaine['dernier_cycle'] ?? null)],
            ['Prochain cycle' => $heure($chaine['prochain'] ?? null)],
            ['Sessions SOF actives' => (string) $etat['sessions']],
        );

        $io->section('Plages consultées');
        $lignes = [];
        foreach ($etat['plages'] as $p) {
            $lignes[] = [$p['debut'], $p['fin'], $heure($p['vue_le'] ?? null), $heure($p['precharge_le'] ?? null)];
        }
        $io->table(['Début', 'Fin', 'Vue le', 'Préchargée le'], $lignes);

        $io->section('Synchronisations');
        $lignes = [];
        foreach ($etat['unites'] as $u) {
            $derniere = $u['unite']['derniere'] ?? null;
            $enFile = $u['unite']['en_file_depuis'] ?? null;
            if ($derniere === null && $enFile === null) {
                continue;
            }
            $lignes[] = [
                $u['type'],
                $u['code'],
                $u['debut'].' → '.$u['fin'],
                $enFile !== null ? 'en file depuis '.$heure($enFile) : (string) ($derniere['statut'] ?? ''),
                $heure($derniere['le'] ?? null),
                isset($derniere['duree']) ? $derniere['duree'].' s' : '',
                mb_strimwidth((string) ($derniere['message'] ?? ''), 0, 70, '…'),
            ];
        }
        $io->table(['Type', 'Code', 'Plage', 'Statut', 'Le', 'Durée', 'Message'], $lignes);

        return Command::SUCCESS;
    }
}
