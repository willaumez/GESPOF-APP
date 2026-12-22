<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\ScriptPoolSof;
use App\Module\ServiceOperationsFinancieres\Commun\Support\PlageDates;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\OperationPetrole as Op;
use App\Module\ServiceOperationsFinancieres\Recettes\Petrole\TraitementPetroleService;
use App\Module\ServiceOperationsFinancieres\Recettes\RapprochementService;
use App\Shared\Exception\DonneesInvalidesException;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\EntityManagerInterface;
use DoctrineMigrations\Version20261214150000;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Chaîne des recettes pétrolières : référentiel (étape 0), codage, qualification, doublons,
 * consolidation et conservation, sur un jeu d'opérations construit à la main
 * (données écrites dans une transaction annulée).
 */
final class TraitementPetroleTest extends KernelTestCase
{
    private Connection $connexion;

    protected static function getKernelClass(): string
    {
        return \App\Kernel::class;
    }

    protected function setUp(): void
    {
        self::bootKernel();
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get(EntityManagerInterface::class);
        $this->connexion = $em->getConnection();
        $this->connexion->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connexion->isTransactionActive()) {
            $this->connexion->rollBack();
        }
        parent::tearDown();
    }

    public function testMigrationEtape0RejoueeDeuxFoisDonne39CouplesSansRecreer(): void
    {
        foreach (['TRANSFERT', 'IS', 'DIV', 'RMP', 'RS', 'PO', 'DISC', 'PIPES'] as $i => $code) {
            $this->connexion->executeStatement(
                'INSERT INTO sof_type_recette_petroliere (code, libelle, ordre, actif) VALUES (:code, :code, :ordre, true)
                 ON CONFLICT (code) DO NOTHING',
                ['code' => $code, 'ordre' => $i + 1],
            );
        }
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille = 'PETROLE'");
        // Un couple déjà là mais désactivé, comme après l'ancienne migration de réduction.
        $this->connexion->executeStatement(
            "INSERT INTO sof_compte_extraction (famille, compte, nature, libelle, type, type_recette_code,
                 bancaire_seulement, actif, ordre, valide_au, cree_le)
             VALUES ('PETROLE', '4783-52', '1', 'RMP Contentieux Courant', 'RMP', 'RMP', false, false, 25,
                 DATE '2025-12-31', LOCALTIMESTAMP(0))",
        );

        $premiere = $this->jouerMigrationEtape0();
        self::assertSame(39, $this->compterCouples(), '39 couples après la première exécution');
        self::assertSame(39, $this->compterCouples(actifs: true), 'tous actifs, le couple désactivé compris');
        self::assertGreaterThan(0, $premiere);

        $seconde = $this->jouerMigrationEtape0();
        self::assertSame(0, $seconde, 'rejouée, la migration ne crée ni ne modifie rien');
        self::assertSame(39, $this->compterCouples());

        $nonDates = (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_compte_extraction WHERE famille = 'PETROLE' AND valide_au IS NULL",
        );
        self::assertSame(39, $nonDates, 'pas de date de validité : actif vaut pour toutes les périodes');
        self::assertSame(
            'RMP',
            $this->connexion->fetchOne("SELECT type_recette_code FROM sof_code_beac WHERE code = '2000'"),
        );
    }

    /**
     * Jeu de janvier 2022, une ligne par cas :
     *  L1 4783-51 N1 (RMP, OP BEAC même n° de règlement), L2 4751-101 N83 (PIPES),
     *  L3 4783-51 N6 société sans ligne RS (société non prévue), L4 4783-1 N1 société rattachée,
     *  L5 matricule inconnu, L6 nature inconnue sur 4783-51 (hors couple),
     *  T1 / T2 transferts 1812-201 de même montant (un seul paiement OP BEAC), T3 transfert
     *  sans preuve (non qualifié à la clôture), D47 4781-51 N4 doublon de T1, NA transfert non pétrolier.
     */
    public function testChaineCompleteSurUnJeuConstruitALaMain(): void
    {
        $this->preparerReferentiel();
        $service = $this->serviceAvecOracle();
        $plage = new PlageDates(new \DateTimeImmutable('2022-01-01'), new \DateTimeImmutable('2022-01-31'));

        $synthese = $service->extraire($plage);
        self::assertSame(11, $synthese['extraction']['operations']);
        self::assertSame(11, $synthese['extraction']['creees']);
        $ops = $this->operationsParReglement();

        // 1. Codage : type du couple, société rattachée comptée sur la principale.
        self::assertSame([Op::RETENUE, 'RMP', '774715'], $this->etat($ops['14000001']), '4783-51 N1 → RMP');
        self::assertSame([Op::RETENUE, 'PIPES', '774715'], $this->etat($ops['14000002']), '4751-101 N83 → PIPES');
        self::assertSame([Op::RETENUE, 'RMP', '774715'], $this->etat($ops['14000004']), '796937 compté sur 774715');
        // 2. Non pétroliers.
        self::assertSame(Op::ECARTEE_NON_PETROLIERE, $ops['14000005']['statut']);
        self::assertSame(Op::ECARTEE_NON_PETROLIERE, $ops['14000014']['statut']);
        // 4. Hors couple : hors totaux, alerte regroupée.
        self::assertSame([Op::HORS_COUPLE, null, '774715'], $this->etat($ops['14000006']));
        $alerte = $this->alerte($synthese, 'hors_couple');
        self::assertSame(['4783-51', '99', 1, '70000.00'], [$alerte['compte'], $alerte['nature'], $alerte['nombre'], $alerte['montant']]);
        // 3. Proposition OP BEAC : n° de règlement → 100 et type du code motif ; un paiement pour une ligne.
        self::assertSame([Op::A_QUALIFIER, 100, 'IS'], [$ops['14000010']['statut'], $ops['14000010']['score'], $ops['14000010']['type_propose']]);
        self::assertNull($ops['14000011']['beac_cle'], 'le même paiement OP BEAC ne justifie pas une seconde ligne');
        self::assertSame(100, $ops['14000001']['score']);

        // Qualification : valider les propositions à 100.
        self::assertSame(1, $service->decider($plage, ['action' => 'valider_100'])['nombre']);
        // Un transfert sans proposition ne se valide pas sans preuve.
        try {
            $service->decider($plage, ['action' => 'valider', 'ids' => [$ops['14000011']['id']], 'type' => 'IS']);
            self::fail('Une qualification sans preuve doit être refusée.');
        } catch (DonneesInvalidesException $e) {
            self::assertArrayHasKey('preuve', $e->getErreurs());
        }
        $service->decider($plage, ['action' => 'ecarter', 'ids' => [$ops['14000011']['id']], 'motif' => 'Doublon de saisie au guichet']);
        $ops = $this->operationsParReglement();
        self::assertSame([Op::QUALIFIEE, 'IS', '790335'], $this->etat($ops['14000010']));
        self::assertSame([Op::DECISION_VALIDEE, Op::PREUVE_OP_BEAC], [$ops['14000010']['decision'], $ops['14000010']['preuve_type']]);
        self::assertSame(Op::ECARTEE_MOTIF, $ops['14000011']['statut']);
        // 5. Doublon 18 / 47 : la ligne 47 est écartée, liée à sa ligne 18.
        self::assertSame(Op::ECARTEE_DOUBLON, $ops['14000012']['statut']);
        self::assertSame($ops['14000010']['id'], $ops['14000012']['doublon_de_id']);
        $service->decider($plage, ['action' => 'annuler_doublon', 'ids' => [$ops['14000012']['id']]]);
        self::assertSame(Op::RETENUE, $this->operationsParReglement()['14000012']['statut'], 'doublon annulé : la ligne 47 reste retenue');
        $service->decider($plage, ['action' => 'retablir_doublon', 'ids' => [$ops['14000012']['id']]]);

        // Relance : décisions conservées, aucune ligne en double.
        $relance = $service->extraire($plage);
        self::assertSame([0, 11, 0], [$relance['extraction']['creees'], $relance['extraction']['mises_a_jour'], $relance['extraction']['retirees']]);
        self::assertSame(11, (int) $this->connexion->fetchOne('SELECT count(*) FROM sof_petrole_operation'));
        $ops = $this->operationsParReglement();
        self::assertSame(Op::QUALIFIEE, $ops['14000010']['statut']);
        self::assertSame(Op::ECARTEE_MOTIF, $ops['14000011']['statut']);
        self::assertSame(Op::ECARTEE_DOUBLON, $ops['14000012']['statut']);

        // Clôture : le transfert encore à qualifier est écarté.
        $synthese = $service->cloturer($plage);
        self::assertSame(Op::ECARTEE_NON_QUALIFIEE, $this->operationsParReglement()['14000013']['statut']);
        $statuts = array_column($synthese['statuts'], 'montant', 'statut');
        self::assertSame('2000000.00', $statuts[Op::RETENUE]);
        self::assertSame('800000.00', $statuts[Op::QUALIFIEE]);
        self::assertSame('70000.00', $statuts[Op::HORS_COUPLE]);
        self::assertSame('0.00', $statuts[Op::A_QUALIFIER]);

        // Conservation : extrait = retenu + écartées + hors couple + à qualifier.
        $c = $synthese['conservation'];
        self::assertSame('4585000.00', $c['extrait']);
        self::assertSame(['2800000.00', '1715000.00', '70000.00', '0.00'], [$c['retenu'], $c['ecarte'], $c['hors_couple'], $c['a_qualifier']]);
        self::assertTrue($c['equilibre']);
        self::assertSame('0.00', $c['ecart']);

        // Contrôle OP BEAC par type, paiement non rapproché.
        $controle = array_column($synthese['controle_beac']['types'], null, 'type');
        self::assertSame(['800000.00', '800000.00', '0.00'], [$controle['IS']['op_beac'], $controle['IS']['gespof'], $controle['IS']['ecart']]);
        self::assertSame('200000.00', $controle['RMP']['ecart']);
        self::assertSame(['GM|3|20220110'], array_column($synthese['controle_beac']['non_rapproches'], 'cle'));

        // 6-7. RD Model : société sans ligne RS → « Société non prévue », total du bloc inchangé.
        $rd = $service->rdModel($plage);
        $blocs = array_column($rd['blocs'], null, 'type');
        self::assertArrayNotHasKey('TRANSFERT', $blocs);
        self::assertSame('300000.00', $blocs['RS']['total']);
        $nonPrevue = array_values(array_filter($blocs['RS']['lignes'], static fn (array $l): bool => $l['genre'] === 'non_prevue'));
        self::assertSame('300000.00', $nonPrevue[0]['total']);
        self::assertSame('300000.00', $nonPrevue[0]['montants'][0]);
        self::assertSame('1200000.00', $blocs['RMP']['total']);
        self::assertSame('800000.00', $blocs['IS']['total']);
        self::assertSame('2800000.00', $rd['pied']['total_net']['total']);

        // 8. Report SROT : la somme de chaque bloc va sur sa ligne SROT, par mois.
        $srot = $this->connexion->fetchAllKeyValue(
            "SELECT rubrique_code, sum(montant) FROM sof_ligne_flechee WHERE source_table = 'petrole_traitement' AND mois = 1 GROUP BY rubrique_code ORDER BY 1",
        );
        self::assertSame(['103' => '800000.00', '261' => '1200000.00', '263' => '300000.00', '266' => '500000.00'], $srot);

        // Rapprochement SRP/DRAP : un montant DOMF par type du référentiel (ligne SROT), égal aux
        // montants retenus du mois par la chaîne.
        $periodeId = (int) $this->connexion->fetchOne('SELECT id FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1');
        /** @var RapprochementService $rapprochement */
        $rapprochement = self::getContainer()->get(RapprochementService::class);
        $domf = array_column($rapprochement->listerPetrole($periodeId)['lignes'], 'montant_domf', 'cle');
        self::assertSame(['IS', 'RS', 'DIV', 'RMP', 'PO', 'PIPES', 'DISC'], array_keys($domf));
        self::assertSame(
            ['800000.00', '300000.00', '0.00', '1200000.00', '0.00', '500000.00', '0.00'],
            array_values($domf),
        );

        // Exécution clôturée : plus de décision ni de relance.
        $this->expectException(DonneesInvalidesException::class);
        $service->extraire($plage);
    }

    public function testUnMemePaiementOpBeacNeJustifieQuUneLigne(): void
    {
        /** @var TraitementPetroleService $service */
        $service = self::getContainer()->get(TraitementPetroleService::class);
        $referentiel = $this->referentielMinimal();
        $paiement = ['cle' => 'P', 'd_oper' => '2022-01-05', 'd_cpta' => '2022-01-05', 'code_motif' => '1000', 'montant' => '800000', 'n_regl' => '99', 'n_mattir' => '790335'];
        $transfert = static fn (string $cle, string $regl): array => [
            'cle' => $cle, 'd_cpta' => '2022-01-05', 'n_regl' => $regl, 'compte' => '1812-201', 'nature' => null,
            'matricule' => '790335', 'montant' => '800000.00',
        ];

        $codees = $service->coder([$transfert('A', '1'), $transfert('B', '2')], $referentiel, [$paiement], false);

        self::assertSame(['P', null], array_column($codees, 'beac_cle'));
        self::assertSame([70, null], array_column($codees, 'score'), 'montant et date : 70');
        self::assertSame(['IS', null], array_column($codees, 'type_propose'));
    }

    /**
     * @return array{types: array<string, array<string, mixed>>, couples: list<array<string, mixed>>, societes: array<string, array<string, mixed>>, codes_beac: array<string, string>, societes_types: list<array<string, mixed>>}
     */
    private function referentielMinimal(): array
    {
        $type = static fn (string $code, ?string $srot, int $ordre): array => [
            'code' => $code, 'libelle' => $code, 'ligne_srot' => $srot, 'ligne_srot_libelle' => null, 'ordre' => $ordre, 'actif' => true,
        ];

        return [
            'types' => ['IS' => $type('IS', '103', 1), 'TRANSFERT' => $type('TRANSFERT', null, 8)],
            'couples' => [['compte' => '1812-201', 'nature' => null, 'type' => 'TRANSFERT', 'libelle' => 'Transferts']],
            'societes' => ['790335' => ['matricule' => '790335', 'nom' => 'TOTAL', 'nif' => null, 'actif' => true, 'principale' => null]],
            'codes_beac' => ['1000' => 'IS'],
            'societes_types' => [],
        ];
    }

    private function preparerReferentiel(): void
    {
        foreach (['103' => 'I.S. PETROLE', '211' => 'DIVIDENDES', '261' => 'REDEVANCE', '262' => 'PROFIT OIL',
            '263' => 'REDEVANCE SUPERFICIAIRE', '264' => 'DISCOUNT', '266' => 'AUTRES RECETTES PETROLIERES'] as $code => $libelle) {
            $this->connexion->executeStatement(
                "INSERT INTO sof_rubrique_recette (code, libelle, niveau, section, code_synthetique, ordre, actif)
                 VALUES (:code, :libelle, 4, 'petrole', false, 0, true) ON CONFLICT (code) DO UPDATE SET actif = true",
                ['code' => $code, 'libelle' => '. '.$libelle],
            );
        }
        $this->connexion->executeStatement('DELETE FROM sof_petrole_execution');
        $this->connexion->executeStatement('DELETE FROM sof_code_beac');
        $this->connexion->executeStatement('DELETE FROM sof_societe_type_petrole');
        $this->connexion->executeStatement("DELETE FROM sof_compte_extraction WHERE famille = 'PETROLE'");
        $this->connexion->executeStatement('UPDATE sof_type_recette_petroliere SET actif = false');
        foreach ([['IS', 'I.S. PETROLE', '103', 1], ['RS', 'REDEVANCE superficiaire', '263', 2], ['DIV', 'DIVIDENDES', '211', 3],
            ['RMP', 'RMP', '261', 4], ['PO', 'PROFIT OIL', '262', 5], ['PIPES', 'PIPES', '266', 6],
            ['DISC', 'DISCOUNT ET BONI', '264', 7], ['TRANSFERT', 'TRANSFERTS', null, 8]] as [$code, $libelle, $srot, $ordre]) {
            $this->connexion->executeStatement(
                'INSERT INTO sof_type_recette_petroliere (code, libelle, ligne_srot_code, ordre, actif) VALUES (:code, :libelle, :srot, :ordre, true)
                 ON CONFLICT (code) DO UPDATE SET libelle = EXCLUDED.libelle, ligne_srot_code = EXCLUDED.ligne_srot_code, ordre = EXCLUDED.ordre, actif = true',
                ['code' => $code, 'libelle' => $libelle, 'srot' => $srot, 'ordre' => $ordre],
            );
        }
        $this->jouerMigrationEtape0();

        foreach ([['774715', 'PERENCO OIL & GAS GABON', null], ['796937', 'PERENCO (2e matricule)', '774715'],
            ['790335', 'TOTAL GABON', null], ['783618', 'MAUREL & PROM', null]] as [$matricule, $nom, $principale]) {
            $this->connexion->executeStatement(
                'INSERT INTO sof_societe_petroliere (matricule, nom, petrole, liste_tva, actif, societe_principale_matricule)
                 VALUES (:m, :nom, true, false, true, :p)
                 ON CONFLICT (matricule) DO UPDATE SET nom = EXCLUDED.nom, actif = true, societe_principale_matricule = EXCLUDED.societe_principale_matricule',
                ['m' => $matricule, 'nom' => $nom, 'p' => $principale],
            );
        }
        foreach ([['IS', '774715', 1], ['IS', '790335', 2], ['RMP', '774715', 1], ['RMP', '790335', 2],
            ['RS', '774715', 1], ['PIPES', '774715', 1], ['DIV', '790335', 1]] as [$type, $matricule, $ordre]) {
            $this->connexion->executeStatement(
                'INSERT INTO sof_societe_type_petrole (type_code, societe_matricule, ordre) VALUES (:t, :m, :o)',
                ['t' => $type, 'm' => $matricule, 'o' => $ordre],
            );
        }
        $this->connexion->executeStatement(
            "INSERT INTO sof_exercice (annee, balance_initiale, prefixe_ad, delai_arriere_jours, statut)
             VALUES (2022, 0, 22, 0, 'ouvert') ON CONFLICT (annee) DO NOTHING",
        );
        $this->connexion->executeStatement(
            "INSERT INTO sof_periode (exercice_annee, mois, statut) SELECT 2022, 1, 'ouverte'
             WHERE NOT EXISTS (SELECT 1 FROM sof_periode WHERE exercice_annee = 2022 AND mois = 1)",
        );
    }

    private function serviceAvecOracle(): TraitementPetroleService
    {
        $ig = static fn (string $regl, string $compte, ?string $nature, string $matricule, string $montant, string $date = '05/01/2022'): array => [
            'C_PCA' => '1', 'D_CPTA' => $date, 'N_REGL' => $regl, 'N_LIG_R' => '1', 'N_OP' => 'OP'.$regl,
            'N_MATTIR' => $matricule, 'C_IT' => $compte, 'C_NAT' => $nature, 'M_REGL' => $montant, 'C_NOP' => 'B',
            'L_TIERS' => 'Tiers '.$matricule, 'L_NP' => null,
        ];
        $oracle = $this->createMock(ScriptPoolSof::class);
        $oracle->method('extraireRecettesPetrolieresVidr')->willReturn([
            $ig('14000001', '4783-51', '1', '774715', '1000000'),
            $ig('14000002', '4751-101', '83', '774715', '500000'),
            $ig('14000003', '4783-51', '6', '783618', '300000'),
            $ig('14000004', '4783-1', '01', '796937', '200000'),
            $ig('14000005', '4781-11', '11', '999999', '50000'),
            $ig('14000006', '4783-51', '99', '774715', '70000'),
            $ig('14000010', '1812-201', null, '790335', '800000'),
            $ig('14000011', '1812-201', null, '790335', '800000'),
            $ig('14000012', '4781-51', '4', '790335', '800000', '06/01/2022'),
            $ig('14000013', '1812-201', null, '774715', '40000', '07/01/2022'),
            $ig('14000014', '1812-201', null, '999998', '25000'),
        ]);
        $paiement = static fn (string $doc, string $date, string $code, string $montant, string $regl, string $matricule): array => [
            'ORIG' => 'GM', 'N_DOC' => $doc, 'D_OPER' => $date, 'D_CPTA' => $date, 'CODE_MOTIF' => $code,
            'LIBELLE_MOTIF' => 'Motif '.$code, 'MONTANT' => $montant, 'N_REGL' => $regl, 'N_MATTIR' => $matricule,
            'L_TIERS' => 'Tiers', 'C_REF' => null,
        ];
        $oracle->method('extraireRecettesPetrolieresPaiementsOpBeac')->willReturn([
            $paiement('1', '05/01/2022', '1000', '800000', '14000010', '790335'),
            $paiement('2', '05/01/2022', '2000', '1000000', '14000001', '774715'),
            $paiement('3', '10/01/2022', '4000', '999', '14999999', '783618'),
        ]);
        self::getContainer()->set(ScriptPoolSof::class, $oracle);

        /** @var TraitementPetroleService $service */
        $service = self::getContainer()->get(TraitementPetroleService::class);

        return $service;
    }

    /**
     * @return array<string, array<string, mixed>> par n° de règlement
     */
    private function operationsParReglement(): array
    {
        $out = [];
        foreach ($this->connexion->fetchAllAssociative('SELECT * FROM sof_petrole_operation') as $l) {
            $l['id'] = (int) $l['id'];
            $l['score'] = $l['score'] !== null ? (int) $l['score'] : null;
            $l['doublon_de_id'] = $l['doublon_de_id'] !== null ? (int) $l['doublon_de_id'] : null;
            $out[(string) $l['n_regl']] = $l;
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $op
     *
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function etat(array $op): array
    {
        return [$op['statut'], $op['type_code'], $op['societe_matricule']];
    }

    /**
     * @param array<string, mixed> $synthese
     *
     * @return array<string, mixed>
     */
    private function alerte(array $synthese, string $genre): array
    {
        foreach ($synthese['alertes'] as $a) {
            if ($a['genre'] === $genre) {
                return $a;
            }
        }
        self::fail('Alerte absente : '.$genre);
    }

    private function jouerMigrationEtape0(): int
    {
        require_once dirname(__DIR__, 3).'/migrations/Version20261214150000.php';
        $migration = new Version20261214150000($this->connexion, new NullLogger());
        $migration->up(new Schema());

        $lignes = 0;
        foreach ($migration->getSql() as $requete) {
            $lignes += (int) $this->connexion->executeStatement(
                $requete->getStatement(),
                $requete->getParameters(),
                $requete->getTypes(),
            );
        }

        return $lignes;
    }

    private function compterCouples(bool $actifs = false): int
    {
        return (int) $this->connexion->fetchOne(
            "SELECT count(*) FROM sof_compte_extraction WHERE famille = 'PETROLE'".($actifs ? ' AND actif' : ''),
        );
    }
}
