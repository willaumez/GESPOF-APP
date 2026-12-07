<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Shared\Config\AppConfig;
use Symfony\Component\Process\Process;

/**
 * Lance plusieurs commandes console en parallèle (workers OS) pour les lectures Oracle.
 */
final class OracleExtractionParallele
{
    public function __construct(
        private readonly AppConfig $appConfig,
    ) {
    }

    /**
     * @param list<list<string>> $consoleArgvs arguments après bin/console
     */
    public function executer(array $consoleArgvs): void
    {
        $jobs = array_values(array_filter(
            $consoleArgvs,
            static fn (array $argv): bool => $argv !== [],
        ));
        if ($jobs === []) {
            return;
        }

        if (\count($jobs) === 1) {
            $this->lancer($jobs[0])->mustRun();

            return;
        }

        $processus = [];
        foreach ($jobs as $argv) {
            $p = $this->lancer($argv);
            $p->start();
            $processus[] = $p;
        }

        $erreurs = [];
        foreach ($processus as $p) {
            $p->wait();
            if ($p->getExitCode() !== 0) {
                $msg = trim($p->getErrorOutput()."\n".$p->getOutput());
                $erreurs[] = $msg !== '' ? $msg : ('exit '.$p->getExitCode());
            }
        }

        if ($erreurs !== []) {
            throw new \RuntimeException('Extraction Oracle parallèle : '.implode(' | ', $erreurs));
        }
    }

    /**
     * @param list<string> $argv
     */
    private function lancer(array $argv): Process
    {
        $dir = $this->appConfig->projectDir();
        $cmd = [PHP_BINARY, $dir.\DIRECTORY_SEPARATOR.'bin'.\DIRECTORY_SEPARATOR.'console', ...$argv, '--no-interaction'];
        $p = new Process($cmd, $dir, null, null, 600);
        $p->setTimeout(600);

        return $p;
    }
}
