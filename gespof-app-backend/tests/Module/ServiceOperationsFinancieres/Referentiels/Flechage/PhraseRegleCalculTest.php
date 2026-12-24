<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\LecteurCsvParametrable;
use App\Module\ServiceOperationsFinancieres\Referentiels\Parametrable\Support\TableDecision;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\PhraseRegleCalcul;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SegmentsFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\VocabulaireFlechage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Règles de fléchage en phrases : aucune syntaxe de cellule, aucun nom de colonne (brief §5).
 */
final class PhraseRegleCalculTest extends TestCase
{
    private static LecteurCsvParametrable $csv;

    public static function setUpBeforeClass(): void
    {
        self::$csv = LecteurCsvParametrable::depuisRacineProjet();
    }

    /** @return list<array{0: string}> */
    public static function tables(): array
    {
        // Tables des avances, affichées en lecture seule (règles du référentiel « Avances au budget »).
        return array_map(static fn (string $t): array => [$t], ['ABCD', 'TITRE_AB', 'TITRE_AVANCES']);
    }

    #[DataProvider('tables')]
    public function testAucunePhraseNeContientDeSyntaxeBrute(string $code): void
    {
        $table = self::$csv->compilerTable($code);
        $segments = SegmentsFlechage::segments($table);
        foreach ($table->regles as $i => $r) {
            $texte = PhraseRegleCalcul::phrase($table, $r, $segments[$i])
                .' '.PhraseRegleCalcul::sortieEnMots($code, SegmentsFlechage::sortie($table, $r))
                .' '.(PhraseRegleCalcul::note($r) ?? '');
            foreach (['|', '!', '>=', '<=', '(vide)', '..', 'NAT3', 'NAT4', 'C_NOP', 'CATEG', 'GNAT', 'AVANCE_EXERCICE', 'EST_COURANT', 'CODE_RENSEIGNE'] as $interdit) {
                self::assertStringNotContainsString($interdit, $texte, sprintf('%s %d : %s', $code, $r->priorite, $texte));
            }
        }
    }

    public function testPhrasesDesReglements(): void
    {
        $table = self::$csv->compilerTable('REGLEMENTS');
        $phrases = $this->parPriorite($table);

        self::assertSame('Règlements sur ordonnances payés par un poste autre que REG ou TPG', $phrases[10]);
        self::assertSame('Règlements sur ordonnances au mode de règlement 700 ou plus', $phrases[20]);
        self::assertSame("Règlements sur ordonnances d'un exercice antérieur, titre 2 · Personnel, nature commençant par 661", $phrases[120]);
        self::assertSame("Règlements sur ordonnances d'un exercice antérieur, titre 2 · Personnel, nature 669101, 664905, 664904, 661905 et 4 autres", $phrases[110]);
        self::assertSame("Règlements sur ordonnances de l'exercice, titre 3 · Biens et services, nature commençant par 611", $phrases[350]);
        self::assertSame("Règlements sur ordonnances d'un exercice antérieur : tous les autres", $phrases[220]);
        self::assertSame('Règlements sur ordonnances : tous les autres', $phrases[900]);
    }

    public function testPhrasesDesAutresTypes(): void
    {
        $abcd = $this->parPriorite(self::$csv->compilerTable('ABCD'));
        self::assertSame("Avances au budget qui sont des opérations d'ordre (ni N ni B)", $abcd[10]);
        self::assertSame("Avances au budget de l'exercice, nature IG 51", $abcd[110]);
        self::assertSame("Avances au budget d'un exercice antérieur, nature IG 31 ou 33", $abcd[200]);

        $cdel = $this->parPriorite(self::$csv->compilerTable('CDEL_CODE'));
        self::assertSame("Crédits délégués de l'exercice (n° d'AD de l'année)", $cdel[110]);

        $corr = $this->parPriorite(AncienneTableCorrespondants::table());
        self::assertSame('Correspondants catégorie « Fonds Communs », compte 4663-278', $corr[240]);

        $titreAb = $this->parPriorite(self::$csv->compilerTable('TITRE_AB'));
        self::assertSame('Avances et crédits délégués dont la nature commence par 20 à 26', $titreAb[150]);
    }

    public function testSortiesEnMots(): void
    {
        self::assertSame('jamais compté', PhraseRegleCalcul::sortieEnMots('REGLEMENTS', '(vide)'));
        self::assertSame('à traiter', PhraseRegleCalcul::sortieEnMots('CORR_DEPENSES', 'NONE'));
        self::assertSame('X', PhraseRegleCalcul::sortieEnMots('REGLEMENTS', 'X'));
        self::assertSame('titre 3 · Biens et services', PhraseRegleCalcul::sortieEnMots('TITRE_AB', '3'));
        self::assertSame('sans titre', PhraseRegleCalcul::sortieEnMots('TITRE_AB', '0'));
        self::assertSame('le titre déjà connu', PhraseRegleCalcul::sortieEnMots('TITRE_AVANCES', '=TITRE'));
        self::assertSame("de l'exercice", PhraseRegleCalcul::sortieEnMots('CDEL_EXERCICE', 'Courant'));
    }

    public function testCellulesEnMots(): void
    {
        self::assertSame('autre que REG ou TPG', PhraseRegleCalcul::celluleEnMots('!REG|TPG'));
        self::assertSame('700 ou plus', PhraseRegleCalcul::celluleEnMots('>=700'));
        self::assertSame('20 à 26', PhraseRegleCalcul::celluleEnMots('20..26'));
        self::assertSame('a, b ou c', PhraseRegleCalcul::celluleEnMots('a|b|c'));
        self::assertSame('a, b, c, d et 2 autres', PhraseRegleCalcul::celluleEnMots('a|b|c|d|e|f'));
    }

    public function testLibellesSrotEnCasseNormaleSiglesGardes(): void
    {
        self::assertSame("Main d'oeuvre non perm.", VocabulaireFlechage::libelleSrot("MAIN D'OEUVRE NON PERM."));
        self::assertSame('Solde perm.', VocabulaireFlechage::libelleSrot('. SOLDE PERM.'));
        self::assertSame('D. Transferts et subventions', VocabulaireFlechage::libelleSrot('D. TRANSFERTS ET SUBVENTIONS'));
        self::assertSame('CNSS', VocabulaireFlechage::libelleSrot('CNSS'));
        self::assertSame('Fonds de riposte COVID-19', VocabulaireFlechage::libelleSrot('FONDS DE RIPOSTE COVID-19'));
        self::assertSame('Depenses cabinet P.R.', VocabulaireFlechage::libelleSrot('DEPENSES CABINET P.R.'));
        self::assertSame('Dont ANGT', VocabulaireFlechage::libelleSrot('Dont ANGT'));
        self::assertSame('F.E.R.', VocabulaireFlechage::libelleSrot('F.E.R.'));
    }

    public function testNoteSansNomDeColonne(): void
    {
        self::assertSame('Testée avant nature à 3 chiffres = 661', VocabulaireFlechage::noteEnClair('Testée avant NAT3 = 661'));
        self::assertNull(VocabulaireFlechage::noteEnClair('  '));
    }

    /**
     * @return array<int, string>
     */
    private function parPriorite(TableDecision $table): array
    {
        $segments = SegmentsFlechage::segments($table);
        $out = [];
        foreach ($table->regles as $i => $r) {
            $out[$r->priorite] = PhraseRegleCalcul::phrase($table, $r, $segments[$i]);
        }

        return $out;
    }
}
