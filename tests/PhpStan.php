<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

namespace PHPStanCrucible\Tests;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

use function dirname;
use function fclose;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function is_dir;
use function is_int;
use function is_resource;
use function is_string;
use function json_decode;
use function mkdir;
use function proc_close;
use function proc_open;
use function rmdir;
use function sprintf;
use function str_contains;
use function str_replace;
use function stream_get_contents;
use function sys_get_temp_dir;
use function tempnam;
use function uniqid;
use function unlink;

use const PHP_BINARY;

/**
 * PHPStan run as a project runs it: the real binary, from the package
 * root, over a configuration that includes the extension, and its errors
 * read back from its JSON. Started without a shell, so it runs the same
 * on Linux, macOS and Windows.
 */
final class PhpStan
{
    public static function root(): string
    {
        return self::slashes(dirname(__DIR__));
    }

    /** A fresh directory for one test's configuration, coverage and cache. */
    public static function scratch(): string
    {
        $directory = self::slashes(sys_get_temp_dir()) . '/phpstan-crucible-' . uniqid();

        mkdir($directory, 0o777, true);

        return $directory;
    }

    public static function remove(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);

        foreach ($entries as $entry) {
            if (!$entry instanceof SplFileInfo) {
                continue;
            }

            if ($entry->isDir()) {
                rmdir($entry->getPathname());
            } else {
                unlink($entry->getPathname());
            }
        }

        rmdir($directory);
    }

    /**
     * Writes a configuration that includes the extension, its cache in
     * `$scratch`, with the parameters given as NEON lines. Each data source a
     * test does not name is off: this package's own vendor has Crucible, so
     * `auto` would read a cache no test wrote.
     */
    public static function configure(string $scratch, string $parameters = ''): string
    {
        $file = $scratch . '/phpstan.neon';

        foreach (['crucibleCoverage', 'crucibleObservedTypes', 'crucibleDeclaredNames'] as $source) {
            if (!str_contains($parameters, $source . ':')) {
                $parameters .= sprintf("    %s:\n        path: null\n", $source);
            }
        }

        file_put_contents($file, sprintf("includes:\n    - %s/extension.neon\nparameters:\n    tmpDir: %s/tmp\n%s", self::root(), $scratch, $parameters));

        return $file;
    }

    /**
     * @return list<array{file: string, line: int, message: string, tip: ?string}>
     */
    public static function analyse(string $configuration, string $path): array
    {
        $root   = self::root();
        $stderr = (string) tempnam(sys_get_temp_dir(), 'phpstan-crucible-');
        $handle = proc_open(
            [PHP_BINARY, $root . '/vendor/bin/phpstan', 'analyse', '--no-progress', '--error-format=json', '--level=0', '--configuration=' . $configuration, '--autoload-file=' . $root . '/vendor/autoload.php', $path],
            [1 => ['pipe', 'w'], 2 => ['file', $stderr, 'w']],
            $pipes,
            $root,
        );

        if (!is_resource($handle)) {
            throw new RuntimeException('PHPStan could not be started.');
        }

        $output = (string) stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        proc_close($handle);

        $errors = (string) file_get_contents($stderr);
        unlink($stderr);

        $decoded = json_decode($output, true);

        if (!is_array($decoded) || !is_array($decoded['files'] ?? null)) {
            throw new RuntimeException("PHPStan wrote no JSON:\n" . $output . $errors);
        }

        $found = [];

        foreach ($decoded['files'] as $file => $entry) {
            foreach (is_array($entry) && is_array($entry['messages'] ?? null) ? $entry['messages'] : [] as $message) {
                if (!is_array($message) || !is_int($message['line'] ?? null) || !is_string($message['message'] ?? null)) {
                    throw new RuntimeException('PHPStan reported an error with no line or message: ' . $output);
                }

                $found[] = [
                    'file'    => self::slashes((string) $file),
                    'line'    => $message['line'],
                    'message' => $message['message'],
                    'tip'     => is_string($message['tip'] ?? null) ? $message['tip'] : null,
                ];
            }
        }

        return $found;
    }

    private static function slashes(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
