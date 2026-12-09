<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Imports\Format\Formats;

use App\Module\ServiceOperationsFinancieres\Imports\Format\ColonneDefinition;
use App\Module\ServiceOperationsFinancieres\Imports\Format\Enum\ModeFeuilleImport;

/** §4.6 — Balance générale mensuelle. */
final class FormatF13 extends AbstractFormatDefinition
{
    public function code(): string
    {
        return 'F13';
    }

    public function libelle(): string
    {
        return 'Balance générale mensuelle';
    }

    public function ligneEnTete(): int
    {
        return 2;
    }

    public function modeFeuille(): ModeFeuilleImport
    {
        return ModeFeuilleImport::PAR_MOIS;
    }

    public function colonnes(): array
    {
        return [
            ColonneDefinition::texte('Compte', true, ['COMPTE']),
            ColonneDefinition::texte('Libellé', true, ['LIBELLE', 'LIBELLÉ']),
            ColonneDefinition::montant('BE Solde', false, ['BE_SOLDE', 'SOLDE_ENTREE']),
            ColonneDefinition::montant('Débits antérieurs', false, ['DEBITS_ANTERIEURS', 'DEBITS_ANT']),
            ColonneDefinition::montant('Crédits antérieurs', false, ['CREDITS_ANTERIEURS', 'CREDITS_ANT']),
            ColonneDefinition::montant('Débits mois', false, ['DEBITS_MOIS']),
            ColonneDefinition::montant('Crédits mois', false, ['CREDITS_MOIS']),
            ColonneDefinition::montant('Débits Arrêtés', false, ['DEBITS_ARRETES']),
            ColonneDefinition::montant('Crédits Arrêtés', false, ['CREDITS_ARRETES']),
            ColonneDefinition::montant('Nouveau Solde', false, ['NOUVEAU_SOLDE']),
        ];
    }
}