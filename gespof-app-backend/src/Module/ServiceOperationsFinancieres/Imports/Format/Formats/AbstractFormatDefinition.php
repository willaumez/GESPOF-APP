<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\DateCellule;
use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\TypeColonneImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\UniteMontantImport;
use App\Module\ServiceOperationsFinancieres\Imports\Format\FormatImportDefinition;

abstract class AbstractFormatDefinition implements FormatImportDefinition
{
    public function ligneEnTete(): int
    {
        return 1;
    }

    public function modeFeuille(): ModeFeuilleImport
    {
        return ModeFeuilleImport::PREMIERE;
    }

    public function nomFeuille(): ?string
    {
        return null;
    }

    public function uniteMontant(): UniteMontantImport
    {
        return UniteMontantImport::FCFA;
    }

    public function lignesModele(): array
    {
        return [];
    }

    /**
     * @return list<ColonneDefinition>
     */
    protected static function colonnesGrilleMensuelle(): array
    {
        $mois = [
            'JANVIER', 'FEVRIER', 'MARS', 'AVRIL', 'MAI', 'JUIN',
            'JUILLET', 'AOUT', 'SEPTEMBRE', 'OCTOBRE', 'NOVEMBRE', 'DECEMBRE',
        ];
        $cols = [
            ColonneDefinition::texte('CODE_LIGNE', true),
            ColonneDefinition::texte('LIBELLE'),
        ];
        foreach ($mois as $m) {
            $cols[] = new ColonneDefinition($m, TypeColonneImport::MONTANT);
        }

        return $cols;
    }

    public function versTableau(): array
    {
        return [
            'code' => $this->code(),
            'libelle' => $this->libelle(),
            'ligne_en_tete' => $this->ligneEnTete(),
            'mode_feuille' => $this->modeFeuille()->value,
            'nom_feuille' => $this->nomFeuille(),
            'unite' => $this->uniteMontant()->value,
            'colonnes' => array_map(
                static fn (ColonneDefinition $c): array => [
                    'nom' => $c->nomCanonique,
                    'type' => $c->type->value,
                    'obligatoire' => $c->obligatoire,
                    'groupe_optionnel' => $c->groupeOptionnel,
                    'alias' => $c->alias,
                ],
                $this->colonnes(),
            ),
        ];
    }

    public function formatDateTexte(): string
    {
        return DateCellule::FORMAT_TEXTE_DEFAUT;
    }
}
