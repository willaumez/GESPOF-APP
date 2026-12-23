<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels\Flechage;

use App\Module\ServiceOperationsFinancieres\Enum\DomaineFlechage;
use App\Module\ServiceOperationsFinancieres\Referentiels\Support\Flechage\OngletsFlechage;
use PHPUnit\Framework\TestCase;

final class OngletsFlechageTest extends TestCase
{
    public function testValeursCiteesDansUneCelluleDeCondition(): void
    {
        self::assertSame(['REG', 'TPG'], OngletsFlechage::valeursCitees('!REG|TPG'));
        self::assertSame(['Assurance Maladie CNAMGS'], OngletsFlechage::valeursCitees(' Assurance Maladie CNAMGS '));
        self::assertSame([], OngletsFlechage::valeursCitees('>=700'));
        self::assertSame([], OngletsFlechage::valeursCitees('1..5'));
        self::assertSame([], OngletsFlechage::valeursCitees(''));
        self::assertSame([], OngletsFlechage::valeursCitees('(vide)'));
    }

    public function testChaqueDomaineASaChaineSonOngletEtSaNomenclature(): void
    {
        $chaines = [];
        foreach (OngletsFlechage::onglets() as $onglet) {
            foreach ($onglet['chaines'] as $c) {
                self::assertSame($onglet['onglet'], $c['domaine']->onglet());
                self::assertSame($c['code'], OngletsFlechage::chaine($c['domaine']));
                $chaines[] = $c['code'];
            }
        }
        self::assertCount(3, $chaines);
        self::assertSame(['av', 'ord', 'cd'], array_column(OngletsFlechage::onglets(), 'onglet'));
        self::assertNull(OngletsFlechage::chaine(DomaineFlechage::CORRESP_DEPENSE), 'Lu dans le référentiel.');
        self::assertSame('recettes', OngletsFlechage::nomenclature(DomaineFlechage::CORRESP_RECETTE));
        self::assertSame('depenses', OngletsFlechage::nomenclature(DomaineFlechage::CREDIT_DELEGUE));
        self::assertSame('CDEL_EXERCICE', OngletsFlechage::etapesAvantChaine(DomaineFlechage::CREDIT_DELEGUE)[0]['table']);
        // Les règlements sur ordonnances ont leur chaîne : plus de page « Dépenses automatisées ».
        self::assertNull(OngletsFlechage::pageDepenses(DomaineFlechage::REGLEMENT));
        self::assertNull(OngletsFlechage::pageDepenses(DomaineFlechage::CORRESP_DEPENSE));
    }
}
