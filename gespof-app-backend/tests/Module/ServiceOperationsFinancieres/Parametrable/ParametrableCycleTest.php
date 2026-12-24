<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Parametrable;

use App\Module\ServiceOperationsFinancieres\Enum\NatureReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\RoleColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Enum\TypeColonneReferentiel;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Repository\ReferentielRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\FlechageParametrableService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielLecteur;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielStructureService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReferentielVersionService;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Service\ReprendreReferentielParametrableService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Cycle métier référentiels paramétrables (mission §6, transaction annulée).
 */
final class ParametrableCycleTest extends KernelTestCase
{
    private EntityManagerInterface $em;
    private Connection $connection;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connection = $this->em->getConnection();
        $this->em->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->em->getConnection()->isTransactionActive()) {
            $this->em->rollback();
        }
        $this->em->close();
        parent::tearDown();
    }

    public function testRepriseIdempotenteEtReglements(): void
    {
        /** @var ReprendreReferentielParametrableService $reprise */
        $reprise = self::getContainer()->get(ReprendreReferentielParametrableService::class);
        $r1 = $reprise->reprendre();
        self::assertSame(0, $this->totalEcartsNonRegression($r1));

        $nbCas = (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM sof_referentiel_cas_test r JOIN sof_referentiel ref ON ref.id = r.referentiel_id WHERE ref.code = :code',
            ['code' => 'REGLEMENTS'],
        );
        self::assertSame(32720, $nbCas);

        $r2 = $reprise->reprendre();
        self::assertSame(0, $r2['crees']);
        self::assertSame(0, $r2['modifies']);

        /** @var FlechageParametrableService $flechage */
        $flechage = self::getContainer()->get(FlechageParametrableService::class);
        $res = $flechage->appliquer('REGLEMENTS', [
            'CATEG' => 'REG',
            'TYPE' => 'ANT',
            'TITRE' => 2,
            'NAT' => 661901,
            'MDR' => 101,
        ], new \DateTimeImmutable('2025-06-01'));
        self::assertSame('B', $res->sorties['CODE'] ?? '');
    }

    public function testPublicationMotifEtDateEffet(): void
    {
        $reprise = self::getContainer()->get(ReprendreReferentielParametrableService::class);
        $reprise->reprendre();

        /** @var ReferentielVersionService $versions */
        $versions = self::getContainer()->get(ReferentielVersionService::class);
        /** @var ReferentielRepository $refs */
        $refs = self::getContainer()->get(ReferentielRepository::class);
        /** @var FlechageParametrableService $flechage */
        $flechage = self::getContainer()->get(FlechageParametrableService::class);

        $ref = $refs->findOneByCode('REGLEMENTS');
        self::assertNotNull($ref);

        $brouillon = $versions->creerBrouillon($ref, new \DateTimeImmutable('2026-01-01'));

        // Entrées REG+ANT+1 : la règle 10 (!REG|TPG) ne s'applique pas ; 00100 donne C.
        $entrees = [
            'CATEG' => 'REG',
            'TYPE' => 'ANT',
            'TITRE' => 1,
            'NAT' => '',
            'MDR' => '',
        ];

        $versions->modifierLigne($brouillon, '00100', [
            'valeurs' => [
                'CATEG' => '',
                'TYPE' => 'ANT',
                'TITRE' => 1,
                'NAT' => '',
                'MDR' => '',
                'CODE' => 'X',
            ],
            'priorite' => 100,
        ]);

        try {
            $versions->publier($brouillon);
            self::fail('Publication sans motif aurait dû être refusée.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }

        $rapportAvant = $brouillon->getRapportNonRegression() ?? [];
        $nbEcarts = (int) ($rapportAvant['ecarts'] ?? 0);
        self::assertGreaterThanOrEqual(1, $nbEcarts);

        $publiee = $versions->publier($brouillon, null, 'Acceptation test Chef SOF');
        $rapport = $publiee->getRapportNonRegression() ?? [];
        self::assertSame($nbEcarts, (int) ($rapport['cas_mis_a_jour'] ?? 0));
        $motif = (string) ($publiee->getMotif() ?? '');
        self::assertStringContainsString('Acceptation', $motif);

        /** @var ReferentielLecteur $lecteur */
        $lecteur = self::getContainer()->get(ReferentielLecteur::class);
        $lecteur->reset();
        self::assertNotSame($publiee->getId(), $lecteur->versionEnVigueur('REGLEMENTS', new \DateTimeImmutable('2025-11-30'))?->getId());
        self::assertSame($publiee->getId(), $lecteur->versionEnVigueur('REGLEMENTS', new \DateTimeImmutable('2026-02-01'))?->getId());

        // La table appliquée vient du référentiel « Règlements sur ordonnances » : la version
        // publiée ici n'est pas appliquée.
        self::assertSame('C', $flechage->appliquer('REGLEMENTS', $entrees, new \DateTimeImmutable('2025-11-30'))->sorties['CODE'] ?? '');
        self::assertSame('C', $flechage->appliquer('REGLEMENTS', $entrees, new \DateTimeImmutable('2026-02-01'))->sorties['CODE'] ?? '');
    }

    public function testListeTestComptesPetrole(): void
    {
        /** @var ReferentielStructureService $structure */
        $structure = self::getContainer()->get(ReferentielStructureService::class);
        /** @var ReferentielVersionService $versions */
        $versions = self::getContainer()->get(ReferentielVersionService::class);
        /** @var ReferentielRepository $refs */
        $refs = self::getContainer()->get(ReferentielRepository::class);

        $ref = $structure->creerReferentiel([
            'code' => 'TEST_COMPTES_PETROLE',
            'libelle' => 'Test comptes pétrole',
            'nature' => NatureReferentiel::LISTE->value,
            'colonnes_cle' => ['COMPTE', 'NATURE'],
        ]);
        $structure->ajouterColonne($ref, [
            'code' => 'COMPTE',
            'libelle' => 'Compte',
            'role' => RoleColonneReferentiel::CLE->value,
            'type' => TypeColonneReferentiel::TEXTE->value,
            'systeme' => true,
        ]);
        $structure->ajouterColonne($ref, [
            'code' => 'NATURE',
            'libelle' => 'Nature',
            'role' => RoleColonneReferentiel::CLE->value,
            'type' => TypeColonneReferentiel::ENTIER->value,
        ]);
        $structure->ajouterColonne($ref, [
            'code' => 'TYPE',
            'libelle' => 'Type',
            'role' => RoleColonneReferentiel::ATTRIBUT->value,
            'type' => TypeColonneReferentiel::LISTE->value,
            'valeurs_autorisees' => ['RMP', 'IS'],
        ]);

        $version = $versions->creerBrouillon($ref, new \DateTimeImmutable('2025-01-01'));

        try {
            $versions->enregistrerLigne($version, ['valeurs' => [
                'COMPTE' => '4783-51',
                'NATURE' => '1',
                'TYPE' => 'RMP',
                'FICHIER' => 'x.csv',
            ]]);
            self::fail('Colonne non déclarée aurait dû être refusée.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }

        $structure->ajouterColonne($ref, [
            'code' => 'FICHIER',
            'libelle' => 'Fichier',
            'role' => RoleColonneReferentiel::ATTRIBUT->value,
            'type' => TypeColonneReferentiel::TEXTE->value,
        ]);
        $versions->enregistrerLigne($version, ['valeurs' => [
            'COMPTE' => '4783-51',
            'NATURE' => '1',
            'TYPE' => 'RMP',
            'FICHIER' => 'x.csv',
        ]]);

        try {
            $versions->enregistrerLigne($version, ['valeurs' => [
                'COMPTE' => '99',
                'NATURE' => 'abc',
                'TYPE' => 'RMP',
            ]]);
            self::fail('Entier invalide aurait dû être refusé.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }

        try {
            $versions->enregistrerLigne($version, ['valeurs' => [
                'COMPTE' => '4783-52',
                'NATURE' => '1',
                'TYPE' => 'INVALIDE',
                'FICHIER' => 'y.csv',
            ]]);
            self::fail('Valeur hors liste aurait dû être refusée.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }

        $compte = $refs->findOneByCode('TEST_COMPTES_PETROLE');
        self::assertNotNull($compte);
        $colCompte = null;
        foreach ($this->em->getRepository(\App\Module\ServiceOperationsFinancieres\Entite\Parametrable\ReferentielColonne::class)->findBy(['referentiel' => $compte]) as $col) {
            if ($col->getCode() === 'COMPTE') {
                $colCompte = $col;
            }
        }
        self::assertNotNull($colCompte);

        try {
            $structure->modifierColonne($colCompte, ['type' => TypeColonneReferentiel::ENTIER->value]);
            self::fail('Type colonne système aurait dû être refusé.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }

        $publiee = $versions->publier($version);
        self::assertSame('PUBLIEE', $publiee->getStatut()->value);

        try {
            $versions->enregistrerLigne($publiee, ['valeurs' => ['COMPTE' => '1', 'NATURE' => '2', 'TYPE' => 'RMP']]);
            self::fail('Modification version publiée refusée.');
        } catch (DonneesInvalidesException) {
            self::addToAssertionCount(1);
        }
    }

    /**
     * @param array<string, mixed> $rapport
     */
    private function totalEcartsNonRegression(array $rapport): int
    {
        $total = 0;
        foreach ($rapport['tables'] ?? [] as $t) {
            if (!\is_array($t['non_regression'] ?? null)) {
                continue;
            }
            $total += (int) ($t['non_regression']['ecarts'] ?? 0);
        }

        return $total;
    }
}