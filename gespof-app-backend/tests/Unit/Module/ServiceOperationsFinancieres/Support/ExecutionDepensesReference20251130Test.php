<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module\ServiceOperationsFinancieres\Support;

use PHPUnit\Framework\TestCase;

/**
 * Tests chiffrés §5.1 / §5.2 — skip jusqu’au dépôt des fixtures 2025-11-30.
 */
final class ExecutionDepensesReference20251130Test extends TestCase
{
    public function testFixturesPresentesOuSkip(): void
    {
        $dir = dirname(__DIR__, 5).'/fixtures/sof/2025-11-30';
        if (!is_dir($dir)) {
            self::markTestSkipped(
                'Fixtures absentes : tests/fixtures/sof/2025-11-30/ (SPEC §5.1 / §5.2).',
            );
        }
        self::assertDirectoryExists($dir);
    }
}
