<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

final class Cart
{
    private int $total = 0;

    public function add(int $amount): void
    {
        $this->total += $amount;
    }

    public function clear(): void
    {
        $this->total = 0;
    }
}

interface Priced
{
    public function price(): int;
}
