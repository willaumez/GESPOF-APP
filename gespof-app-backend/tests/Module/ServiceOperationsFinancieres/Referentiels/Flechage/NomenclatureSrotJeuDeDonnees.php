<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Entite\Recette\RubriqueRecette;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\RubriqueDepense;
use App\Module\ServiceOperationsFinancieres\Enum\NatureDepense;
use App\Module\ServiceOperationsFinancieres\Enum\SectionRecette;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Extrait de la Nomenclature SROT pour les tests de la page « Règles de fléchage » (la base de
 * test n'a pas de nomenclature) : à créer dans une transaction annulée en fin de test.
 */
final class NomenclatureSrotJeuDeDonnees
{
    public static function creer(EntityManagerInterface $em): void
    {
        $ant = new RubriqueDepense('DEP-G01', 'Depenses Sur Exercices Antérieurs', NatureDepense::EX_ANTERIEUR, null, true, 1);
        $persA = new RubriqueDepense('DEP-G02', 'A. DEPENSES DE PERSONNEL Ex Ant', NatureDepense::EX_ANTERIEUR, $ant, true, 2);
        $lignes = [$ant, $persA];
        foreach ([['A', 'SOLDE PERM.'], ['B', "MAIN D'OEUVRE NON PERM."], ['B2', 'AUTRES']] as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::EX_ANTERIEUR, $persA, false, 3 + $i);
        }
        $transferts = new RubriqueDepense('DEP-G03', 'D. TRANSFERTS ET SUBVENTIONS', NatureDepense::EX_ANTERIEUR, $ant, true, 10);
        $lignes[] = $transferts;
        $lignes[] = new RubriqueDepense('DEP-G04', 'RAPPELS PENSIONS', NatureDepense::EX_ANTERIEUR, $transferts, true, 11);
        $lignes[] = new RubriqueDepense('G1', 'CLUB DE LIBREVILLE', NatureDepense::EX_ANTERIEUR, $transferts, false, 12);
        $invest = new RubriqueDepense('I', "E. DEPENSES D'INVESTISSEMENT", NatureDepense::EX_ANTERIEUR, $ant, false, 13);
        $lignes[] = $invest;
        $lignes[] = new RubriqueDepense('J', 'Dont ANGT', NatureDepense::EX_ANTERIEUR, $invest, false, 14);
        foreach ([['C', 'B. DETTE PUBLIQUE'], ['D', 'C1. BIENS ET SERVICES'], ['D1', 'C2. CREDITS DELEGUES'], ['M', 'H. AUTRES DEPENSES']] as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::EX_ANTERIEUR, $ant, false, 20 + $i);
        }
        foreach ([['E', 'BOURSES ET STAGES'], ['F', 'SUBVENTIONS'], ['G', 'COTIS. INTERNATIONALES'], ['H', 'AUTRES']] as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::EX_ANTERIEUR, $transferts, false, 30 + $i);
        }

        $ex = new RubriqueDepense('DEP-G06', 'Depenses Sur Exercice', NatureDepense::EXERCICE_COURANT, null, true, 100);
        $bs = new RubriqueDepense('DEP-G11', 'C. BIENS ET SERVICES', NatureDepense::EXERCICE_COURANT, $ex, true, 101);
        $lignes[] = $ex;
        $lignes[] = $bs;
        foreach ([['V', 'SERVICES PUBLICS'], ['W', 'DETTES CROISEES'], ['X', 'LOCATIONS'], ['Y', 'TRANSPORTS ET DEPLACEMENTS'], ['Z', 'AUTRES BIENS ET SERVICES']] as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::EXERCICE_COURANT, $bs, false, 102 + $i);
        }
        $codesExercice = [
            ['N', 'SOLDE PERMANENTE'], ['O', 'AUTRES'], ['S', 'BUDGET'], ['AA', 'BOURSES ET STAGES'], ['AB', 'SUBVENTIONS'],
            ['AC', 'COTIS. INTERNATIONALES'], ['AE', 'DEPENSES DE SECURITE'], ['AG', 'AUTRES'], ['AH', "E. DEPENSES D'INVESTISSEMENT"],
            ['AI', 'G. CREDITS DELEGUES'], ['AJ', 'H. AGENCES COMPTABLES'], ['AK1', 'Budget'], ['AK2', 'Aide à la restructuration'],
        ];
        foreach ($codesExercice as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::EXERCICE_COURANT, $ex, false, 110 + $i);
        }
        $lignes[] = new RubriqueDepense('DEP-G19', 'TOTAL DES DEPENSES BUDGETAIRES', NatureDepense::EXERCICE_COURANT, null, true, 199, null, false);

        $sansOrdo = new RubriqueDepense('DEP-G20', 'Dépenses Sans ordonnancement', NatureDepense::SANS_ORDONNANCEMENT, null, true, 200);
        $lignes[] = $sansOrdo;
        $codesSans = [
            ['AL', 'ASSURANCE MALADIE'], ['AM', 'FONDS DE DEV. DU SPORT'], ['AN', 'CNSS'], ['AO', 'AUTRES CORRESPONDANTS'],
            ['AP', 'CAUTIONS'], ['AQ', 'CONSIGNATIONS'], ['AR', 'REMB. EXCEDENTS'], ['AS', 'BONUS'], ['AT', "PRIMES D'INCITATION"],
            ['AU', 'FONDS EQUIPEMENT'], ['AV', 'FONDS DIVERS'], ['AW', 'F.E.R.'], ['AX', 'COLLECTIVITES LOCALES'],
            ['AY', 'AUTRES OPERATIONS DE TRESORERIE'],
        ];
        foreach ($codesSans as $i => [$code, $lib]) {
            $lignes[] = new RubriqueDepense($code, $lib, NatureDepense::SANS_ORDONNANCEMENT, $sansOrdo, false, 201 + $i);
        }

        $petrole = new RubriqueRecette('REC-G01', 'PETROLE', SectionRecette::PETROLE, null, true, 1);
        $lignes[] = $petrole;
        $lignes[] = new RubriqueRecette('103', '. I.S. PETROLE', SectionRecette::PETROLE, $petrole, false, 2);
        $nonBudg = new RubriqueRecette('REC-G15', 'Recettes non budgétaires', SectionRecette::NON_BUDGETAIRE, null, true, 10);
        $lignes[] = $nonBudg;
        foreach ([['AZ', 'Agences comptables'], ['AAA', 'Correspondants'], ['AAB', 'Dépôt de cautions'], ['AAC', 'Consignations'], ['AAD', 'Excédents de versement'], ['AAE', 'Fonds communs'], ['AAG', 'Collectivités Locales']] as $i => [$code, $lib]) {
            $lignes[] = new RubriqueRecette($code, $lib, SectionRecette::NON_BUDGETAIRE, $nonBudg, false, 11 + $i);
        }

        foreach ($lignes as $l) {
            $em->persist($l);
        }
        $em->flush();
        $em->clear();
    }
}
