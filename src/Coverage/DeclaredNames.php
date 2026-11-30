<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Coverage;

use function file_get_contents;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function json_decode;

/**
 * The foreign names a project's crucible.php declares, read from the
 * `declared-names.json` every Crucible run writes (version 1,
 * spec/cache-formats.md): which declarations are made, and each one's line
 * and map, foreign class name => the Crucible class that answers it.
 */
final class DeclaredNames
{
    /** @var array<string, array{declaration: string, declared: bool, target: string}>|null foreign name => what answers it */
    private ?array $names = null;

    private Status $status = Status::Off;

    public readonly ?string $file;

    public function __construct(?string $path, string $root)
    {
        $this->file = Path::dataFile($path, $root, 'declared-names.json');
    }

    /**
     * The declaration that answers `$name`, whether it is made, and the
     * Crucible class to import instead; null for a name no declaration answers.
     *
     * @return ?array{declaration: string, declared: bool, target: string}
     */
    public function of(string $name): ?array
    {
        return $this->names()[$name] ?? null;
    }

    /** What the file can vouch for: off, missing, unreadable, or ready. */
    public function status(): Status
    {
        $this->names();

        return $this->status;
    }

    /**
     * @return array<string, array{declaration: string, declared: bool, target: string}>
     */
    private function names(): array
    {
        if ($this->names !== null) {
            return $this->names;
        }

        $this->names = [];

        if ($this->file === null) {
            return $this->names;
        }

        if (!is_file($this->file)) {
            $this->status = Status::Missing;

            return $this->names;
        }

        $decoded = json_decode((string) file_get_contents($this->file), true);

        if (!is_array($decoded) || ($decoded['version'] ?? null) !== 1 || !is_array($decoded['declared'] ?? null) || !is_array($decoded['names'] ?? null)) {
            $this->status = Status::Unreadable;

            return $this->names;
        }

        foreach ($decoded['names'] as $key => $entry) {
            if (!is_string($key) || !is_array($entry) || !is_string($entry['declaration'] ?? null) || !is_array($entry['aliases'] ?? null)) {
                continue;
            }

            foreach ($entry['aliases'] as $name => $target) {
                if (is_string($name) && is_string($target)) {
                    $this->names[$name] = [
                        'declaration' => $entry['declaration'],
                        'declared'    => in_array($key, $decoded['declared'], true),
                        'target'      => $target,
                    ];
                }
            }
        }

        $this->status = Status::Ready;

        return $this->names;
    }
}
