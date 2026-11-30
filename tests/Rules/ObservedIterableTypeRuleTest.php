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

use function file_put_contents;
use function json_encode;
use function sprintf;

/**
 * The real binary over one fixture, with what Crucible's
 * `--observe-types` writes for it: only a slot with no type in its
 * docblock is answered, and only with what the tests were seen holding.
 */
final class ObservedIterableTypeRuleTest extends TestCase
{
    /**
     * A run of the real binary: two runs of one call may answer differently.
     *
     * @phpstan-impure
     *
     * @return list<array{string, ?string}> message and tip
     */
    private function analyse(string $observed): array
    {
        $scratch = PhpStan::scratch();

        try {
            file_put_contents($scratch . '/observed-types.json', $observed);

            $configuration = PhpStan::configure($scratch, sprintf("    crucibleObservedTypes:\n        path: %s\n", $scratch));
            $errors        = [];

            foreach (PhpStan::analyse($configuration, 'tests/Rules/data/observed.php') as $error) {
                $errors[] = [$error['message'], $error['tip']];
            }

            return $errors;
        } finally {
            PhpStan::remove($scratch);
        }
    }

    public function testAnArrayTheDocblockLeavesUntypedTakesWhatTheTestsSaw(): void
    {
        $observed = (string) json_encode(['version' => 1, 'functions' => [
            'PHPStanCrucible\Tests\Rules\Data\Report::render' => ['file' => 'x', 'line' => 9, 'calls' => 2, 'types' => [
                '$rows' => ['non-empty-list<array{id: positive-int}>' => 1, 'array{}' => 1],
                '$page' => ['positive-int' => 2],
            ]],
            'PHPStanCrucible\Tests\Rules\Data\Report::named'  => ['file' => 'x', 'line' => 15, 'calls' => 1, 'types' => ['$names' => ['non-empty-list<non-empty-string>' => 1]]],
            'PHPStanCrucible\Tests\Rules\Data\Report::totals' => ['file' => 'x', 'line' => 20, 'calls' => 1, 'types' => ['return' => ['array{sum: positive-int}' => 1]]],
            'PHPStanCrucible\Tests\Rules\Data\ListSink::take' => ['file' => 'x', 'line' => 33, 'calls' => 1, 'types' => ['$items' => ['non-empty-list<non-empty-string>' => 1]]],
        ]]);

        self::assertSame(
            [
                ['Parameter $rows of PHPStanCrucible\Tests\Rules\Data\Report::render() names no value type; the tests passed array{}|non-empty-list<array{id: positive-int}>.', '@param array{}|non-empty-list<array{id: positive-int}> $rows'],
                ['PHPStanCrucible\Tests\Rules\Data\Report::totals() names no value type for what it returns; the tests saw array{sum: positive-int}.', '@return array{sum: positive-int}'],
            ],
            $this->analyse($observed),
        );
    }

    /** Another version is no observation, and is said to be, not left silent. */
    public function testAnotherVersionIsNoObservationAndSaysSo(): void
    {
        $errors = $this->analyse((string) json_encode(['version' => 2, 'functions' => []]));

        self::assertCount(1, $errors);
        self::assertStringEndsWith('/observed-types.json is not observed types this version of phpstan-crucible reads: unreadable, or a format version it does not know.', $errors[0][0]);
        self::assertSame('Run crucible --observe-types again with the Crucible this project installs.', $errors[0][1]);
    }
}
