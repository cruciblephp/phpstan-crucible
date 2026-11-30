<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Tests\Rules;

use LucianoPereira\Crucible\Framework\TestCase;
use PHPStanCrucible\Tests\PhpStan;

use function basename;
use function copy;
use function file_put_contents;
use function hash_file;
use function json_encode;
use function mkdir;
use function realpath;
use function sprintf;
use function touch;

/**
 * The real binary over one fixture, with coverage written the way
 * Crucible and a Clover-writing runner write it: `add()` ran, `clear()`
 * did not. Lines 13 and 18 are the two methods' bodies.
 */
final class MethodNotCoveredRuleTest extends TestCase
{
    private const string FIXTURE = 'tests/Rules/data/covered.php';

    private string $scratch = '';

    protected function setUp(): void
    {
        $this->scratch = PhpStan::scratch();
    }

    protected function tearDown(): void
    {
        PhpStan::remove($this->scratch);
    }

    /**
     * A run of the real binary: two runs of one call may answer differently.
     *
     * @phpstan-impure
     *
     * @return list<string>
     */
    private function analyse(string $coverage, string $path = self::FIXTURE): array
    {
        $configuration = PhpStan::configure($this->scratch, sprintf("    crucibleCoverage:\n        path: %s\n", $coverage));
        $messages      = [];

        foreach (PhpStan::analyse($configuration, $path) as $error) {
            $messages[] = $error['message'];
        }

        return $messages;
    }

    private function clover(): string
    {
        $file = $this->scratch . '/clover.xml';

        file_put_contents($file, sprintf(
            '<?xml version="1.0"?><coverage><project><file name="%s/%s"><line num="13" type="stmt" count="2"/><line num="18" type="stmt" count="0"/></file></project></coverage>',
            PhpStan::root(),
            self::FIXTURE,
        ));

        return $file;
    }

    /** @param array<string, mixed> $override */
    private function crucible(array $override = []): string
    {
        file_put_contents($this->scratch . '/coverage-lines.json', (string) json_encode($override + [
            'version'    => 2,
            'tests'      => ['tests/CartTest.php::testAdd' => [self::FIXTURE => [13]]],
            'executable' => [self::FIXTURE => [13, 18]],
            'loaded'     => [],
            'hashes'     => [self::FIXTURE => hash_file('sha256', PhpStan::root() . '/' . self::FIXTURE)],
        ]));

        return $this->scratch;
    }

    public function testAMethodNoTestRanIsReportedFromClover(): void
    {
        self::assertSame(['Method PHPStanCrucible\Tests\Rules\Data\Cart::clear() is not covered by any test.'], $this->analyse($this->clover()));
    }

    public function testAMethodNoTestRanIsReportedFromCruciblesCache(): void
    {
        self::assertSame(['Method PHPStanCrucible\Tests\Rules\Data\Cart::clear() is not covered by any test.'], $this->analyse($this->crucible()));
    }

    /** Not judged, and counted out loud: the coverage is older than the file. */
    public function testAFileEditedSinceIsNotJudgedAndIsCounted(): void
    {
        self::assertSame(
            ['1 file changed since the coverage at ' . realpath($this->scratch) . '/coverage-lines.json was written, so its methods are not judged.'],
            $this->analyse($this->crucible(['hashes' => [self::FIXTURE => 'not the hash']])),
            "Crucible's hash",
        );

        $clover = $this->clover();
        touch($clover, 1);

        self::assertSame(
            ['1 file changed since the coverage at ' . realpath($clover) . ' was written, so its methods are not judged.'],
            $this->analyse($clover),
            'a Clover file older than the source',
        );
    }

    /**
     * A directory, because PHPStan keeps no result cache for files named
     * one by one; the second run reads the cache the first one saved.
     */
    public function testNewCoverageReachesACachedAnalysis(): void
    {
        mkdir($this->scratch . '/src');
        copy(PhpStan::root() . '/' . self::FIXTURE, $this->scratch . '/src/covered.php');

        $clover = $this->scratch . '/clover.xml';
        $write  = function (int $count) use ($clover): void {
            file_put_contents($clover, sprintf(
                '<?xml version="1.0"?><coverage><project><file name="%s/src/covered.php"><line num="13" type="stmt" count="2"/><line num="18" type="stmt" count="%d"/></file></project></coverage>',
                $this->scratch,
                $count,
            ));
        };

        $write(0);
        self::assertCount(1, $this->analyse($clover, $this->scratch . '/src'));

        $write(1);
        self::assertSame([], $this->analyse($clover, $this->scratch . '/src'), 'the result cache replayed the old coverage');
    }

    /**
     * Configured before any test run wrote it: the first analysis says the
     * coverage is missing, and the coverage written afterwards is still read,
     * not replayed from the result cache.
     */
    public function testCoverageWrittenAfterTheFirstAnalysisIsRead(): void
    {
        mkdir($this->scratch . '/src');
        copy(PhpStan::root() . '/' . self::FIXTURE, $this->scratch . '/src/covered.php');

        $clover = $this->scratch . '/clover.xml';

        self::assertSame(['No coverage at ' . $clover . ', so the rule that reads it judges nothing.'], $this->analyse($clover, $this->scratch . '/src'));

        file_put_contents($clover, sprintf(
            '<?xml version="1.0"?><coverage><project><file name="%s/src/covered.php"><line num="13" type="stmt" count="2"/><line num="18" type="stmt" count="0"/></file></project></coverage>',
            $this->scratch,
        ));

        self::assertCount(1, $this->analyse($clover, $this->scratch . '/src'), 'the result cache replayed the analysis without coverage');
    }

    /** The trait's lines are one method, whichever classes use it. */
    public function testATraitMethodIsReportedOnceUnderTheTraitsName(): void
    {
        $fixture = 'tests/Rules/data/shared.php';
        $clover  = $this->scratch . '/clover.xml';

        file_put_contents($clover, sprintf(
            '<?xml version="1.0"?><coverage><project><file name="%s/%s"><line num="13" type="stmt" count="0"/></file></project></coverage>',
            PhpStan::root(),
            $fixture,
        ));

        self::assertSame(['Method PHPStanCrucible\Tests\Rules\Data\Clears::clear() is not covered by any test.'], $this->analyse($clover, $fixture));
    }

    /**
     * A trait in a file of its own is judged by its own file's coverage and
     * reported there, not by the lines of the class that uses it. Both
     * methods span lines 9 to 12: the trait's ran, the class's did not.
     * Found on a real project, where a trait method was reported at the
     * using class's line.
     */
    public function testATraitInItsOwnFileIsJudgedByItsOwnLines(): void
    {
        $directory = 'tests/Rules/data/traits';
        $clover    = $this->scratch . '/clover.xml';

        file_put_contents($clover, sprintf(
            '<?xml version="1.0"?><coverage><project>'
            . '<file name="%1$s/%2$s/Ticks.php"><line num="11" type="stmt" count="3"/></file>'
            . '<file name="%1$s/%2$s/Clock.php"><line num="11" type="stmt" count="0"/></file>'
            . '</project></coverage>',
            PhpStan::root(),
            $directory,
        ));

        $configuration = PhpStan::configure($this->scratch, sprintf("    crucibleCoverage:\n        path: %s\n", $clover));
        $found         = [];

        foreach (PhpStan::analyse($configuration, $directory) as $error) {
            $found[] = [basename($error['file']), $error['line'], $error['message']];
        }

        self::assertSame([['Clock.php', 9, 'Method PHPStanCrucible\Tests\Rules\Data\Traits\Clock::run() is not covered by any test.']], $found);
    }

    /** A version 1 map is no coverage, and is said to be, not left silent. */
    public function testAVersionOneMapIsNoCoverageAndSaysSo(): void
    {
        self::assertSame(
            [realpath($this->scratch) . '/coverage-lines.json is not coverage this version of phpstan-crucible reads: unreadable, or a format version it does not know.'],
            $this->analyse($this->crucible(['version' => 1])),
        );
    }
}
