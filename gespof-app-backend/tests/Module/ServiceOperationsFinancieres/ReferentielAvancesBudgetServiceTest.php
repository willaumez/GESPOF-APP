<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Enum\VarianteRegle;
use App\Module\ServiceOperationsFinancieres\Referentiels\Controller\ReferentielAvancesBudgetController;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\Valeur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\ReferentielAvancesBudgetRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ReferentielAvancesBudgetService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\TableAvancesCalcul;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261224150000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Référentiel « Avances au budget » sur le contenu de la migration (transaction annulée) : natures à 2
 * chiffres, natures à 6 chiffres par les règles des règlements, grille du titre (avances et crédits
 * délégués), moteur de fléchage branché sur le référentiel et identique aux anciennes tables.
 */
final class ReferentielAvancesBudgetServiceTest extends KernelTestCase
{
    private const DATE = '2025-06-15';

    private Connection $connexion;
    private ReferentielAvancesBudgetService $service;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->connexion = self::getContainer()->get(EntityManagerInterface::class)->getConnection();
        $this->connexion->beginTransaction();
        $this->connexion->executeStatement('DELETE FROM sof_avance_nature');
        $this->connexion->executeStatement('DELETE FROM sof_titre_grande_nature');
        $this->executerMigration();
        $this->service = self::getContainer()->get(ReferentielAvancesBudgetService::class);
        $this->viderCaches();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testLaMigrationRejoueeGardeLeMemeContenu(): void
    {
        $avant = $this->service->obtenir(null);
        $this->executerMigration();
        $apres = $this->service->obtenir(null);
        self::assertSame(array_column($avant['natures'], 'libelle'), array_column($apres['natures'], 'libelle'));
        self::assertCount(13, $apres['natures']);
        self::assertSame(['67', '66', '00', '60, 61, 62', '63, 64', '20 à 26', '65', 'autre'], array_column($apres['titres'], 'libelle'));
    }

    public function testNaturesADeuxChiffres(): void
    {
        self::assertSame(['X', null], $this->tester('EXERCICE', '51'));
        self::assertSame(['D', null], $this->tester('ANTERIEURE', '51'));
        self::assertSame([null, 'Solde ou main-d’œuvre de l’exercice (dépenses manuelles)'], $this->tester('EXERCICE', '31'));
        self::assertSame(['A', null], $this->tester('ANTERIEURE', '31'));
        self::assertSame([null, 'Nature absente'], $this->tester('EXERCICE', ''));
        self::assertSame([null, 'Nature absente'], $this->tester('ANTERIEURE', ''));
        $inconnue = $this->service->tester('EXERCICE', '98');
        self::assertTrue($inconnue['a_classer']);
        self::assertSame(3, $this->service->tester('EXERCICE', '51')['titre_budgetaire'], 'Titre 0 : titre budgétaire de la nature à 2 chiffres.');
    }

    public function testNaturesASixChiffresParLesReglesDesReglements(): void
    {
        $r = $this->service->tester('ANTERIEURE', '602504');
        self::assertSame([3, 'D', 'REGLEMENTS', 3], [$r['titre']['code'], $r['code_srot'], $r['source'], $r['titre_budgetaire']]);
        self::assertNotNull($r['regle']);
        self::assertSame(['I', 5], [$this->service->tester('ANTERIEURE', '221201')['code_srot'], $this->service->tester('ANTERIEURE', '221201')['titre']['code']]);
        self::assertSame(['B', null], $this->tester('ANTERIEURE', '661901'));
        self::assertSame([null, 'Solde courante'], $this->tester('EXERCICE', '661901'));
        self::assertSame(['Z', null], $this->tester('EXERCICE', '602504'));
    }

    public function testGrandeNatureZeroSelonLeMode(): void
    {
        $grille = self::getContainer()->get(ReferentielAvancesBudgetRepository::class)->grille();
        self::assertSame(0, TableAvancesCalcul::titre(51, $grille));
        self::assertSame(2, TableAvancesCalcul::titre(51, $grille, creditDelegue: true));
        self::assertSame(2, TableAvancesCalcul::titre(661909, $grille, creditDelegue: true));
        self::assertSame(5, TableAvancesCalcul::titre(221201, $grille));
        self::assertSame(0, TableAvancesCalcul::titre(991201, $grille));
        self::assertSame('EXERCICE', TableAvancesCalcul::exercice('4701-525', 2025));
        self::assertSame('ANTERIEURE', TableAvancesCalcul::exercice('4701-524', 2025));
    }

    /**
     * Les tables construites depuis le référentiel donnent les mêmes sorties que les anciennes tables
     * (fichiers de reprise), pour toutes les natures que la chaîne leur envoie.
     */
    public function testLesTablesDuReferentielEgalentLesAnciennes(): void
    {
        $anciennes = LecteurCsvParametrable::depuisRacineProjet();
        $params = ['annee' => 2025, 'annee2' => '25', 'prefixe_ad' => 25];
        $moteur = self::getContainer()->get(FlechageParametrableService::class);
        $date = new \DateTimeImmutable(self::DATE);
        $natures6 = [602504, 661901, 664904, 221201, 611102, 619101, 631101, 645101, 651201, 671101, 201101, 263101, 991201];

        foreach ([true, false] as $cdel) {
            foreach ([...range(0, 100), ...$natures6] as $nat) {
                $entrees = ['NAT' => $nat, 'CDEL' => $cdel];
                self::assertSame(
                    Valeur::normaliser($anciennes->compilerTable('TITRE_AB')->appliquer($entrees, VarianteRegle::COMPAT, $params)->sorties['TITRE'] ?? ''),
                    Valeur::normaliser($moteur->appliquer('TITRE_AB', $entrees, $date)->sorties['TITRE'] ?? ''),
                    sprintf('TITRE_AB %d %s', $nat, $cdel ? 'CDEL' : 'avance'),
                );
            }
        }
        foreach (['4701-525', '4701-524'] as $compte) {
            foreach (['N', 'B', 'R'] as $nop) {
                foreach ([...range(1, 99), ''] as $nat) {
                    $entrees = ['C_IT' => $compte, 'C_NOP' => $nop, 'C_NAT' => $nat];
                    self::assertSame(
                        Valeur::normaliser($anciennes->compilerTable('ABCD')->appliquer($entrees, VarianteRegle::COMPAT, $params)->sorties['CODE'] ?? ''),
                        Valeur::normaliser($moteur->appliquer('ABCD', $entrees, $date)->sorties['CODE'] ?? ''),
                        sprintf('ABCD %s %s %s', $compte, $nop, $nat),
                    );
                }
            }
        }
        foreach ([...range(1, 99), ...$natures6] as $nat) {
            foreach ([['CODE' => '', 'TITRE' => 0], ['CODE' => 'D', 'TITRE' => 0], ['CODE' => 'D', 'TITRE' => 3]] as $cas) {
                $entrees = ['C_NAT' => $nat] + $cas;
                self::assertSame(
                    Valeur::normaliser($anciennes->compilerTable('TITRE_AVANCES')->appliquer($entrees, VarianteRegle::COMPAT, $params)->sorties['TITRE_BUD'] ?? ''),
                    Valeur::normaliser($moteur->appliquer('TITRE_AVANCES', $entrees, $date)->sorties['TITRE_BUD'] ?? ''),
                    sprintf('TITRE_AVANCES %d %s', $nat, json_encode($cas)),
                );
            }
        }
    }

    /** Les 70 groupes 2025 du classeur (chaîne AVANCES_BUDGET) donnent les mêmes résultats par le moteur branché sur le référentiel. */
    public function testLaChaineDesAvancesSurLesGroupes2025(): void
    {
        $lecteur = LecteurCsvParametrable::depuisRacineProjet();
        $flechage = self::getContainer()->get(FlechageDeterministeService::class);
        $total = '0';
        $sansCode = '0';
        $lignes = $lecteur->chaine2025('AVANCES_BUDGET');
        self::assertCount(70, $lignes);
        foreach ($lignes as $i => $l) {
            $res = $flechage->flecher(DomaineFlechage::AVANCE, [
                'compte' => $l['C_IT'] ?? '',
                'c_nop' => $l['C_NOP'] ?? '',
                'nature' => $l['C_NAT'] ?? '',
                'EXERCICE' => $l['EXERCICE'] ?? '',
                'annee' => 2025,
            ], new \DateTimeImmutable(self::DATE));
            $code = $res['code'] === 'NONE' ? '' : (string) $res['code'];
            self::assertSame(Valeur::normaliser($l['attendu_CODE'] ?? ''), Valeur::normaliser($code), "CODE#$i");
            self::assertSame(Valeur::normaliser($l['attendu_TITRE'] ?? ''), Valeur::normaliser((string) ($res['meta']['titre_ab'] ?? '')), "TITRE#$i");
            self::assertSame(Valeur::normaliser($l['attendu_TITRE_BUD'] ?? ''), Valeur::normaliser((string) ($res['meta']['titre_bud'] ?? '')), "TITRE_BUD#$i");
            $montant = $this->montant($l);
            $total = bcadd($total, $montant, 2);
            if ($code === '') {
                $sansCode = bcadd($sansCode, $montant, 2);
            }
        }
        self::assertSame('61007424472.00', $total);
        self::assertSame('28151526668.00', $sansCode);
    }

    public function testNaturesEtTitresSeModifientAvecControles(): void
    {
        $creee = $this->service->creerNature(['natures' => '98', 'code_exercice' => 'Z', 'code_anterieure' => '', 'motif_anterieure' => 'Pas d’avance antérieure', 'titre_budgetaire' => 3]);
        self::assertSame(['Z', null], $this->tester('EXERCICE', '98'));
        self::assertSame([null, 'Pas d’avance antérieure'], $this->tester('ANTERIEURE', '98'));
        $this->assertRefus('natures', fn () => $this->service->creerNature(['natures' => '51', 'code_exercice' => 'X', 'code_anterieure' => 'D']));
        $this->assertRefus('natures', fn () => $this->service->creerNature(['natures' => '', 'code_exercice' => 'X', 'code_anterieure' => 'D']));
        $this->assertRefus('code_exercice', fn () => $this->service->creerNature(['natures' => '97', 'code_exercice' => 'G1', 'code_anterieure' => 'D']));
        $this->assertRefus('motif_anterieure', fn () => $this->service->creerNature(['natures' => '97', 'code_exercice' => 'X']));
        $this->service->modifierNature((int) $creee['id'], ['actif' => false]);
        self::assertTrue($this->service->tester('EXERCICE', '98')['a_classer'], 'Ligne inactive : la nature est à classer.');
        $this->service->supprimerNature((int) $creee['id']);

        $grande00 = array_values(array_filter($this->service->obtenir(null)['titres'], static fn (array $t): bool => $t['libelle'] === '00'))[0];
        $this->service->modifierTitre((int) $grande00['id'], ['titre_credit_delegue' => 3]);
        $grille = self::getContainer()->get(ReferentielAvancesBudgetRepository::class)->grille();
        self::assertSame(3, TableAvancesCalcul::titre(51, $grille, creditDelegue: true));
        self::assertSame(2, TableAvancesCalcul::titre(661909, $grille, creditDelegue: true), "Grande nature 66 : inchangée.");
        $this->assertRefus('titre_avance', fn () => $this->service->modifierTitre((int) $grande00['id'], ['titre_avance' => 9]));
        self::assertGreaterThan(0, (int) $this->connexion->fetchOne("SELECT count(*) FROM sof_journal_audit WHERE objet_type LIKE 'referentiel_avances_budget_%'"));
    }

    public function testLesReglagesSontReservesAuChefSof(): void
    {
        $classe = new \ReflectionClass(ReferentielAvancesBudgetController::class);
        self::assertSame('ROLE_AGENT_SOF', $classe->getAttributes(IsGranted::class)[0]->newInstance()->attribute);
        foreach (['creerNature', 'modifierNature', 'supprimerNature', 'modifierTitre'] as $methode) {
            self::assertSame('ROLE_CHEF_SOF', $classe->getMethod($methode)->getAttributes(IsGranted::class)[0]->newInstance()->attribute, $methode);
        }
        foreach (['obtenir', 'tester'] as $methode) {
            self::assertSame([], $classe->getMethod($methode)->getAttributes(IsGranted::class), $methode);
        }
    }

    /**
     * @return array{0: ?string, 1: ?string} ligne SROT et motif
     */
    private function tester(string $exercice, string $nature): array
    {
        $r = $this->service->tester($exercice, $nature);

        return [$r['code_srot'], $r['motif']];
    }

    /**
     * @param array<string, string> $l
     */
    private function montant(array $l): string
    {
        $brut = str_replace([' ', ','], ['', '.'], (string) ($l['MONTANT'] ?? $l['montant'] ?? $l['M_REGL'] ?? '0'));

        return bcadd(is_numeric($brut) ? $brut : '0', '0', 2);
    }

    private function assertRefus(string $champ, callable $action): void
    {
        try {
            $action();
            self::fail('Refus attendu sur '.$champ);
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey($champ, $e->getErreurs(), $e->getMessage());
        }
    }

    private function viderCaches(): void
    {
        self::getContainer()->get(ReferentielLecteur::class)->viderCache();
        self::getContainer()->get(FlechageParametrableService::class)->reset();
        self::getContainer()->get(FlechageDeterministeService::class)->reset();
    }

    private function executerMigration(): void
    {
        require_once \dirname(__DIR__, 3).'/migrations/Version20261224150000.php';
        $migration = new Version20261224150000($this->connexion, new NullLogger());
        $migration->up(new Schema());
        foreach ($migration->getSql() as $requete) {
            $this->connexion->executeStatement($requete->getStatement());
        }
    }
}
