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
use function file_put_contents;
use function json_encode;
use function mkdir;
use function realpath;
use function rmdir;
use function sys_get_temp_dir;
use function uniqid;
use function unlink;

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

    /** `auto` reads Crucible's cache only where Crucible is: these rules need no test runner. */
    public function testAutoIsCruciblesCacheOnlyWhereCrucibleIs(): void
    {
        $root = sys_get_temp_dir() . '/phpstan-crucible-auto-' . uniqid();
        mkdir($root . '/vendor/composer', 0o777, true);

        try {
            self::assertNull(Path::dataFile('auto', $root, 'coverage-lines.json'), 'no Crucible: off');

            file_put_contents($root . '/vendor/composer/installed.json', (string) json_encode(['packages' => [['name' => 'cruciblephp/crucible']]]));
            self::assertSame(Path::normalise($root . '/.crucible.cache/coverage-lines.json'), Path::dataFile('auto', $root, 'coverage-lines.json'), 'installed');

            unlink($root . '/vendor/composer/installed.json');
            mkdir($root . '/.crucible.cache');
            self::assertSame(Path::normalise(realpath($root . '/.crucible.cache') . '/coverage-lines.json'), Path::dataFile('auto', $root, 'coverage-lines.json'), 'a cache directory');
        } finally {
            @rmdir($root . '/.crucible.cache');
            @rmdir($root . '/vendor/composer');
            @rmdir($root . '/vendor');
            @rmdir($root);
        }
    }
}
