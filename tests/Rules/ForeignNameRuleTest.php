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

use function array_filter;
use function array_map;
use function array_values;
use function file_put_contents;
use function json_encode;
use function realpath;
use function sprintf;
use function str_starts_with;

/**
 * The real binary over a fixture that imports PHPUnit's TestCase (line 7),
 * extends it (line 9) and calls Mockery (line 13), with the declarations a
 * Crucible run writes: PHPUnit's names declared, Mockery's not. Neither
 * package is installed here.
 */
final class ForeignNameRuleTest extends TestCase
{
    private string $scratch = '';

    protected function setUp(): void
    {
        $this->scratch = PhpStan::scratch();
    }

    protected function tearDown(): void
    {
        PhpStan::remove($this->scratch);
    }

    public function testADeclaredNameIsForVendorCodeAndAnUndeclaredOneNamesItsDeclaration(): void
    {
        file_put_contents($this->scratch . '/declared-names.json', (string) json_encode([
            'version'  => 1,
            'declared' => ['phpunit'],
            'names'    => [
                'mockery' => ['declaration' => '->mockeryCompatibility()', 'aliases' => ['Mockery' => \LucianoPereira\Crucible\Double\Mockery\MockeryApi::class]],
                'phpunit' => ['declaration' => '->phpunitCompatibility()', 'aliases' => [\PHPUnit\Framework\TestCase::class => \LucianoPereira\Crucible\Framework\TestCase::class]],
            ],
        ]));

        $configuration = PhpStan::configure($this->scratch, sprintf("    crucibleDeclaredNames:\n        path: %s\n", $this->scratch));
        $ours          = array_values(array_filter(
            PhpStan::analyse($configuration, 'tests/Rules/data/foreign.php'),
            static fn(array $error): bool => str_starts_with($error['message'], 'PHPUnit\Framework\TestCase is answered') || str_starts_with($error['message'], 'Mockery is answered'),
        ));

        $declared = 'PHPUnit\Framework\TestCase is answered by Crucible for vendor code only (->phpunitCompatibility()).';
        $import   = 'Import LucianoPereira\Crucible\Framework\TestCase instead; crucible migrate-names --auto-fix rewrites it.';

        self::assertSame([
            [7, $declared, $import],
            [9, $declared, $import],
            [13, 'Mockery is answered by Crucible only when crucible.php declares ->mockeryCompatibility().', 'Declare ->mockeryCompatibility() for code you cannot edit; your own code imports LucianoPereira\Crucible\Double\Mockery\MockeryApi.'],
        ], array_map(static fn(array $error): array => [$error['line'], $error['message'], $error['tip']], $ours));
    }

    public function testWithNoDeclarationsFileItSaysSo(): void
    {
        $configuration = PhpStan::configure($this->scratch, sprintf("    crucibleDeclaredNames:\n        path: %s\n", $this->scratch));
        $messages      = [];

        foreach (PhpStan::analyse($configuration, 'tests/Rules/data/foreign.php') as $error) {
            if ($error['file'] === PhpStan::root() . '/composer.json') {
                $messages[] = [$error['message'], $error['tip']];
            }
        }

        self::assertSame([[
            'No declared names at ' . realpath($this->scratch) . '/declared-names.json, so the rule that reads it judges nothing.',
            'Run crucible, once: every run writes what crucible.php declares, or set crucibleDeclaredNames.path: null to turn the rule off.',
        ]], $messages);
    }
}
