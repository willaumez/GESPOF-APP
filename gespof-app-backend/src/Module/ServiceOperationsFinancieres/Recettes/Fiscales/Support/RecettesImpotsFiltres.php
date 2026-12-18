<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\GroupeCompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;

/**
 * Filtres Methods.RecettesImpots — SPEC §5.3, sur les comptes du référentiel des recettes fiscales
 * (rôle du groupe, disponibilité d'ordre) et les paramètres de la chaîne.
 *
 * @phpstan-import-type ReferentielFiscal from ReferentielFiscalRepository
 */
final class RecettesImpotsFiltres
{
    /**
     * @param ReferentielFiscal $referentiel
     */
    public function __construct(
        private readonly array $referentiel,
    ) {
    }

    public function estCompteRetenu(?string $cIt): bool
    {
        return $this->compte($cIt) !== null;
    }

    public function estTransfert(?string $cIt): bool
    {
        return ($this->compte($cIt)['role'] ?? null) === GroupeCompteFiscal::ROLE_TRANSFERT;
    }

    public function estPriseEnCharge(?string $cIt): bool
    {
        return ($this->compte($cIt)['role'] ?? null) === GroupeCompteFiscal::ROLE_PRISE_EN_CHARGE;
    }

    /** Compte pris quelle que soit la disponibilité (précomptes TVA du Trésor). */
    public function estDisponibiliteOrdre(?string $cIt): bool
    {
        return $this->compte($cIt)['disponibilite_ordre'] ?? false;
    }

    /**
     * C_NOP ∈ {B, N}, ou compte « disponibilité d'ordre ».
     */
    public function nopRetenu(?string $cNop, ?string $cIt): bool
    {
        return $this->estDisponibiliteOrdre($cIt) || in_array(strtoupper(trim((string) $cNop)), ['B', 'N'], true);
    }

    /**
     * Prises en charge sans C_NAT écartées.
     */
    public function pecAvecNature(?string $cIt, ?string $cNat): bool
    {
        return !$this->estPriseEnCharge($cIt) || trim((string) $cNat) !== '';
    }

    public function operationRetenue(?string $cIt, ?string $cNop, ?string $cNat): bool
    {
        return $this->estCompteRetenu($cIt) && $this->pecAvecNature($cIt, $cNat) && $this->nopRetenu($cNop, $cIt);
    }

    /** Code RF d'une opération sans nature, ou de nature inconnue (recettes à répartir). */
    public function codeRfARepartir(): string
    {
        return $this->referentiel['parametres'][ParametreFiscal::CODE_RF_A_REPARTIR] ?? '';
    }

    /**
     * Code RF d'une nature, dans la table du groupe du compte : nature exacte, sinon recettes à répartir.
     */
    public function codeRf(?string $cIt, ?string $cNat): string
    {
        $table = $this->compte($cIt)['table_nature'] ?? null;
        $nature = $table !== null ? ($this->referentiel['natures'][$table.'|'.trim((string) $cNat)] ?? null) : null;

        return $nature['code_rf'] ?? $this->codeRfARepartir();
    }

    /**
     * Code RF — cas particuliers SPEC §5.3.7 (hors table).
     */
    public function codeRfParticulier(?string $cIt, bool $petrole, ?string $typePetrole = null): ?string
    {
        if ($this->estDisponibiliteOrdre($cIt)) {
            return $this->referentiel['parametres'][ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE] ?? null;
        }
        if ($petrole) {
            $t = strtoupper(trim((string) $typePetrole));

            return match (true) {
                $t === 'IS' => 'RF36',
                str_contains($t, 'DIVID') => 'RF76',
                default => 'RF80',
            };
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null compte actif du référentiel
     */
    private function compte(?string $cIt): ?array
    {
        $compte = $this->referentiel['comptes'][strtoupper(trim((string) $cIt))] ?? null;

        return $compte !== null && $compte['actif'] ? $compte : null;
    }
}
