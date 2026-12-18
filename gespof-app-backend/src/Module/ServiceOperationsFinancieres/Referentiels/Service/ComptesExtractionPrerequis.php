<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Referentiels\Service;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;

/**
 * Vérifie que les comptes d'extraction requis sont présents en base
 * (pas de repli seed) avant Oracle / Actualiser.
 */
final class ComptesExtractionPrerequis
{
    public function __construct(
        private readonly ComptesExtractionProvider $comptesExtractionProvider,
    ) {
    }

    /**
     * Famille de comptes requise pour un preset Oracle, ou null si hors référentiel comptes.
     */
    public static function famillePourPreset(string $preset): ?FamilleCompteExtraction
    {
        return match ($preset) {
            'ig-douanes', 'ig-rusid' => FamilleCompteExtraction::DOUANE,
            'ig-petrole-comptes' => FamilleCompteExtraction::PETROLE,
            'ig-tva' => FamilleCompteExtraction::TVA,
            'ig-avances-etat', 'ig-avances-postes' => FamilleCompteExtraction::AVANCES,
            'ig-cdel-4742' => FamilleCompteExtraction::CREDITS_DELEGUES,
            'ig-recettes-fiscales' => FamilleCompteExtraction::RECETTES_FISCALES,
            'ig-mvm-fe' => FamilleCompteExtraction::MOUVEMENTS_FONDS,
            default => null,
        };
    }

    /**
     * @param list<string> $presets
     */
    public function messagePourPresets(array $presets): ?string
    {
        $manquantes = [];
        foreach ($presets as $preset) {
            $famille = self::famillePourPreset((string) $preset);
            if (!$famille instanceof FamilleCompteExtraction) {
                continue;
            }
            if ($this->estConfigure($famille)) {
                continue;
            }
            $manquantes[$famille->value] = $famille;
        }

        if ($manquantes === []) {
            return null;
        }

        $libs = array_map(
            static fn (FamilleCompteExtraction $f): string => $f->libelle(),
            array_values($manquantes),
        );

        return sprintf(
            'Aucun compte d’extraction « %s » en référentiel. Importez-les dans Configuration › Référentiels › Comptes d’extraction avant d’extraire.',
            implode(' », « ', $libs),
        );
    }

    public function messagePourPreset(string $preset): ?string
    {
        return $this->messagePourPresets([$preset]);
    }

    public function messagePourPage(string $pageCode): ?string
    {
        return $this->messagePourPresets(SofPageOracleCatalogue::presets($pageCode));
    }

    public function estConfigure(FamilleCompteExtraction $famille): bool
    {
        if (in_array($famille, [FamilleCompteExtraction::RECETTES_FISCALES, FamilleCompteExtraction::TVA], true)) {
            return $this->comptesExtractionProvider->motifsCompte($famille) !== [];
        }

        return $this->comptesExtractionProvider->actifs($famille, new \DateTimeImmutable()) !== [];
    }
}
