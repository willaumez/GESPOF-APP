<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Support\Analyses;

/**
 * Index code SROT → montants mensuels (unité = millions FCFA pour affichage analyses).
 *
 * @phpstan-type MoisMap array<int, string>
 */
final class AnalyseMontantIndex
{
    /** @param array<string, MoisMap> $parCode */
    public function __construct(
        private array $parCode = [],
        /** @var array<string, string> */
        private array $lfi = [],
        /** @var array<string, string> */
        private array $lfr = [],
        /** @var array<string, MoisMap> */
        private array $n1 = [],
        /** @var array<string, MoisMap> */
        private array $previsions = [],
        /** @var array<string, MoisMap> */
        private array $exceptionnelles = [],
    ) {
    }

    public static function depuisCsv51(string $chemin): self
    {
        $idx = new self();
        if (!is_file($chemin)) {
            return $idx;
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return $idx;
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            if (strtoupper(trim((string) ($row[0] ?? ''))) !== 'RECETTE') {
                continue;
            }
            $code = trim((string) ($row[2] ?? ''));
            if ($code === '') {
                continue;
            }
            for ($m = 1; $m <= 12; ++$m) {
                $v = self::num($row[3 + $m] ?? '0');
                $idx->parCode[$code][$m] = bcadd($idx->parCode[$code][$m] ?? '0', $v, 6);
            }
        }
        fclose($fh);

        return $idx;
    }

    /**
     * @param array<string, array<int, string>> $parCodeFcfa montants en FCFA
     */
    public static function depuisFcfa(array $parCodeFcfa, array $lfi = [], array $lfr = [], array $n1 = []): self
    {
        $idx = new self();
        foreach ($parCodeFcfa as $code => $mois) {
            foreach ($mois as $m => $v) {
                $idx->parCode[(string) $code][(int) $m] = bcdiv((string) $v, '1000000', 6);
            }
        }
        foreach ($lfi as $code => $v) {
            $idx->lfi[(string) $code] = bcdiv((string) $v, '1000000', 6);
        }
        foreach ($lfr as $code => $v) {
            $idx->lfr[(string) $code] = bcdiv((string) $v, '1000000', 6);
        }
        foreach ($n1 as $code => $mois) {
            foreach ($mois as $m => $v) {
                $idx->n1[(string) $code][(int) $m] = bcdiv((string) $v, '1000000', 6);
            }
        }

        return $idx;
    }

    public function avecLfiTotale(string $millions): self
    {
        $this->lfi['__TOTAL__'] = $millions;

        return $this;
    }

    public function mois(string $code, int $mois): string
    {
        return $this->parCode[$code][$mois] ?? '0';
    }

    public function cumul(string $code, int $jusquaMois): string
    {
        $s = '0';
        for ($m = 1; $m <= $jusquaMois; ++$m) {
            $s = bcadd($s, $this->mois($code, $m), 6);
        }

        return $s;
    }

    /**
     * @param list<string> $codes
     */
    public function cumulCodes(array $codes, int $jusquaMois): string
    {
        $s = '0';
        foreach ($codes as $c) {
            $s = bcadd($s, $this->cumul($c, $jusquaMois), 6);
        }

        return $s;
    }

    /**
     * @param list<string> $codes
     */
    public function moisCodes(array $codes, int $mois): string
    {
        $s = '0';
        foreach ($codes as $c) {
            $s = bcadd($s, $this->mois($c, $mois), 6);
        }

        return $s;
    }

    public function lfi(string $code): string
    {
        return $this->lfi[$code] ?? '0';
    }

    public function lfr(string $code): string
    {
        return $this->lfr[$code] ?? '0';
    }

    public function loiRetenue(string $code): string
    {
        $lfr = $this->lfr($code);
        if (bccomp($lfr, '0', 6) !== 0) {
            return $lfr;
        }

        return $this->lfi($code);
    }

    public function aLfrPubliee(): bool
    {
        foreach ($this->lfr as $v) {
            if (bccomp($v, '0', 6) !== 0) {
                return true;
            }
        }

        return false;
    }

    public function n1Cumul(string $code, int $mois): string
    {
        $s = '0';
        for ($m = 1; $m <= $mois; ++$m) {
            $s = bcadd($s, $this->n1[$code][$m] ?? '0', 6);
        }

        return $s;
    }

    /**
     * @param list<string> $codes
     */
    public function n1CumulCodes(array $codes, int $mois): string
    {
        $s = '0';
        foreach ($codes as $c) {
            $s = bcadd($s, $this->n1Cumul($c, $mois), 6);
        }

        return $s;
    }

    public function exceptionnelle(string $code, int $mois): string
    {
        return $this->exceptionnelles[$code][$mois] ?? '0';
    }

    public function setExceptionnelle(string $code, int $mois, string $millions): void
    {
        $this->exceptionnelles[$code][$mois] = $millions;
    }

    /**
     * Pose un cumul N-1 entièrement sur le mois M (pour tests / référence).
     */
    public function setN1Mois(string $code, int $mois, string $millions): void
    {
        $this->n1[$code][$mois] = $millions;
    }

    /**
     * Remplace le montant mensuel d'un code (millions) — utile pour affectées / taux.
     */
    public function setMois(string $code, int $mois, string $millions): void
    {
        $this->parCode[$code][$mois] = $millions;
    }

    public function prevision(string $code, int $mois): string
    {
        return $this->previsions[$code][$mois] ?? '0';
    }

    /**
     * @return array<string, MoisMap>
     */
    public function tousCodes(): array
    {
        return $this->parCode;
    }

    private static function num(mixed $v): string
    {
        $s = str_replace([' ', ','], ['', '.'], trim((string) $v));
        if ($s === '' || !preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return '0';
        }

        return bcadd($s, '0', 6);
    }
}
