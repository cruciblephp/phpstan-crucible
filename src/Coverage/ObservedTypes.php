<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Coverage;

use function array_keys;
use function file_get_contents;
use function implode;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;
use function sort;

/**
 * What a test run saw each function receive and return, read from the
 * `observed-types.json` Crucible's `--observe-types` writes (version 1,
 * spec/cache-formats.md): the types per slot, `$name` or `return`.
 */
final class ObservedTypes
{
    /** @var array<string, array<string, string>>|null function => slot => union of what was seen */
    private ?array $functions = null;

    public readonly ?string $file;

    public function __construct(?string $path, string $root)
    {
        $this->file = Path::dataFile($path, $root, 'observed-types.json');
    }

    /** The union of the types the slot was seen holding, or null when it was never seen. */
    public function of(string $function, string $slot): ?string
    {
        $this->functions ??= $this->file === null || !is_file($this->file) ? [] : $this->load($this->file);

        return $this->functions[$function][$slot] ?? null;
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function load(string $file): array
    {
        $decoded = json_decode((string) file_get_contents($file), true);

        if (!is_array($decoded) || ($decoded['version'] ?? null) !== 1 || !is_array($decoded['functions'] ?? null)) {
            return [];
        }

        $functions = [];

        foreach ($decoded['functions'] as $function => $entry) {
            if (!is_string($function) || !is_array($entry) || !is_array($entry['types'] ?? null)) {
                continue;
            }

            foreach ($entry['types'] as $slot => $types) {
                if (is_string($slot) && is_array($types) && $types !== []) {
                    $names = array_keys($types);
                    sort($names);
                    $functions[$function][$slot] = implode('|', $names);
                }
            }
        }

        return $functions;
    }
}
