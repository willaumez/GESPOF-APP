<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format;

use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\UniteMontantImport;

interface FormatImportDefinition
{
    public function code(): string;

    public function libelle(): string;

    /** Ligne d'en-tête (1 = première ligne). */
    public function ligneEnTete(): int;

    public function modeFeuille(): ModeFeuilleImport;

    /** Nom de feuille attendu, si {@see ModeFeuilleImport::NOM_EXACT}. */
    public function nomFeuille(): ?string;

    /**
     * @return list<ColonneDefinition>
     */
    public function colonnes(): array;

    public function uniteMontant(): UniteMontantImport;

    /** Format des dates saisies en texte (« d/m/Y » par défaut) ; une date typée ou ISO se lit toujours. */
    public function formatDateTexte(): string;

    /**
     * Lignes pré-remplies dans le modèle Excel (grilles G-*).
     *
     * @return list<array{code: string, libelle: string}>
     */
    public function lignesModele(): array;

    /**
     * @return array<string, mixed>
     */
    public function versTableau(): array;
}