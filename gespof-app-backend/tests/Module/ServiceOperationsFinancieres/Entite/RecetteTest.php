<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Entite;

use App\Module\ServiceOperationsFinancieres\Entite\Exercice;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\CategoriePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\RecettePetroliere;
use App\Module\ServiceOperationsFinancieres\Entite\Recette\SocietePetroliere;
use PHPUnit\Framework\TestCase;

/**
 * ECARTS E-23 — sous-classe concrète (Recette est abstraite).
 */
final class RecetteTest extends TestCase
{
    public function testSettersRecalculentMontantTotalEnBcmath(): void
    {
        $recette = $this->nouvelleRecettePetroliere();

        $recette->setMontantAutomatise('1234.56');
        $recette->setMontantAjustement('78.90');
        self::assertSame('1313.46', $recette->getMontantTotal());
    }

    public function testDateHorsExerciceEstRejetee(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->nouvelleRecettePetroliere(new \DateTimeImmutable('2024-01-15'));
    }

    private function nouvelleRecettePetroliere(
        ?\DateTimeImmutable $date = null,
    ): RecettePetroliere {
        $exercice = new Exercice(2025, '0.00');
        $societe = new SocietePetroliere('MAT-TEST', 'Société test');
        $categorie = new CategoriePetroliere('IS pétrole');

        return new RecettePetroliere(
            $exercice,
            $societe,
            $categorie,
            $date ?? new \DateTimeImmutable('2025-01-15'),
        );
    }
}
