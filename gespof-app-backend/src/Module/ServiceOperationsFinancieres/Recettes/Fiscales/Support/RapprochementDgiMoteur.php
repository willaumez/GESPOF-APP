<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Recettes\Fiscales\Support;

use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\GroupeCompteFiscal;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\ParametreFiscal;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielFiscalRepository;

/**
 * Règles de rapprochement DGI par nature (lot 14 B) — pure, sans versement SROT.
 *
 * @phpstan-type Operation array{
 *   n_regl?: string,
 *   c_it?: string,
 *   c_nat?: string,
 *   c_mdr?: string,
 *   c_pca?: string,
 *   montant?: string
 * }
 * @phpstan-import-type ReferentielFiscal from ReferentielFiscalRepository
 *
 * @phpstan-type Correspondance array{
 *   table: string,
 *   nature: string,
 *   code_srot: string,
 *   active: bool
 * }
 */
final class RapprochementDgiMoteur
{
    /**
     * @param list<Operation>     $operations
     * @param array<string, true> $nReglPetrole
     * @param ReferentielFiscal   $referentiel
     *
     * @return list<array{code_srot: string, montant: string, motif: string}>
     */
    public static function classer(array $operations, array $nReglPetrole, array $referentiel): array
    {
        $parametres = $referentiel['parametres'];
        $aRepartir = $parametres[ParametreFiscal::LIGNE_A_REPARTIR] ?? '';
        $codeOrdre = $parametres[ParametreFiscal::CODE_RF_DISPONIBILITE_ORDRE] ?? '';
        $exclure = ($parametres[ParametreFiscal::EXCLURE_CONTROLES] ?? 'non') === 'oui';

        $out = [];
        foreach ($operations as $op) {
            $nRegl = trim((string) ($op['n_regl'] ?? ''));
            if ($nRegl !== '' && isset($nReglPetrole[$nRegl])) {
                continue; // règle 1 : pétrole
            }
            $compte = $referentiel['comptes'][strtoupper(str_replace(' ', '', (string) ($op['c_it'] ?? '')))] ?? null;
            if ($exclure && ($compte['controle_contentieux'] ?? false)) {
                continue; // règle 2 : contrôle ou contentieux
            }
            if (self::estPriseEnChargeTransfert($compte, trim((string) ($op['c_mdr'] ?? '')), trim((string) ($op['c_pca'] ?? '')), $referentiel)) {
                continue; // règle 3
            }
            $montant = bcadd((string) ($op['montant'] ?? '0'), '0', 2);
            if ($compte['disponibilite_ordre'] ?? false) {
                $out[] = [
                    'code_srot' => $referentiel['codes_rf'][$codeOrdre]['ligne_srot'] ?? $aRepartir,
                    'montant' => $montant,
                    'motif' => 'disponibilite_ordre',
                ];
                continue;
            }
            if (($compte['role'] ?? null) === GroupeCompteFiscal::ROLE_TRANSFERT) {
                $out[] = ['code_srot' => $aRepartir, 'montant' => $montant, 'motif' => 'transfert_a_repartir'];
                continue;
            }
            $ligne = $referentiel['natures'][($compte['table_nature'] ?? '').'|'.trim((string) ($op['c_nat'] ?? ''))]['ligne_srot'] ?? null;
            $out[] = [
                'code_srot' => $ligne ?? $aRepartir,
                'montant' => $montant,
                'motif' => $ligne !== null ? 'correspondance' : 'nature_inconnue',
            ];
        }

        return $out;
    }

    /**
     * Prise en charge d'un transfert : compte de prise en charge, mode de règlement marqué, poste
     * d'un receveur des impôts (début du code paramétré).
     *
     * @param array<string, mixed>|null $compte
     * @param ReferentielFiscal         $referentiel
     */
    public static function estPriseEnChargeTransfert(?array $compte, string $mdr, string $pca, array $referentiel): bool
    {
        $prefixe = $referentiel['parametres'][ParametreFiscal::PREFIXE_POSTE] ?? '';
        $mode = $referentiel['modes'][$mdr] ?? null;

        return ($compte['role'] ?? null) === GroupeCompteFiscal::ROLE_PRISE_EN_CHARGE
            && $mode !== null && $mode['actif'] && $mode['prise_en_charge_transfert']
            && $prefixe !== '' && str_starts_with($pca, $prefixe);
    }

    /**
     * @return list<Correspondance>
     */
    public static function chargerCorrespondancesCsv(string $chemin): array
    {
        if (!is_file($chemin)) {
            return [];
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return [];
        }
        fgetcsv($fh, 0, ';', '"', '\\');
        $out = [];
        $actives = 0;
        $inactives = 0;
        while (($row = fgetcsv($fh, 0, ';', '"', '\\')) !== false) {
            $table = trim((string) ($row[0] ?? ''));
            $nature = trim((string) ($row[1] ?? ''));
            $code = trim((string) ($row[5] ?? ''));
            $aConfirmer = strtolower(trim((string) ($row[7] ?? 'oui')));
            $active = $aConfirmer === 'non' && $code !== '';
            if ($active) {
                ++$actives;
            } else {
                ++$inactives;
            }
            // Correction métier lot 14 : I.S SOCIETES MINIERES → 104 (pas 270)
            if (str_contains(strtoupper($nature), 'SOCIETES MINIERES') || str_contains(strtoupper($nature), 'I.S SOCIETES MINIERES')) {
                $code = '104';
            }
            $out[] = [
                'table' => $table,
                'nature' => $nature,
                'code_srot' => $code,
                'active' => $active,
                'a_confirmer' => $aConfirmer !== 'non',
            ];
        }
        fclose($fh);
        unset($actives, $inactives);

        return $out;
    }
}
