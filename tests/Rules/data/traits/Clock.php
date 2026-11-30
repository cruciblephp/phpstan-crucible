<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data\Traits;

final class Clock
{
    public function run(): int
    {
        return $this->tick();
    }

    use Ticks;
}
