<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\FlechageDeterministeService;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Cas d'acceptation des règles de fléchage (correction de la page « Règles de fléchage »,
 * § 4), rejoués sur les tables publiées en base, à une date de 2025.
 */
final class FlechageCasAcceptationTest extends KernelTestCase
{
    private FlechageDeterministeService $flechage;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->flechage = self::getContainer()->get(FlechageDeterministeService::class);
    }

    /**
     * @return iterable<string, array{0: DomaineFlechage, 1: array<string, mixed>, 2: string, 3: ?string, 4: ?int}>
     */
    public static function cas(): iterable
    {
        // domaine, entrées, code attendu, motif attendu (null = non vérifié), titre attendu (null = non vérifié)
        yield 'corr. dépenses · Assurance Maladie CNAMGS' => [DomaineFlechage::CORRESP_DEPENSE, ['categorie' => 'Assurance Maladie CNAMGS'], 'AL', null, null];
        yield 'corr. recettes · Assurance Maladie CNAMGS' => [DomaineFlechage::CORRESP_RECETTE, ['categorie' => 'Assurance Maladie CNAMGS'], 'AAA', null, null];
        yield 'corr. dépenses · Fonds Communs 4663-278' => [DomaineFlechage::CORRESP_DEPENSE, ['categorie' => 'Fonds Communs', 'compte' => '4663-278'], 'AS', null, null];
        yield 'corr. dépenses · libellé inexact' => [DomaineFlechage::CORRESP_DEPENSE, ['categorie' => 'CNAMGS'], 'NONE', 'CATEGORIE_SANS_REGLE', null];
        yield 'règlements · REG ANT titre 2 NAT 661901' => [DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'ANT', 'titre' => 2, 'nature' => 661901, 'mdr' => 101], 'B', null, null];
        yield 'règlements · REG ANT titre 2 NAT 661500' => [DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'ANT', 'titre' => 2, 'nature' => 661500, 'mdr' => 101], 'A', null, null];
        yield 'règlements · REG EX titre 3 NAT 611101' => [DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'EX', 'titre' => 3, 'nature' => 611101, 'mdr' => 101], 'Y', null, null];
        yield 'règlements · REG EX titre 4 NAT 645100' => [DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'EX', 'titre' => 4, 'nature' => 645100, 'mdr' => 101], 'AA', null, null];
        yield 'règlements · MDR 710 non retenu' => [DomaineFlechage::REGLEMENT, ['categorie' => 'REG', 'type' => 'EX', 'titre' => 3, 'nature' => 611101, 'mdr' => 710], 'NONE', null, null];
        yield 'règlements · AGC non retenu' => [DomaineFlechage::REGLEMENT, ['categorie' => 'AGC', 'type' => 'EX', 'titre' => 3, 'nature' => 611101, 'mdr' => 101], 'NONE', null, null];
        yield 'avances · C_NAT 51, compte de l\'exercice, C_NOP N' => [DomaineFlechage::AVANCE, ['compte' => '4701-25', 'c_nop' => 'N', 'nature' => 51, 'annee' => 2025], 'X', null, 3];
        yield 'crédits délégués · AD de l\'exercice' => [DomaineFlechage::CREDIT_DELEGUE, ['c_ref1' => '2501234567', 'c_ref2' => '0049  Nat:611101', 'c_nop' => 'N', 'prefixe_ad' => 25], 'AI', null, 3];
        yield 'crédits délégués · AD antérieur' => [DomaineFlechage::CREDIT_DELEGUE, ['c_ref1' => '2401234567', 'c_ref2' => '0049  Nat:611101', 'c_nop' => 'N', 'prefixe_ad' => 25], 'D1', null, 3];
        yield 'crédits délégués · C_NOP R' => [DomaineFlechage::CREDIT_DELEGUE, ['c_ref1' => '2501234567', 'c_ref2' => '611101', 'c_nop' => 'R', 'prefixe_ad' => 25], 'NONE', 'Opération d’ordre', null];
        yield 'crédits délégués · grande nature 66' => [DomaineFlechage::CREDIT_DELEGUE, ['c_ref1' => '2501234567', 'c_ref2' => '0049  Nat:661909', 'c_nop' => 'N', 'prefixe_ad' => 25], 'AI', null, 2];
    }

    /**
     * @param array<string, mixed> $entrees
     */
    #[DataProvider('cas')]
    public function testCas(DomaineFlechage $domaine, array $entrees, string $code, ?string $motif, ?int $titre): void
    {
        $res = $this->flechage->flecher($domaine, $entrees, new \DateTimeImmutable('2025-06-15'));

        self::assertSame($code, $res['code'], json_encode($res, JSON_UNESCAPED_UNICODE) ?: '');
        if ($motif !== null) {
            self::assertSame($motif, $res['motif']);
        }
        if ($titre !== null) {
            self::assertSame($titre, $res['titre']);
        }
    }

    public function testCreditDelegueSansCref2NatureZeroTitre2EtAnomalieSansRepliSurLAd(): void
    {
        $res = $this->flechage->flecher(DomaineFlechage::CREDIT_DELEGUE, [
            'c_ref1' => '2501661909',
            'c_ref2' => '',
            'c_nop' => 'N',
            'prefixe_ad' => 25,
        ], new \DateTimeImmutable('2025-06-15'));

        self::assertSame(0, $res['meta']['nature'], 'Pas de nature tirée du n° d\'AD.');
        self::assertSame(2, $res['titre'], 'Grande nature 0 : titre 2.');
        self::assertSame(['NATURE_ABSENTE'], $res['meta']['anomalies']);
        self::assertSame('courant', $res['meta']['type_exercice']);
    }

    public function testCreditDelegueAdAuFormatAnormalSignaleEtClasseArriere(): void
    {
        $res = $this->flechage->flecher(DomaineFlechage::CREDIT_DELEGUE, [
            'c_ref1' => '250800005',
            'c_ref2' => '611101',
            'c_nop' => 'N',
            'prefixe_ad' => 25,
        ], new \DateTimeImmutable('2025-06-15'));

        self::assertSame('arriéré', $res['meta']['type_exercice']);
        self::assertSame('AD_FORMAT_ANORMAL', $res['meta']['anomalie']);
        self::assertSame('D1', $res['code']);
    }
}
