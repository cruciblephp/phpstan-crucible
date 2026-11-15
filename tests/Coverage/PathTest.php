<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Tests\Coverage;

use LucianoPereira\Crucible\Framework\TestCase;
use PHPStanCrucible\Coverage\Path;

use function dirname;

/**
 * Configured paths as they are written on Linux, macOS and Windows.
 */
final class PathTest extends TestCase
{
    public function testWindowsPathsAreAbsoluteAsUnixOnesAre(): void
    {
        foreach (['/srv/app', 'C:\app', 'c:/app', '\\\\server\share'] as $absolute) {
            self::assertTrue(Path::isAbsolute($absolute), $absolute);
        }

        foreach (['build/clover.xml', '.crucible.cache', 'C:app'] as $relative) {
            self::assertFalse(Path::isAbsolute($relative), $relative);
        }
    }

    public function testAWindowsPathIsTheSameKeyWithEitherSeparator(): void
    {
        self::assertSame('C:/app/src/Cart.php', Path::normalise('C:\app\src\Cart.php'));
        self::assertSame(Path::normalise('C:\app/src\Cart.php'), Path::normalise('C:/app\src/Cart.php'));
    }

    public function testADirectoryNamesTheDataFileInsideItEvenBeforeItIsWritten(): void
    {
        $root = dirname(__DIR__, 2);

        self::assertSame(Path::normalise($root . '/tests/coverage-lines.json'), Path::dataFile('tests', $root, 'coverage-lines.json'));
        self::assertSame(Path::normalise($root . '/build/clover.xml'), Path::dataFile('build/clover.xml', $root, 'coverage-lines.json'));
        self::assertSame(Path::normalise($root . '/tests/coverage-lines.json'), Path::dataFile($root . '/tests/', '/elsewhere', 'coverage-lines.json'));
        self::assertNull(Path::dataFile(null, $root, 'coverage-lines.json'));
        self::assertNull(Path::dataFile('', $root, 'coverage-lines.json'));
    }
}
