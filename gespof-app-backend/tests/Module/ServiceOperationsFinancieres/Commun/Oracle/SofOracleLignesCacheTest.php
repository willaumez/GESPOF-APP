<?php

declare(strict_types=1);

namespace App\Tests\Module\ServiceOperationsFinancieres\Commun\Oracle;

use App\Module\ServiceOperationsFinancieres\Commun\Oracle\LectureOracleException;
use App\Module\ServiceOperationsFinancieres\Commun\Oracle\SofOracleLignesCache;
use App\Shared\Config\AppConfig;
use App\Shared\Exception\DonneesInvalidesException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;

final class SofOracleLignesCacheTest extends TestCase
{
    private const CLE = 'sof.ora.live.dc-xrgv.20220101.20220331';

    private MockClock $horloge;
    private InMemoryStore $verrous;
    private int $appels = 0;

    protected function setUp(): void
    {
        $this->horloge = new MockClock('2026-12-08 10:00:00');
        $this->verrous = new InMemoryStore();
        $this->appels = 0;
    }

    public function testUneValeurFraicheEstServieSansRelireLaSource(): void
    {
        $cache = $this->cache();

        $premier = $cache->obtenirAvecDate(self::CLE, $this->source(['a']));
        $this->horloge->sleep(29 * 60);
        $second = $cache->obtenirAvecDate(self::CLE, $this->source(['b']));

        self::assertSame(1, $this->appels);
        self::assertFalse($premier['depuis_cache']);
        self::assertTrue($second['depuis_cache']);
        self::assertSame(['a'], $second['valeur']);
        self::assertEquals(new \DateTimeImmutable('2026-12-08 10:00:00'), $second['extrait_le']);
    }

    public function testUneValeurPerimeeEstRelue(): void
    {
        $cache = $this->cache();

        $cache->obtenir(self::CLE, $this->source(['a']));
        $this->horloge->sleep(31 * 60);
        $valeur = $cache->obtenirAvecDate(self::CLE, $this->source(['b']));

        self::assertSame(2, $this->appels);
        self::assertSame(['b'], $valeur['valeur']);
        self::assertEquals(new \DateTimeImmutable('2026-12-08 10:31:00'), $valeur['extrait_le']);
    }

    public function testLaRelectureForceeIgnoreLaFraicheur(): void
    {
        $cache = $this->cache();

        $cache->obtenir(self::CLE, $this->source(['a']));
        $valeur = $cache->obtenir(self::CLE, $this->source(['b']), relire: true);

        self::assertSame(2, $this->appels);
        self::assertSame(['b'], $valeur);
    }

    public function testUnEchecDeRelectureServLAncienneValeur(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning');
        $cache = $this->cache($logger);

        $cache->obtenir(self::CLE, $this->source(['a']));
        $this->horloge->sleep(31 * 60);
        $valeur = $cache->obtenirAvecDate(self::CLE, $this->panne());

        self::assertSame(['a'], $valeur['valeur']);
        self::assertTrue($valeur['depuis_cache']);
        self::assertEquals(new \DateTimeImmutable('2026-12-08 10:00:00'), $valeur['extrait_le']);
    }

    public function testUnEchecDeRelectureForceeEstRemonteEtGardeLAncienneValeur(): void
    {
        $cache = $this->cache();
        $cache->obtenir(self::CLE, $this->source(['a']));

        try {
            $cache->obtenir(self::CLE, $this->panne(), relire: true);
            self::fail('La panne Oracle doit remonter lors d\'une relecture forcée.');
        } catch (\RuntimeException) {
        }

        self::assertSame(['a'], $cache->obtenir(self::CLE, $this->source(['b'])));
        self::assertSame(1, $this->appels);
    }

    public function testSansAncienneValeurUnEchecEstRemonte(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->cache()->obtenir(self::CLE, $this->panne());
    }

    public function testUneErreurMetierNEstJamaisMasquee(): void
    {
        $cache = $this->cache();
        $cache->obtenir(self::CLE, $this->source(['a']));
        $this->horloge->sleep(31 * 60);

        $this->expectException(DonneesInvalidesException::class);
        $cache->obtenir(self::CLE, static fn (): array => throw new DonneesInvalidesException('Période inconnue'));
    }

    public function testUnePanneOracleServLAncienneValeurMaisPasUneErreurDeParametres(): void
    {
        $cache = $this->cache();
        $cache->obtenir(self::CLE, $this->source(['a']));
        $this->horloge->sleep(31 * 60);

        $valeur = $cache->obtenir(self::CLE, static fn (): array => throw new LectureOracleException('Impossible d\'extraire : ORA-03113'));

        self::assertSame(['a'], $valeur);
    }

    public function testUneExtractionPartielleEstRenvoyeeSansEtreConservee(): void
    {
        $cache = $this->cache();
        $complete = static fn (array $r): bool => ($r['echecs'] ?? 0) === 0;

        $partielle = $cache->obtenirAvecDate(self::CLE, static fn (): array => ['echecs' => 1], conserver: $complete);
        self::assertSame(['echecs' => 1], $partielle['valeur']);
        self::assertNull($cache->dateExtraction(self::CLE));

        $cache->obtenir(self::CLE, static fn (): array => ['echecs' => 0], conserver: $complete);
        self::assertNotNull($cache->dateExtraction(self::CLE));
    }

    public function testLaCleDUneLectureDePageReprendLaCibleEtLaPlage(): void
    {
        $debut = new \DateTimeImmutable('2022-01-01');
        $fin = new \DateTimeImmutable('2022-03-31');

        self::assertSame('sof.ora.lecture.douanes-lot.20220101.20220331', SofOracleLignesCache::cleLecture('douanes-lot', $debut, $fin));
        self::assertSame(
            ['sof_ora_lecture_douanes-lot', 'sof_ora_plage_20220101_20220331'],
            SofOracleLignesCache::tagsLecture('douanes-lot', $debut, $fin),
        );
    }

    public function testUneRelectureEnCoursAilleursLaisseServirLAncienneValeur(): void
    {
        $cache = $this->cache();
        $cache->obtenir(self::CLE, $this->source(['a']));
        $this->horloge->sleep(31 * 60);

        $autreProcessus = (new LockFactory($this->verrous))->createLock('sof_oracle_cache:'.self::CLE);
        self::assertTrue($autreProcessus->acquire());

        self::assertSame(['a'], $cache->obtenir(self::CLE, $this->source(['b'])));
        self::assertSame(1, $this->appels);
    }

    public function testLesTagsInvalidentUnePlage(): void
    {
        $cache = $this->cache();
        $tags = SofOracleLignesCache::tags('dc-xrgv', new \DateTimeImmutable('2022-01-01'), new \DateTimeImmutable('2022-03-31'));
        self::assertSame(['sof_ora_preset_dc-xrgv', 'sof_ora_plage_20220101_20220331'], $tags);

        $cache->obtenir(self::CLE, $this->source(['a']), tags: $tags);
        self::assertNotNull($cache->dateExtraction(self::CLE));

        $cache->invaliderTags(['sof_ora_plage_20220101_20220331']);

        self::assertNull($cache->dateExtraction(self::CLE));
    }

    private function cache(?LoggerInterface $logger = null): SofOracleLignesCache
    {
        return new SofOracleLignesCache(
            new TagAwareAdapter(new ArrayAdapter()),
            new LockFactory($this->verrous),
            new AppConfig('/projet', 'test', 'http://localhost', '.*', oracleFraicheurMinutes: 30, prechargementIntervalleMinutes: 30),
            $this->horloge,
            $logger ?? new NullLogger(),
        );
    }

    /**
     * @param list<string> $lignes
     *
     * @return callable(): list<string>
     */
    private function source(array $lignes): callable
    {
        return function () use ($lignes): array {
            ++$this->appels;

            return $lignes;
        };
    }

    /**
     * @return callable(): array<mixed>
     */
    private function panne(): callable
    {
        return static fn (): array => throw new \RuntimeException('ORA-12170: TNS délai de connexion dépassé');
    }
}
