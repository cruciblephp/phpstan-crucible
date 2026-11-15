<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Coverage;

use function is_dir;
use function preg_match;
use function realpath;
use function rtrim;
use function str_replace;

/**
 * The data file a configured path names, and paths written one way on
 * every system, so a file PHPStan analyses and the same file named in
 * coverage are one key on Windows too.
 */
final class Path
{
    /**
     * The file the configured path names: itself, or `$name` inside it when
     * it is a directory. It need not exist yet; the analysis depends on it
     * either way, and is re-run once it appears.
     */
    public static function dataFile(?string $configured, string $root, string $name): ?string
    {
        if ($configured === null || $configured === '') {
            return null;
        }

        $path = self::isAbsolute($configured) ? $configured : rtrim($root, '/\\') . '/' . $configured;
        $path = realpath($path) === false ? $path : (string) realpath($path);

        return self::normalise(is_dir($path) ? rtrim($path, '/\\') . '/' . $name : $path);
    }

    /** `/x`, `\\server\x`, `C:\x` and `C:/x` are absolute. */
    public static function isAbsolute(string $path): bool
    {
        return preg_match('~^(?:[A-Za-z]:)?[/\\\\]~', $path) === 1;
    }

    public static function normalise(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
