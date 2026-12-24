<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Commun\Support\LigneImportUtilitaire;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;

/**
 * Lecture d'une date d'import, la même pour tous les imports (fichier Excel ou CSV, extraction Oracle).
 *
 * - une date typée (DateTimeInterface) est prise telle quelle ;
 * - un nombre est un numéro de série Excel (la colonne est une colonne de date) ;
 * - un texte est lu au format ISO « AAAA-MM-JJ », qui n'est pas ambigu, ou au format déclaré par le
 *   format d'import (« j/m/aaaa » par défaut), avec ou sans heure. Rien n'est deviné : « 03/01/2025 »
 *   est le 3 janvier, jamais le 1er mars.
 *
 * Une valeur illisible, une date impossible (« 2025-13-45 ») ou hors des années 1900 à 2099 lève une
 * DateIllisibleException qui porte la valeur lue.
 */
final class DateCellule
{
    public const FORMAT_TEXTE_DEFAUT = 'd/m/Y';

    private const ANNEE_MIN = 1900;
    private const ANNEE_MAX = 2099;

    /**
     * @throws DateIllisibleException
     */
    public static function lire(mixed $valeur, string $formatTexte = self::FORMAT_TEXTE_DEFAUT): ?\DateTimeImmutable
    {
        if ($valeur === null) {
            return null;
        }
        if ($valeur instanceof \DateTimeInterface) {
            return self::plausible(\DateTimeImmutable::createFromInterface($valeur), (string) $valeur->format('Y-m-d'));
        }
        if (\is_int($valeur) || \is_float($valeur)) {
            return self::serieExcel((float) $valeur, (string) $valeur);
        }

        $texte = trim((string) $valeur);
        if ($texte === '') {
            return null;
        }
        foreach (array_unique(['Y-m-d', 'Y-m-d H:i:s', $formatTexte, $formatTexte.' H:i:s', $formatTexte.' H:i']) as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $texte);
            $erreurs = \DateTimeImmutable::getLastErrors();
            if ($date !== false && ($erreurs === false || ($erreurs['warning_count'] === 0 && $erreurs['error_count'] === 0))) {
                return self::plausible($date, $texte);
            }
        }
        if (is_numeric($texte)) {
            return self::serieExcel((float) $texte, $texte);
        }

        throw new DateIllisibleException($texte);
    }

    /**
     * Première colonne de date illisible d'une ligne (clés sans tenir compte de la casse), ou null.
     *
     * @param array<string, mixed> $ligne
     * @param list<string>         $colonnes
     *
     * @return array{colonne: string, valeur: string}|null
     */
    public static function premiereIllisible(array $ligne, array $colonnes, string $formatTexte = self::FORMAT_TEXTE_DEFAUT): ?array
    {
        foreach ($colonnes as $colonne) {
            try {
                self::lire(LigneImportUtilitaire::cellule($ligne, $colonne), $formatTexte);
            } catch (DateIllisibleException $e) {
                return ['colonne' => $colonne, 'valeur' => $e->valeur];
            }
        }

        return null;
    }

    /** Motif d'anomalie d'une ligne rejetée pour une date illisible. */
    public static function motifRejet(string $colonne, string $valeur): string
    {
        return sprintf('%s : date illisible « %s » — ligne rejetée', $colonne, $valeur);
    }

    private static function serieExcel(float $serie, string $lue): \DateTimeImmutable
    {
        if ($serie < 1 || $serie >= 2958466) {
            throw new DateIllisibleException($lue);
        }

        return self::plausible(\DateTimeImmutable::createFromMutable(DateExcel::excelToDateTimeObject($serie)), $lue);
    }

    private static function plausible(\DateTimeImmutable $date, string $lue): \DateTimeImmutable
    {
        $annee = (int) $date->format('Y');
        if ($annee < self::ANNEE_MIN || $annee > self::ANNEE_MAX) {
            throw new DateIllisibleException($lue);
        }

        return $date->setTime(0, 0);
    }
}
