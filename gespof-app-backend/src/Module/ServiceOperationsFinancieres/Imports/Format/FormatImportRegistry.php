<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Extraction\Support\ExtractionRegistry;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatDgiMode;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF1;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF10;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF13;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF4;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF5;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF8;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF14Avant;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF14Bop;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF2;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF3;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF6;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF7;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatF9Rcdd;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatFicheCompte;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGAgios;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGCovid;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGDette;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGFacilites;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGPersonnel;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Formats\FormatGTitres;
use App\Shared\Exception\DonneesInvalidesException;

final class FormatImportRegistry
{
    /** @var array<string, FormatImportDefinition> */
    private array $parCode = [];

    /** @var array<string, string> code source (preset) → code format */
    private array $sourceVersFormat = [];

    public function __construct(
        private readonly ExtractionRegistry $extractionRegistry,
    ) {
        foreach ([
            new FormatF1(),
            new FormatF2(),
            new FormatF3(),
            new FormatF6(),
            new FormatF4(),
            new FormatF5(),
            new FormatF7(),
            new FormatF8(),
            new FormatF9Rcdd(),
            new FormatF10(),
            new FormatF13(),
            new FormatF14Bop(),
            new FormatF14Avant(),
            new FormatDgiMode(),
            new FormatFicheCompte(),
            new FormatGDette(),
            new FormatGTitres(),
            new FormatGFacilites(),
            new FormatGAgios(),
            new FormatGCovid(),
            new FormatGPersonnel(),
        ] as $format) {
            $this->parCode[$format->code()] = $format;
        }

        $this->sourceVersFormat = [
            'ig-douanes' => 'F1',
            'ig-rusid' => 'F8',
            'ig-beac' => 'F7',
            'ig-petrole-1812-201' => 'F1',
            'ig-petrole-comptes' => 'F1',
            'dgi-recettes-codes' => 'DGI-MODE',
            'dgi-rapprochement' => 'DGI-MODE',
            'ig-recettes-fiscales' => 'F1',
            'ig-tva' => 'F1',
            'dc-xrgm-tva' => 'F4',
            'dc-xram-tva' => 'F5',
            'dc-xrgv' => 'F2',
            'ig-cdel-4742' => 'F1',
            'dc-cdel' => 'F6',
            'ig-avances-etat' => 'F1',
            'ig-avances-postes' => 'F1',
            'ig-rcdd' => 'F9',
            'liquidatifs' => 'G-PERSONNEL',
            'fiches-comptes' => 'FICHE-COMPTE',
            'dc-xrav' => 'F14-BOP',
            'dc-rap-avant-bop' => 'F14-AVANT',
            'dc-xlop' => 'F3',
            'dette-tdp' => 'G-DETTE',
            'titres-smc' => 'G-TITRES',
            'facilites-scr' => 'G-FACILITES',
            'agios-scr' => 'G-AGIOS',
            'covid' => 'G-COVID',
            'correspondants' => 'F10',
            'ig-mvm-fe' => 'F1',
            'balance' => 'F13',
        ];

        foreach ($this->extractionRegistry->toutes() as $def) {
            if (!isset($this->sourceVersFormat[$def->code])) {
                $fmt = $def->format;
                if ($fmt === 'Fichier') {
                    continue;
                }
                if (str_starts_with($fmt, 'F14')) {
                    $this->sourceVersFormat[$def->code] = 'F14-BOP';
                } elseif (str_starts_with($fmt, 'G-') || $fmt === 'FICHE-COMPTE' || $fmt === 'DGI-MODE') {
                    $this->sourceVersFormat[$def->code] = $fmt;
                } elseif (isset($this->parCode[$fmt])) {
                    $this->sourceVersFormat[$def->code] = $fmt;
                }
            }
        }
    }

    public function format(string $code): FormatImportDefinition
    {
        if (!isset($this->parCode[$code])) {
            throw new DonneesInvalidesException(sprintf('Format d\'import « %s » inconnu.', $code));
        }

        return $this->parCode[$code];
    }

    public function formatPourSource(string $source): FormatImportDefinition
    {
        $code = $this->codeFormatPourSource($source);

        return $this->format($code);
    }

    public function codeFormatPourSource(string $source): string
    {
        if (!isset($this->sourceVersFormat[$source])) {
            throw new DonneesInvalidesException(sprintf('Source d\'import « %s » non répertoriée.', $source));
        }

        return $this->sourceVersFormat[$source];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listerFormats(): array
    {
        return array_map(
            static fn (FormatImportDefinition $f): array => $f->versTableau(),
            array_values($this->parCode),
        );
    }

    /**
     * @return array<string, string>
     */
    public function cartographieSources(): array
    {
        return $this->sourceVersFormat;
    }
}