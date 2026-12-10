<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Referentiels;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofPageOracleCatalogue;
use App\Module\ServiceOperationsFinancieres\Entite\Referentiel\CompteExtraction;
use App\Module\ServiceOperationsFinancieres\Enum\FamilleCompteExtraction;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CodeBeacRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Repository\CompteExtractionRepository;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionPrerequis;
use App\Module\ServiceOperationsFinancieres\Referentiels\Service\ComptesExtractionProvider;
use PHPUnit\Framework\TestCase;

final class ComptesExtractionPrerequisTest extends TestCase
{
    public function testBloquePageDouanesSansComptes(): void
    {
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturn([]);
        $prerequis = new ComptesExtractionPrerequis(
            new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class)),
        );

        $msg = $prerequis->messagePourPage(SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT);
        self::assertNotNull($msg);
        self::assertStringContainsString('Douanes', $msg);
        self::assertStringContainsString('Comptes d’extraction', $msg);
    }

    public function testAutoriseQuandFamillePresente(): void
    {
        $douane = new CompteExtraction(FamilleCompteExtraction::DOUANE, '4784-11', 'Crédit');
        $repo = $this->createMock(CompteExtractionRepository::class);
        $repo->method('listerActifs')->willReturnCallback(
            static function (FamilleCompteExtraction $f) use ($douane): array {
                return $f === FamilleCompteExtraction::DOUANE ? [$douane] : [];
            },
        );
        $prerequis = new ComptesExtractionPrerequis(
            new ComptesExtractionProvider($repo, $this->createMock(CodeBeacRepository::class)),
        );

        self::assertNull($prerequis->messagePourPage(SofPageOracleCatalogue::RECETTES_DOUANES_RAPPROCHEMENT));
        self::assertNull($prerequis->messagePourPreset('ig-douanes'));
        self::assertNotNull($prerequis->messagePourPreset('ig-tva'));
    }
}
