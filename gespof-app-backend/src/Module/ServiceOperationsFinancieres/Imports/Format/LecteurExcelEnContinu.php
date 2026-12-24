<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Shared\Exception\DonneesInvalidesException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Reader\CSV\Options as OptionsCsv;
use OpenSpout\Reader\CSV\Reader as LecteurCsv;
use OpenSpout\Reader\ReaderInterface;
use OpenSpout\Reader\SheetInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyFactoryInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\CachingStrategyInterface;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\FileBasedStrategy;
use OpenSpout\Reader\XLSX\Manager\SharedStringsCaching\InMemoryStrategy;
use OpenSpout\Reader\XLSX\Options as OptionsXlsx;
use OpenSpout\Reader\XLSX\Reader as LecteurXlsx;
use PhpOffice\PhpSpreadsheet\Cell\Cell as CellulePhpSpreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lecture ligne par ligne d'un fichier d'import (xlsx, csv avec OpenSpout ; xls, que OpenSpout ne lit
 * pas, avec PhpSpreadsheet) : la mémoire ne dépend pas de la taille du fichier.
 *
 * Les valeurs sont les valeurs brutes des cellules, pas leur affichage : texte, entier, décimal,
 * booléen ou null ; une formule donne sa valeur calculée ; une date typée donne « AAAA-MM-JJ » (avec
 * l'heure si elle n'est pas minuit), jamais un texte qui dépend du format d'affichage (j/m ou m/j).
 * Les lignes vides sont gardées : la clé de chaque ligne est son n° dans la feuille (1 = première).
 */
final class LecteurExcelEnContinu
{
    /** Séparateurs de colonnes reconnus dans un CSV, dans l'ordre de préférence. */
    private const SEPARATEURS_CSV = [';', ',', "\t"];

    /**
     * Textes partagés gardés en mémoire jusqu'à ce nombre (quelques dizaines de Mo au plus). OpenSpout
     * compte 12 Ko par texte et passe sinon sur un cache disque : REGL.xlsx (55 000 textes) se lisait en
     * près de trois minutes au lieu de quelques dizaines de secondes.
     */
    private const TEXTES_PARTAGES_EN_MEMOIRE = 300_000;

    /**
     * Lignes de la feuille active (seule feuille d'un CSV).
     *
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    public function lignes(string $chemin, ?string $extension = null): \Generator
    {
        foreach ($this->feuilles($chemin, $extension) as $feuille) {
            if ($feuille['active']) {
                yield from $feuille['lignes'];

                return;
            }
        }
    }

    /**
     * Toutes les feuilles, dans l'ordre du classeur. Les lignes d'une feuille se lisent avant de passer
     * à la suivante.
     *
     * @return \Generator<int, array{nom: string, index: int, active: bool, lignes: \Generator<int, list<string|int|float|bool|null>>}>
     */
    public function feuilles(string $chemin, ?string $extension = null): \Generator
    {
        $extension = strtolower($extension ?? pathinfo($chemin, PATHINFO_EXTENSION));
        if ($extension === 'xls') {
            yield from $this->feuillesXls($chemin);

            return;
        }

        $lecteur = $this->ouvrir($chemin, $extension);
        try {
            $index = 0;
            foreach ($lecteur->getSheetIterator() as $feuille) {
                yield [
                    'nom' => $feuille->getName(),
                    'index' => $index++,
                    'active' => $feuille->isActive(),
                    'lignes' => $this->lignesFeuille($feuille),
                ];
            }
        } finally {
            $lecteur->close();
        }
    }

    /**
     * Valeur brute d'une cellule OpenSpout (voir la description de la classe).
     */
    public static function valeur(Cell $cellule): string|int|float|bool|null
    {
        if ($cellule instanceof Cell\ErrorCell) {
            return null;
        }
        $valeur = $cellule instanceof Cell\FormulaCell ? $cellule->getComputedValue() : $cellule->getValue();

        return match (true) {
            $valeur instanceof \DateTimeInterface => self::dateIso($valeur),
            $valeur instanceof \DateInterval => $valeur->format('%H:%I:%S'),
            \is_array($valeur) => null,
            default => $valeur,
        };
    }

    /**
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    private function lignesFeuille(SheetInterface $feuille): \Generator
    {
        $numero = 0;
        foreach ($feuille->getRowIterator() as $ligne) {
            ++$numero;
            yield $numero => array_map(self::valeur(...), $ligne->cells);
        }
    }

    /**
     * @return ReaderInterface<SheetInterface>
     */
    private function ouvrir(string $chemin, string $extension): ReaderInterface
    {
        try {
            if ($extension === 'csv' || $extension === 'txt') {
                $lecteur = new LecteurCsv(new OptionsCsv(SHOULD_PRESERVE_EMPTY_ROWS: true, FIELD_DELIMITER: $this->separateurCsv($chemin)));
            } else {
                $lecteur = new LecteurXlsx(new OptionsXlsx(SHOULD_PRESERVE_EMPTY_ROWS: true), self::cacheTextesPartages());
            }
            $lecteur->open($chemin);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Impossible de lire le fichier : '.$e->getMessage());
        }

        return $lecteur;
    }

    private static function cacheTextesPartages(): CachingStrategyFactoryInterface
    {
        return new class(self::TEXTES_PARTAGES_EN_MEMOIRE) implements CachingStrategyFactoryInterface {
            public function __construct(private readonly int $plafond)
            {
            }

            public function createBestCachingStrategy(?int $sharedStringsUniqueCount, string $tempFolder): CachingStrategyInterface
            {
                return $sharedStringsUniqueCount !== null && $sharedStringsUniqueCount <= $this->plafond
                    ? new InMemoryStrategy($sharedStringsUniqueCount)
                    : new FileBasedStrategy($tempFolder, 10_000);
            }
        };
    }

    /** Séparateur le plus fréquent de la première ligne non vide. */
    private function separateurCsv(string $chemin): string
    {
        $flux = @fopen($chemin, 'rb');
        if ($flux === false) {
            throw new DonneesInvalidesException('Impossible de lire le fichier CSV.');
        }
        try {
            while (($ligne = fgets($flux)) !== false) {
                if (trim($ligne) === '') {
                    continue;
                }
                $comptes = array_map(static fn (string $s): int => substr_count($ligne, $s), self::SEPARATEURS_CSV);

                return max($comptes) > 0 ? self::SEPARATEURS_CSV[array_search(max($comptes), $comptes, true)] : ',';
            }
        } finally {
            fclose($flux);
        }

        return ',';
    }

    /**
     * Ancien format .xls : PhpSpreadsheet charge la feuille (fichiers anciens, petits), valeurs brutes.
     *
     * @return \Generator<int, array{nom: string, index: int, active: bool, lignes: \Generator<int, list<string|int|float|bool|null>>}>
     */
    private function feuillesXls(string $chemin): \Generator
    {
        try {
            $classeur = IOFactory::load($chemin);
        } catch (\Throwable $e) {
            throw new DonneesInvalidesException('Impossible de lire le fichier Excel : '.$e->getMessage());
        }
        $active = $classeur->getActiveSheetIndex();
        foreach ($classeur->getAllSheets() as $index => $feuille) {
            yield ['nom' => $feuille->getTitle(), 'index' => $index, 'active' => $index === $active, 'lignes' => self::lignesXls($feuille)];
        }
    }

    /**
     * @return \Generator<int, list<string|int|float|bool|null>>
     */
    private static function lignesXls(Worksheet $feuille): \Generator
    {
        foreach ($feuille->getRowIterator() as $numero => $ligne) {
            $valeurs = [];
            foreach ($ligne->getCellIterator() as $cellule) {
                $valeurs[] = self::valeurXls($cellule);
            }
            yield $numero => $valeurs;
        }
    }

    private static function valeurXls(CellulePhpSpreadsheet $cellule): string|int|float|bool|null
    {
        try {
            $valeur = $cellule->getCalculatedValue();
        } catch (\Throwable) {
            $valeur = $cellule->getOldCalculatedValue();
        }
        if (is_numeric($valeur) && DateExcel::isDateTime($cellule)) {
            return self::dateIso(DateExcel::excelToDateTimeObject((float) $valeur));
        }

        return \is_scalar($valeur) || $valeur === null ? $valeur : (string) $valeur;
    }

    private static function dateIso(\DateTimeInterface $date): string
    {
        return $date->format('H:i:s') === '00:00:00' ? $date->format('Y-m-d') : $date->format('Y-m-d H:i:s');
    }
}
