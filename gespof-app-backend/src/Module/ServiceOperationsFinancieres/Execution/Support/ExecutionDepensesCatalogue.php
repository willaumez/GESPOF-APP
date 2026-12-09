<?php

declare(strict_types=1);

namespace App\Module\ServiceOperationsFinancieres\Execution\Support;

/**
 * Libellés titres et grandes natures — seule source métier hors Parametres (SPEC §4.1).
 */
final class ExecutionDepensesCatalogue
{
    /** @var array<string, string> */
    public const TITRES = [
        '1' => '1:Charges financières de la dette',
        '2' => '2:Dépenses de personnel',
        '3' => '3:Biens et services',
        '4' => '4:Transferts courants',
        '5' => '5:Investissements',
        '6' => '6:Autres dépenses',
    ];

    /**
     * Grandes natures connues par titre.
     *
     * @var array<string, list<int>>
     */
    public const G_NAT_REF = [
        '1' => [67],
        '2' => [66],
        '3' => [60, 61, 66],
        '4' => [63, 64],
        '5' => [20, 21, 22, 23, 24, 26],
        '6' => [65],
    ];

    /**
     * Libellés G_NAT connus (SPEC §4.1 / classeur).
     *
     * @var array<int, string>
     */
    public const G_NAT_LIBELLES = [
        20 => '20-Immobilisations incorporelles',
        21 => '21-Terrains',
        22 => '22-Bâtiments, constructions et voies',
        23 => '23-Matériel, mobilier, animals',
        24 => '24-Travaux en cours',
        26 => '26-Participations et créances rattachées',
        60 => '60-Achats',
        61 => '61-Services extérieurs',
        63 => '63-Impôts et taxes',
        64 => '64-Charges de personnel (transferts)',
        65 => '65-Autres charges de gestion courante',
        66 => '66-Charges de personnel',
        67 => '67-Charges financières',
    ];

    /**
     * Lignes de trésorerie §4.2 : code SROT → [groupe, libellé].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const TRESORERIE_LIGNES = [
        'AZ' => ['Amortissement dette extérieure', 'Capital extérieur'],
        'AAD' => ['Amortissement dette extérieure', 'DTS'],
        'AAA' => ['Amortissement prêts bancaires', 'Capital intérieur'],
        'AM' => ['Fonds', 'Sport'],
        'AO2' => ['Fonds', 'Riposte'],
        'AO3' => ['Fonds', 'Solidarité'],
        'AV' => ['Fonds', 'Fonds divers'],
        'AW' => ['Fonds', 'FER'],
        'AL' => ['Correspondants', 'Assurance maladie'],
        'AN' => ['Correspondants', 'CNSS'],
        'AO' => ['Correspondants', 'Autres'],
        'AX' => ['Correspondants', 'Collectivités'],
        'AY' => ['Correspondants', 'Autres op. de trésorerie'],
        'AO1' => ['Autres charges de trésorerie', 'Club de Libreville'],
        'AP' => ['Autres charges de trésorerie', 'Cautions'],
        'AQ' => ['Autres charges de trésorerie', 'Consignations'],
        'AR' => ['Autres charges de trésorerie', 'Excédents'],
        'I3' => ['Autres charges de trésorerie', 'Virements divers'],
        'AS' => ['Autres charges de trésorerie', 'Bonus'],
        'AT' => ['Autres charges de trésorerie', 'Primes'],
        'AU' => ['Autres charges de trésorerie', 'Fonds d\'équipement'],
        'AAB' => ['Autres charges de trésorerie', 'BTA'],
        'AAC' => ['Autres charges de trésorerie', 'Facilités'],
    ];

    /**
     * Mapping code nomenclature ajustement (niveau groupe) → titre budgétaire.
     * Exercice : 36→2, 41→1, 50→3, 57→4, 70→5, 79→6.
     * Antérieurs : 6→2, 11→1, 13→3, 17→4, 24→5, 32→6.
     *
     * @var array<int, string>
     */
    public const AJUST_EX_TITRE = [
        36 => '2',
        41 => '1',
        50 => '3',
        57 => '4',
        70 => '5',
        79 => '6',
    ];

    /** @var array<int, string> */
    public const AJUST_ANT_TITRE = [
        6 => '2',
        11 => '1',
        13 => '3',
        17 => '4',
        24 => '5',
        32 => '6',
    ];

    public static function libelleTitre(string $titre): string
    {
        $t = ExecutionDotations::normaliserTitre($titre);

        return self::TITRES[$t] ?? ($t.':(libellé à paramétrer)');
    }

    public static function libelleGNat(int $gNat): string
    {
        if ($gNat === 0) {
            return '00-';
        }

        return self::G_NAT_LIBELLES[$gNat] ?? sprintf('%d-(libellé à paramétrer)', $gNat);
    }

    /**
     * @return list<int>
     */
    public static function gNatsRefPourTitre(string $titre): array
    {
        $t = ExecutionDotations::normaliserTitre($titre);

        return self::G_NAT_REF[$t] ?? [];
    }

    /**
     * @return list<string>
     */
    public static function titresOrdonnes(): array
    {
        // Cast : clés numériques PHP (« 1 ») deviennent int via array_keys.
        return array_map(static fn (string|int $t): string => (string) $t, array_keys(self::TITRES));
    }
}
