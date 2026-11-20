<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\Abcd;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\CorrespondantsD;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\CorrespondantsR;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\Reglements;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\TitreAb;
use App\Module\ServiceOperationsFinancieres\Support\Flechage\TitreAvances;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\ChaineFlechageMoteur;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Support\Parametrable\Valeur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Moteur paramétrable — cas CSV sans base (mission §6).
 */
final class MoteurTablesDecisionTest extends TestCase
{
    private const PARAMS_2025 = ['annee' => 2025, 'annee2' => '25', 'prefixe_ad' => 25];

    private static LecteurCsvParametrable $lecteur;

    public static function setUpBeforeClass(): void
    {
        self::$lecteur = LecteurCsvParametrable::depuisRacineProjet();
    }

    /** @return list<array{0: string}> */
    public static function tablesProvider(): array
    {
        return [
            ['REGLEMENTS'],
            ['ABCD'],
            ['TITRE_AB'],
            ['TITRE_AVANCES'],
            ['CORR_RECETTES'],
            ['CORR_DEPENSES'],
            ['CDEL_EXERCICE'],
            ['CDEL_CODE'],
        ];
    }

    #[DataProvider('tablesProvider')]
    public function testTousLesCasCsv(string $table): void
    {
        $moteur = self::$lecteur->compilerTable($table);
        $cas = self::$lecteur->casTest($table);
        $this->assertNotEmpty($cas, $table);
        $ecarts = 0;
        $premier = null;
        foreach ($cas as $i => $c) {
            $res = $moteur->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            foreach ($c['attendu'] as $col => $att) {
                if (Valeur::normaliser($res->sorties[$col] ?? '') !== Valeur::normaliser($att)) {
                    ++$ecarts;
                    $premier ??= sprintf(
                        '%s#%d %s: obtenu=%s attendu=%s entrees=%s',
                        $table,
                        $i,
                        $col,
                        $res->sorties[$col] ?? '',
                        $att,
                        json_encode($c['entrees'], JSON_UNESCAPED_UNICODE),
                    );
                }
            }
        }
        $this->assertSame(0, $ecarts, $premier ?? 'écarts');
    }

    public function testVarianteReglementsCompatVsCorrigee(): void
    {
        $moteur = self::$lecteur->compilerTable('REGLEMENTS');
        $entrees = ['CATEG' => 'REG', 'TYPE' => 'EX', 'TITRE' => 3, 'NAT' => 605101, 'MDR' => 101];
        $compat = $moteur->appliquer($entrees, VarianteRegle::COMPAT, self::PARAMS_2025);
        $corr = $moteur->appliquer($entrees, VarianteRegle::CORRIGEE, self::PARAMS_2025);
        $this->assertSame('Z', $compat->sorties['CODE']);
        $this->assertSame('V', $corr->sorties['CODE']);
    }

    public function testChaineAvancesBudgetTotaux(): void
    {
        $lignes = self::$lecteur->chaine2025('AVANCES_BUDGET');
        $this->assertCount(70, $lignes);
        $etapes = self::$lecteur->chaines('AVANCES_BUDGET');
        $tables = $this->tablesPour(['TITRE_AB', 'ABCD', 'REGLEMENTS', 'TITRE_AVANCES']);
        $total = '0';
        $sansCode = '0';
        foreach ($lignes as $l) {
            $entrees = [
                'C_IT' => $l['C_IT'] ?? '',
                'C_NOP' => $l['C_NOP'] ?? '',
                'C_NAT' => $l['C_NAT'] ?? '',
                'EXERCICE' => $l['EXERCICE'] ?? '',
            ];
            $montant = $this->montantLigne($l);
            $res = ChaineFlechageMoteur::executer($etapes, $tables, $entrees, VarianteRegle::COMPAT, self::PARAMS_2025);
            $ctx = $res['contexte'];
            $this->assertSame(Valeur::normaliser($l['attendu_TITRE'] ?? ''), Valeur::normaliser($ctx['TITRE'] ?? ''), 'TITRE');
            $this->assertSame(Valeur::normaliser($l['attendu_CODE'] ?? ''), Valeur::normaliser($ctx['CODE'] ?? ''), 'CODE');
            $this->assertSame(Valeur::normaliser($l['attendu_TITRE_BUD'] ?? ''), Valeur::normaliser($ctx['TITRE_BUD'] ?? ''), 'TITRE_BUD');
            $total = bcadd($total, $montant, 2);
            if (Valeur::normaliser($ctx['CODE'] ?? '') === '') {
                $sansCode = bcadd($sansCode, $montant, 2);
            }
        }
        $this->assertSame('61007424472.00', $total);
        $this->assertSame('28151526668.00', $sansCode);
    }

    public function testChaineCreditsDelegues(): void
    {
        $lignes = self::$lecteur->chaine2025('CREDITS_DELEGUES');
        $this->assertCount(1899, $lignes);
        $etapes = self::$lecteur->chaines('CREDITS_DELEGUES');
        $tables = $this->tablesPour(['CDEL_CODE', 'TITRE_AB']);
        foreach ($lignes as $i => $l) {
            $entrees = [
                'Exercice' => $l['Exercice'] ?? '',
                'C_NOP' => $l['C_NOP'] ?? '',
                'NATURE' => $l['NATURE'] ?? '',
            ];
            $res = ChaineFlechageMoteur::executer($etapes, $tables, $entrees, VarianteRegle::COMPAT, self::PARAMS_2025);
            $ctx = $res['contexte'];
            $this->assertSame(Valeur::normaliser($l['attendu_CODE'] ?? ''), Valeur::normaliser($ctx['CODE'] ?? ''), "CODE#$i");
            $this->assertSame(Valeur::normaliser($l['attendu_TITRE'] ?? ''), Valeur::normaliser($ctx['TITRE'] ?? ''), "TITRE#$i");
        }
    }

    public function testCdelExerciceSurCref1(): void
    {
        $lignes = self::$lecteur->chaine2025('CDEL_IG_C_REF1');
        $moteur = self::$lecteur->compilerTable('CDEL_EXERCICE');
        $courant = '0';
        $arriere = '0';
        foreach ($lignes as $l) {
            $cref = $l['C_REF1'] ?? '';
            $montant = $this->montantLigne($l);
            $res = $moteur->appliquer(['C_REF1' => $cref], VarianteRegle::COMPAT, self::PARAMS_2025);
            $ex = Valeur::normaliser($res->sorties['EXERCICE'] ?? '');
            $this->assertSame(Valeur::normaliser($l['attendu_EXERCICE'] ?? ''), $ex, "C_REF1=$cref");
            if (mb_strtolower($ex) === 'courant') {
                $courant = bcadd($courant, $montant, 2);
            } else {
                $arriere = bcadd($arriere, $montant, 2);
            }
        }
        $this->assertSame('29428790718.00', $courant);
        $this->assertSame('3437043454.00', $arriere);
    }

    public function testEquivalenceFlechageExistant(): void
    {
        $ecarts = [];
        // REGLEMENTS
        foreach (self::$lecteur->casTest('REGLEMENTS') as $i => $c) {
            $compat = $c['variante'] !== VarianteRegle::CORRIGEE;
            $php = Reglements::code(
                $c['entrees']['CATEG'] ?? null,
                $c['entrees']['TYPE'] ?? null,
                $c['entrees']['TITRE'] ?? null,
                $c['entrees']['NAT'] ?? null,
                $c['entrees']['MDR'] ?? 0,
                $compat,
            );
            $mot = self::$lecteur->compilerTable('REGLEMENTS')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php['code'] ?? '') !== Valeur::normaliser($mot->sorties['CODE'] ?? '')) {
                $ecarts[] = "REGLEMENTS#$i php=".($php['code'] ?? '').' mot='.($mot->sorties['CODE'] ?? '');
            }
        }
        // ABCD
        foreach (self::$lecteur->casTest('ABCD') as $i => $c) {
            $php = Abcd::code(
                $c['entrees']['C_IT'] ?? null,
                $c['entrees']['C_NOP'] ?? null,
                $c['entrees']['C_NAT'] ?? null,
                25,
                $c['variante'] !== VarianteRegle::CORRIGEE,
            );
            $mot = self::$lecteur->compilerTable('ABCD')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php) !== Valeur::normaliser($mot->sorties['CODE'] ?? '')) {
                $ecarts[] = "ABCD#$i php=$php mot=".($mot->sorties['CODE'] ?? '');
            }
        }
        // TITRE_AB
        foreach (self::$lecteur->casTest('TITRE_AB') as $i => $c) {
            $php = TitreAb::titre($c['entrees']['NAT'] ?? null, (bool) ($c['entrees']['CDEL'] ?? false));
            $mot = self::$lecteur->compilerTable('TITRE_AB')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php) !== Valeur::normaliser($mot->sorties['TITRE'] ?? '')) {
                $ecarts[] = "TITRE_AB#$i";
            }
        }
        // TITRE_AVANCES
        foreach (self::$lecteur->casTest('TITRE_AVANCES') as $i => $c) {
            $code = Valeur::normaliser($c['entrees']['CODE'] ?? '');
            $php = TitreAvances::titre(
                $c['entrees']['C_NAT'] ?? null,
                \strlen($code),
                (int) ($c['entrees']['TITRE'] ?? 0),
            );
            $mot = self::$lecteur->compilerTable('TITRE_AVANCES')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php) !== Valeur::normaliser($mot->sorties['TITRE_BUD'] ?? '')) {
                $ecarts[] = "TITRE_AVANCES#$i";
            }
        }
        // CORR_RECETTES
        foreach (self::$lecteur->casTest('CORR_RECETTES') as $i => $c) {
            $php = CorrespondantsR::code($c['entrees']['CATEGORIE'] ?? null);
            $mot = self::$lecteur->compilerTable('CORR_RECETTES')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php) !== Valeur::normaliser($mot->sorties['CODE'] ?? '')) {
                $ecarts[] = "CORR_RECETTES#$i";
            }
        }
        // CORR_DEPENSES
        foreach (self::$lecteur->casTest('CORR_DEPENSES') as $i => $c) {
            $php = CorrespondantsD::code($c['entrees']['CATEGORIE'] ?? null, $c['entrees']['C_IT'] ?? null);
            $mot = self::$lecteur->compilerTable('CORR_DEPENSES')->appliquer($c['entrees'], $c['variante'], self::PARAMS_2025);
            if (Valeur::normaliser($php) !== Valeur::normaliser($mot->sorties['CODE'] ?? '')) {
                $ecarts[] = "CORR_DEPENSES#$i";
            }
        }
        $this->assertSame([], \array_slice($ecarts, 0, 20), sprintf('%d écarts', \count($ecarts)));
    }

    /**
     * @param list<string> $codes
     *
     * @return array<string, \App\Module\ServiceOperationsFinancieres\Support\Parametrable\TableDecision>
     */
    private function tablesPour(array $codes): array
    {
        $t = [];
        foreach ($codes as $c) {
            $t[$c] = self::$lecteur->compilerTable($c);
        }

        return $t;
    }

    /** @param array<string, string|null> $l */
    private function montantLigne(array $l): string
    {
        foreach (['Montant', 'MONTANT', 'montant', 'REG', 'Montant_FCFA'] as $k) {
            if (isset($l[$k]) && $l[$k] !== '' && $l[$k] !== null) {
                $n = str_replace([' ', ','], ['', '.'], (string) $l[$k]);
                if (is_numeric($n)) {
                    return number_format((float) $n, 2, '.', '');
                }
            }
        }

        return '0.00';
    }
}
