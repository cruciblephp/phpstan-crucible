<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

trait Clears
{
    private array $items = [];

    public function clear(): void
    {
        $this->items = [];
    }
}

final class Basket
{
    use Clears;
}

final class Wishlist
{
    use Clears;
}
