<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\SaisieRegleTraduction;
use App\Shared\Exception\DonneesInvalidesException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Éditeur guidé : saisie métier → cellules de la table de décision (brief §4.2).
 */
final class SaisieRegleTraductionTest extends TestCase
{
    public function testReglementDeLExerciceNaturesCommencantParQuatreChiffres(): void
    {
        $r = SaisieRegleTraduction::traduire([
            'type' => 'REGLEMENTS',
            'exercice' => 'exercice',
            'titre' => 3,
            'natures' => ['mode' => 'commencant', 'valeurs' => '6131'],
            'code' => 'X',
            'note' => ' Locations de bureaux ',
        ]);

        self::assertSame('REGLEMENTS', $r['table']);
        self::assertSame(['TYPE' => '', 'TITRE' => '3', 'NAT4' => '6131', 'CODE' => 'X'], $r['cellules']);
        self::assertSame('Locations de bureaux', $r['note']);
    }

    public function testReglementAnterieurNaturesTroisChiffresOuExactes(): void
    {
        $trois = SaisieRegleTraduction::traduire([
            'type' => 'REGLEMENTS', 'exercice' => 'anterieur', 'titre' => '4',
            'natures' => ['mode' => 'commencant', 'valeurs' => ['631', '646']], 'code' => 'F',
        ]);
        self::assertSame(['TYPE' => 'ANT', 'TITRE' => '4', 'NAT3' => '631|646', 'CODE' => 'F'], $trois['cellules']);

        $exactes = SaisieRegleTraduction::traduire([
            'type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 2,
            'natures' => ['mode' => 'exactes', 'valeurs' => '661103, 661107'], 'code' => 'O',
        ]);
        self::assertSame('661103|661107', $exactes['cellules']['NAT']);

        $toutes = SaisieRegleTraduction::traduire([
            'type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 5, 'code' => 'AH',
        ]);
        self::assertSame(['TYPE' => '', 'TITRE' => '5', 'CODE' => 'AH'], $toutes['cellules']);
        self::assertNull($toutes['note']);
    }

    public function testAvance(): void
    {
        $avance = SaisieRegleTraduction::traduire([
            'type' => 'ABCD', 'exercice' => 'anterieur', 'natures_ig' => '54; 55', 'code' => 'D',
        ]);
        self::assertSame(['AVANCE_EXERCICE' => 'faux', 'C_NAT' => '54|55', 'CODE' => 'D'], $avance['cellules']);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function saisiesRefusees(): array
    {
        return [
            'crédits délégués' => [['type' => 'CDEL_CODE', 'code' => 'AI'], 'deux règles fixes'],
            'type inconnu' => [['type' => 'TITRE_AB', 'code' => 'X'], "type d'opération"],
            'sans ligne' => [['type' => 'ABCD', 'natures_ig' => '51'], 'ligne SROT'],
            'sans exercice' => [['type' => 'REGLEMENTS', 'titre' => 3, 'code' => 'X'], "l'exercice"],
            'titre 7' => [['type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 7, 'code' => 'X'], 'titre'],
            'longueurs mêlées' => [['type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 3, 'natures' => ['mode' => 'commencant', 'valeurs' => '611 6131'], 'code' => 'X'], '3 ou 4 chiffres'],
            'nature exacte courte' => [['type' => 'REGLEMENTS', 'exercice' => 'exercice', 'titre' => 3, 'natures' => ['mode' => 'exactes', 'valeurs' => '6131'], 'code' => 'X'], '6 chiffres'],
            'nature IG à 3 chiffres' => [['type' => 'ABCD', 'exercice' => 'exercice', 'natures_ig' => '510', 'code' => 'X'], '2 chiffres'],
            'correspondant' => [['type' => 'CORR_DEPENSES', 'categorie' => 'X', 'code' => 'AO'], 'Référentiels › Correspondants'],
        ];
    }

    /**
     * @param array<string, mixed> $saisie
     */
    #[DataProvider('saisiesRefusees')]
    public function testSaisiesRefuseesParUnePhrase(array $saisie, string $message): void
    {
        $this->expectException(DonneesInvalidesException::class);
        $this->expectExceptionMessage($message);

        SaisieRegleTraduction::traduire($saisie);
    }
}
