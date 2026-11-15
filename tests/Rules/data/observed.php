<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

final class Report
{
    public function render(array $rows, int $page): string
    {
        return (string) count($rows) . $page;
    }

    /** @param list<string> $names */
    public function named(array $names): int
    {
        return count($names);
    }

    public function totals(): array
    {
        return ['sum' => 1];
    }
}

interface Sink
{
    /** @param list<string> $items */
    public function take(array $items): void;
}

final class ListSink implements Sink
{
    public function take(array $items): void {}
}
