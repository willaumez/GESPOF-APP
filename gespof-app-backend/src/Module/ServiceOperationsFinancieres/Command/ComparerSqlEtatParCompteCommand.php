<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Command;

use App\Shared\ExternalSource\DatabaseReader;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Compare Oracle : SQL baseline vs optimisé (états par compte pétrole).
 *
 *   php bin/console sof:extraction:comparer-sql-etat-compte --debut=01/03/2022 --fin=31/03/2022
 */
#[AsCommand(
    name: 'sof:extraction:comparer-sql-etat-compte',
    description: 'Vérifie que le SQL état-par-compte optimisé renvoie les mêmes lignes que le baseline',
)]
final class ComparerSqlEtatParCompteCommand extends Command
{
    public function __construct(
        private readonly DatabaseReader $databaseReader,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('debut', null, InputOption::VALUE_REQUIRED, 'DD/MM/YYYY', '01/03/2022')
            ->addOption('fin', null, InputOption::VALUE_REQUIRED, 'DD/MM/YYYY', '31/03/2022')
            ->addOption('requete', null, InputOption::VALUE_REQUIRED, '1, 2 ou all', 'all');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $debut = (string) $input->getOption('debut');
        $fin = (string) $input->getOption('fin');
        $choix = strtolower((string) $input->getOption('requete'));

        $dir = dirname(__DIR__).DIRECTORY_SEPARATOR.'Sql'.DIRECTORY_SEPARATOR;
        $baseline = $this->chargerRequetes(
            $dir.'model-automatise-recettes-petroliere-etat-par-compte.baseline.sql',
            3,
        );
        $actuel = $this->chargerRequetes(
            $dir.'model-automatise-recettes-petroliere-etat-par-compte.sql',
            3,
        );

        $indices = match ($choix) {
            '1' => [0],
            '2' => [1],
            '3' => [2],
            default => [0, 1],
        };

        $io->title('Comparaison SQL état-par-compte (baseline vs optimisé)');
        $io->text(sprintf('Période %s → %s', $debut, $fin));

        $ok = true;
        foreach ($indices as $i) {
            if ($i === 2) {
                $io->warning('Requête 3 (détail une ref) ignorée ici — pas de :ref_etax fourni.');
                continue;
            }

            $lib = sprintf('Requête %d', $i + 1);
            $params = ['date_debut' => $debut, 'date_fin' => $fin];

            $io->section($lib.' — baseline');
            $t0 = microtime(true);
            $lignesB = $this->databaseReader->executeQuery($baseline[$i], $params);
            $msB = (int) round((microtime(true) - $t0) * 1000);
            $io->text(sprintf('%d ligne(s) en %d ms', \count($lignesB), $msB));

            $io->section($lib.' — optimisé');
            $t1 = microtime(true);
            $lignesA = $this->databaseReader->executeQuery($actuel[$i], $params);
            $msA = (int) round((microtime(true) - $t1) * 1000);
            $io->text(sprintf('%d ligne(s) en %d ms', \count($lignesA), $msA));

            $fpB = $this->empreinte($lignesB);
            $fpA = $this->empreinte($lignesA);
            if ($fpB === $fpA) {
                $io->success(sprintf(
                    '%s : IDENTIQUE (%d lignes, gain %d ms)',
                    $lib,
                    \count($lignesA),
                    $msB - $msA,
                ));
            } else {
                $ok = false;
                $io->error(sprintf(
                    '%s : DIFFÉRENT — baseline %d / optimisé %d — empreintes %s vs %s',
                    $lib,
                    \count($lignesB),
                    \count($lignesA),
                    substr($fpB, 0, 12),
                    substr($fpA, 0, 12),
                ));
                $this->afficherEcart($io, $lignesB, $lignesA);
            }
        }

        return $ok ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @return list<string>
     */
    private function chargerRequetes(string $chemin, int $attendu): array
    {
        $contenu = file_get_contents($chemin);
        if ($contenu === false) {
            throw new \RuntimeException('Fichier SQL introuvable : '.$chemin);
        }

        $lignes = preg_split('/\R/', $contenu) ?: [];
        $gardees = [];
        foreach ($lignes as $ligne) {
            $trim = ltrim($ligne);
            if ($trim === '' || str_starts_with($trim, '--')) {
                continue;
            }
            $gardees[] = $ligne;
        }
        $sql = rtrim(implode("\n", $gardees), " \t\n\r;");
        $parties = array_values(array_filter(
            array_map('trim', explode(';', $sql)),
            static fn (string $p): bool => $p !== '',
        ));
        if (\count($parties) !== $attendu) {
            throw new \RuntimeException(sprintf(
                '%s : attendu %d requête(s), trouvé %d.',
                basename($chemin),
                $attendu,
                \count($parties),
            ));
        }

        return $parties;
    }

    /**
     * @param list<array<string, mixed>> $lignes
     */
    private function empreinte(array $lignes): string
    {
        $norm = [];
        foreach ($lignes as $ligne) {
            ksort($ligne);
            $parts = [];
            foreach ($ligne as $k => $v) {
                if ($v instanceof \DateTimeInterface) {
                    $v = $v->format('Y-m-d H:i:s');
                } elseif (\is_float($v)) {
                    $v = number_format($v, 6, '.', '');
                } elseif ($v === null) {
                    $v = '';
                } else {
                    $v = trim((string) $v);
                }
                $parts[] = $k.'='.$v;
            }
            $norm[] = implode('|', $parts);
        }
        sort($norm, \SORT_STRING);

        return hash('sha256', implode("\n", $norm));
    }

    /**
     * @param list<array<string, mixed>> $baseline
     * @param list<array<string, mixed>> $actuel
     */
    private function afficherEcart(SymfonyStyle $io, array $baseline, array $actuel): void
    {
        $setB = [];
        foreach ($baseline as $l) {
            $setB[$this->empreinte([$l])] = true;
        }
        $extra = 0;
        foreach ($actuel as $l) {
            if (!isset($setB[$this->empreinte([$l])])) {
                ++$extra;
                if ($extra <= 3) {
                    $io->writeln('  + '.json_encode($l, \JSON_UNESCAPED_UNICODE));
                }
            }
        }
        $setA = [];
        foreach ($actuel as $l) {
            $setA[$this->empreinte([$l])] = true;
        }
        $manquant = 0;
        foreach ($baseline as $l) {
            if (!isset($setA[$this->empreinte([$l])])) {
                ++$manquant;
                if ($manquant <= 3) {
                    $io->writeln('  - '.json_encode($l, \JSON_UNESCAPED_UNICODE));
                }
            }
        }
        $io->text(sprintf('Lignes en plus : %d · en moins : %d', $extra, $manquant));
    }
}
