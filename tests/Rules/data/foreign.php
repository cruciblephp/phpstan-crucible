<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

use PHPUnit\Framework\TestCase;

abstract class ForeignCase extends TestCase
{
    public function make(): object
    {
        return \Mockery::mock(self::class);
    }
}
