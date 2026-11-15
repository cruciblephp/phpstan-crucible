<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Coverage;

use DOMDocument;

use function file_get_contents;
use function filemtime;
use function hash_file;
use function is_array;
use function is_file;
use function is_int;
use function is_string;
use function json_decode;
use function rtrim;
use function str_ends_with;

/**
 * Which lines of a file a test run executed, read from Crucible's cache
 * (`coverage-lines.json`, version 2, spec/cache-formats.md) or from a
 * Clover XML file any runner writes. A file whose lines may have moved
 * since is not answered for: by its hash in Crucible's map, by its time
 * against a Clover file's, which records no hash. Paths are compared
 * with forward slashes, the way Crucible writes them on every system.
 */
final class CoverageSource
{
    /** @var array<string, array{executable: array<int, true>, executed: array<int, true>}>|null */
    private ?array $files = null;

    /** The file the coverage was read from, the one the analysis depends on. */
    public readonly ?string $file;

    public function __construct(?string $path, private readonly string $root)
    {
        $this->file = Path::dataFile($path, $root, 'coverage-lines.json');
    }

    /**
     * @return ?array{executable: array<int, true>, executed: array<int, true>} null when this coverage cannot vouch for the file
     */
    public function of(string $absoluteFile): ?array
    {
        $this->files ??= $this->file === null || !is_file($this->file) ? [] : $this->load($this->file);

        return $this->files[Path::normalise($absoluteFile)] ?? null;
    }

    /**
     * @return array<string, array{executable: array<int, true>, executed: array<int, true>}>
     */
    private function load(string $file): array
    {
        return str_ends_with($file, '.json') ? $this->crucible($file) : $this->clover($file);
    }

    /**
     * @return array<string, array{executable: array<int, true>, executed: array<int, true>}>
     */
    private function crucible(string $file): array
    {
        $decoded = json_decode((string) file_get_contents($file), true);

        if (!is_array($decoded) || ($decoded['version'] ?? null) !== 2) {
            return [];
        }

        $root   = rtrim(Path::normalise($this->root), '/') . '/';
        $hashes = is_array($decoded['hashes'] ?? null) ? $decoded['hashes'] : [];
        $files  = [];

        foreach (is_array($decoded['executable'] ?? null) ? $decoded['executable'] : [] as $relative => $lines) {
            $absolute = $root . $relative;

            if (!is_string($relative) || !is_array($lines) || !is_string($hashes[$relative] ?? null) || !is_file($absolute) || hash_file('sha256', $absolute) !== $hashes[$relative]) {
                continue;
            }

            $files[Path::normalise($absolute)] = ['executable' => $this->set($lines), 'executed' => []];
        }

        foreach (is_array($decoded['tests'] ?? null) ? $decoded['tests'] : [] as $executedFiles) {
            foreach (is_array($executedFiles) ? $executedFiles : [] as $relative => $lines) {
                if (is_string($relative) && isset($files[Path::normalise($root . $relative)]) && is_array($lines)) {
                    $files[Path::normalise($root . $relative)]['executed'] += $this->set($lines);
                }
            }
        }

        return $files;
    }

    /**
     * @return array<string, array{executable: array<int, true>, executed: array<int, true>}>
     */
    private function clover(string $file): array
    {
        $document = new DOMDocument();

        if (@$document->load($file) === false) {
            return [];
        }

        $written = (int) filemtime($file);
        $files   = [];

        foreach ($document->getElementsByTagName('file') as $element) {
            $name = $element->getAttribute('name');

            if ($name === '' || !is_file($name) || (int) filemtime($name) > $written) {
                continue;
            }

            $entry = ['executable' => [], 'executed' => []];

            foreach ($element->getElementsByTagName('line') as $line) {
                if ($line->getAttribute('type') !== 'stmt') {
                    continue;
                }

                $number                       = (int) $line->getAttribute('num');
                $entry['executable'][$number] = true;

                if ((int) $line->getAttribute('count') > 0) {
                    $entry['executed'][$number] = true;
                }
            }

            $files[Path::normalise($name)] = $entry;
        }

        return $files;
    }

    /**
     * @param array<mixed> $lines
     *
     * @return array<int, true>
     */
    private function set(array $lines): array
    {
        $set = [];

        foreach ($lines as $line) {
            if (is_int($line)) {
                $set[$line] = true;
            }
        }

        return $set;
    }
}
