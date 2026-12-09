<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\DepensesManuelles;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Fléchage via moteur paramétrable (lot 2) — équivalence cas-test + chaînes 2025.
 */
final class FlechageDeterministeTest extends KernelTestCase
{
    private const DATE = '2025-06-15';

    private FlechageDeterministeService $flechage;
    private FlechageParametrableService $parametrable;
    private LecteurCsvParametrable $lecteur;
    private \DateTimeImmutable $date;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->flechage = self::getContainer()->get(FlechageDeterministeService::class);
        $this->parametrable = self::getContainer()->get(FlechageParametrableService::class);
        $this->lecteur = LecteurCsvParametrable::depuisRacineProjet();
        $this->date = new \DateTimeImmutable(self::DATE);
    }

    public function testChaineAvancesBudgetViaFlecher(): void
    {
        $lignes = $this->lecteur->chaine2025('AVANCES_BUDGET');
        self::assertCount(70, $lignes);
        $total = '0';
        $sansCode = '0';
        foreach ($lignes as $l) {
            $res = $this->flechage->flecher(DomaineFlechage::AVANCE, [
                'compte' => $l['C_IT'] ?? '',
                'c_nop' => $l['C_NOP'] ?? '',
                'nature' => $l['C_NAT'] ?? '',
                'EXERCICE' => $l['EXERCICE'] ?? '',
                'annee' => 2025,
                'D_CPTA' => self::DATE,
            ], $this->date);
            $codeAtt = Valeur::normaliser($l['attendu_CODE'] ?? '');
            $codeObt = $res['code'] === 'NONE' ? '' : Valeur::normaliser($res['code']);
            self::assertSame($codeAtt, $codeObt, 'CODE');
            self::assertSame(Valeur::normaliser($l['attendu_TITRE_BUD'] ?? ''), Valeur::normaliser((string) ($res['titre'] ?? '')), 'TITRE_BUD');
            $montant = $this->montantLigne($l);
            $total = bcadd($total, $montant, 2);
            if ($codeObt === '') {
                $sansCode = bcadd($sansCode, $montant, 2);
            }
        }
        self::assertSame('61007424472.00', $total);
        self::assertSame('28151526668.00', $sansCode);
    }

    public function testChaineCreditsDeleguesViaFlecher(): void
    {
        $lignes = $this->lecteur->chaine2025('CREDITS_DELEGUES');
        self::assertCount(1899, $lignes);
        foreach ($lignes as $i => $l) {
            $res = $this->flechage->flecher(DomaineFlechage::CREDIT_DELEGUE, [
                'Exercice' => $l['Exercice'] ?? '',
                'c_nop' => $l['C_NOP'] ?? '',
                'NATURE' => $l['NATURE'] ?? '',
                'prefixe_ad' => 25,
                'D_CPTA' => self::DATE,
            ], $this->date);
            $codeAtt = Valeur::normaliser($l['attendu_CODE'] ?? '');
            $codeObt = $res['code'] === 'NONE' ? '' : Valeur::normaliser($res['code']);
            self::assertSame($codeAtt, $codeObt, "CODE#$i");
            self::assertSame(Valeur::normaliser($l['attendu_TITRE'] ?? ''), Valeur::normaliser((string) ($res['titre'] ?? '')), "TITRE#$i");
        }
    }

    public function testCdelIgCref1CourantArriere(): void
    {
        $lignes = $this->lecteur->chaine2025('CDEL_IG_C_REF1');
        $courant = '0';
        $arriere = '0';
        foreach ($lignes as $l) {
            $res = $this->parametrable->appliquer(
                'CDEL_EXERCICE',
                ['C_REF1' => $l['C_REF1'] ?? ''],
                $this->date,
                VarianteRegle::COMPAT,
                ['annee' => 2025, 'annee2' => '25', 'prefixe_ad' => 25],
            );
            $ex = Valeur::normaliser($res->sorties['EXERCICE'] ?? '');
            self::assertSame(Valeur::normaliser($l['attendu_EXERCICE'] ?? ''), $ex);
            $montant = $this->montantLigne($l);
            if (mb_strtolower($ex) === 'courant') {
                $courant = bcadd($courant, $montant, 2);
            } else {
                $arriere = bcadd($arriere, $montant, 2);
            }
        }
        self::assertSame('29428790718.00', $courant);
        self::assertSame('3437043454.00', $arriere);
    }

    public function testCasReglementsViaFlecher(): void
    {
        $this->assertCasTableViaFlecher('REGLEMENTS', DomaineFlechage::REGLEMENT, static function (array $e): array {
            return [
                'categorie' => $e['CATEG'] ?? '',
                'type' => $e['TYPE'] ?? '',
                'titre' => $e['TITRE'] ?? 0,
                'nature' => $e['NAT'] ?? 0,
                'mdr' => $e['MDR'] ?? 0,
            ];
        });
    }

    public function testCasCorrRecettesViaFlecher(): void
    {
        $this->assertCasTableViaFlecher('CORR_RECETTES', DomaineFlechage::CORRESP_RECETTE, static function (array $e): array {
            return ['categorie' => $e['CATEGORIE'] ?? ''];
        });
    }

    public function testCasCorrDepensesViaFlecher(): void
    {
        $this->assertCasTableViaFlecher('CORR_DEPENSES', DomaineFlechage::CORRESP_DEPENSE, static function (array $e): array {
            return [
                'categorie' => $e['CATEGORIE'] ?? '',
                'compte' => $e['C_IT'] ?? '',
            ];
        });
    }

    public function testVarianteCorrigeeSansCompatExcel(): void
    {
        $prev = $_ENV['SOF_COMPAT_EXCEL'] ?? null;
        $_ENV['SOF_COMPAT_EXCEL'] = 'false';
        $_SERVER['SOF_COMPAT_EXCEL'] = 'false';
        try {
            self::ensureKernelShutdown();
            self::bootKernel();
            /** @var FlechageDeterministeService $flechage */
            $flechage = self::getContainer()->get(FlechageDeterministeService::class);
            self::assertFalse($flechage->compatExcel());
            $res = $flechage->flecher(DomaineFlechage::REGLEMENT, [
                'categorie' => 'REG',
                'type' => 'EX',
                'titre' => 3,
                'nature' => 605101,
                'mdr' => 101,
            ], $this->date);
            self::assertSame('V', $res['code']);
        } finally {
            if ($prev === null) {
                unset($_ENV['SOF_COMPAT_EXCEL'], $_SERVER['SOF_COMPAT_EXCEL']);
            } else {
                $_ENV['SOF_COMPAT_EXCEL'] = $prev;
                $_SERVER['SOF_COMPAT_EXCEL'] = $prev;
            }
            self::ensureKernelShutdown();
        }
    }

    public function testCreditsDeleguesExclutNopR(): void
    {
        $res = $this->flechage->flecher(DomaineFlechage::CREDIT_DELEGUE, [
            'c_ref1' => '2501234567',
            'c_ref2' => '611000',
            'c_nop' => 'R',
            'prefixe_ad' => 25,
        ], $this->date);
        self::assertSame('NONE', $res['code']);
        self::assertSame('C_NOP_R', $res['motif']);
    }

    public function testMetaContientTableVersionRegle(): void
    {
        $res = $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
            'categorie' => 'REG',
            'type' => 'ANT',
            'titre' => 2,
            'nature' => 661901,
            'mdr' => 101,
        ], $this->date);
        self::assertSame('B', $res['code']);
        self::assertArrayHasKey('table', $res['meta']);
        self::assertArrayHasKey('version', $res['meta']);
        self::assertArrayHasKey('regle', $res['meta']);
        self::assertArrayHasKey('motif_regle', $res['meta']);
        self::assertNotNull($res['meta']['version']);
        self::assertNotNull($res['meta']['regle']);
    }

    public function testDepensesManuellesConserve(): void
    {
        self::assertSame('Q', DepensesManuelles::code('Intérêts dette intérieure'));
        self::assertSame('AF', DepensesManuelles::code('Pensions'));
    }

    public function testPerformanceReglementsLotReference(): void
    {
        $cas = $this->lecteur->casTest('REGLEMENTS');
        self::assertGreaterThan(30000, \count($cas));
        $t0 = hrtime(true);
        foreach ($cas as $c) {
            $this->flechage->flecher(DomaineFlechage::REGLEMENT, [
                'categorie' => $c['entrees']['CATEG'] ?? '',
                'type' => $c['entrees']['TYPE'] ?? '',
                'titre' => $c['entrees']['TITRE'] ?? 0,
                'nature' => $c['entrees']['NAT'] ?? 0,
                'mdr' => $c['entrees']['MDR'] ?? 0,
            ], $this->date);
        }
        $ms = (hrtime(true) - $t0) / 1e6;
        // Garde-fou large (machine Windows / antivirus) : le cache par version évite de recompiler.
        self::assertLessThan(300_000, $ms, sprintf('Fléchage REGLEMENTS trop lent : %.0f ms', $ms));
        fwrite(STDERR, sprintf(
            "\n[perf] REGLEMENTS %d cas en %.0f ms (%.1f cas/s) — cache tables OK\n",
            \count($cas),
            $ms,
            \count($cas) / max($ms / 1000, 0.001),
        ));
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $mapEntrees
     */
    private function assertCasTableViaFlecher(string $table, DomaineFlechage $domaine, callable $mapEntrees): void
    {
        $ecarts = 0;
        $premier = null;
        foreach ($this->lecteur->casTest($table) as $i => $c) {
            if ($c['variante'] === VarianteRegle::CORRIGEE && $this->flechage->compatExcel()) {
                // En compat Excel, seuls COMPAT/TOUTES sont rejoués via flecher() par défaut.
                continue;
            }
            if ($c['variante'] === VarianteRegle::COMPAT && !$this->flechage->compatExcel()) {
                continue;
            }
            $res = $this->flechage->flecher($domaine, $mapEntrees($c['entrees']), $this->date);
            foreach ($c['attendu'] as $col => $att) {
                $obtenu = $col === 'CODE' ? (string) $res['code'] : (string) ($res['titre'] ?? '');
                $attN = mb_strtolower(Valeur::normaliser((string) $att));
                $obtN = mb_strtolower(Valeur::normaliser($obtenu));
                // Contrat fléchage : code vide → NONE ; cas-test peut écrire NONE ou vide.
                if ($attN === '' || $attN === 'none') {
                    $attN = 'none';
                }
                if ($obtN === '' || $obtN === 'none') {
                    $obtN = 'none';
                }
                if ($obtN !== $attN) {
                    ++$ecarts;
                    $premier ??= sprintf('%s#%d %s obtenu=%s attendu=%s', $table, $i, $col, $obtenu, $att);
                }
            }
        }
        self::assertSame(0, $ecarts, $premier ?? 'écarts');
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
