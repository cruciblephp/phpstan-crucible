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

/**
 * Run as PHPStan runs it: the real binary, over one fixture, through the
 * extension's own neon, and the errors it reports read back as JSON.
 */
final class SensitiveParameterLoggedRuleTest extends TestCase
{
    /**
     * A run of the real binary: two runs of one call may answer differently.
     *
     * @phpstan-impure
     *
     * @return array<int, list<string>> line => messages
     */
    private function analyse(string $fixture): array
    {
        $scratch = PhpStan::scratch();

        try {
            $errors = [];

            foreach (PhpStan::analyse(PhpStan::configure($scratch), $fixture) as $error) {
                $errors[$error['line']][] = $error['message'];
            }

            return $errors;
        } finally {
            PhpStan::remove($scratch);
        }
    }

    public function testASensitiveValueReachingALogIsReportedAndATransformedOneIsNot(): void
    {
        self::assertSame(
            [
                17 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                18 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the context of warning().'],
                19 => ['Parameter $token is marked #[\SensitiveParameter] and reaches the message of log().'],
                20 => ['Parameter $token is marked #[\SensitiveParameter] and reaches the context of log().'],
                22 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of error().'],
                24 => ['Parameter $token is marked #[\SensitiveParameter] and reaches the message of notice().'],
                27 => ['Parameter $pin is marked #[\SensitiveParameter] and reaches the message of alert().'],
                35 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
            ],
            $this->analyse(__DIR__ . '/data/logged.php'),
        );
    }

    /**
     * Named arguments are read by name; a comparison, a check or a count
     * of the value is not the value; a copy carries it and an assignment
     * that always runs replaces it, one that may not run does not.
     */
    public function testTheValueIsFollowedWhereItFlowsAndNowhereElse(): void
    {
        self::assertSame(
            [
                16 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the context of info().'],
                17 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the context of log().'],
                18 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                31 => ['Parameter $credentials is marked #[\SensitiveParameter] and reaches the context of info().'],
                32 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the context of info().'],
                33 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the context of info().'],
                39 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                42 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                44 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                53 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                59 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
                65 => ['Parameter $password is marked #[\SensitiveParameter] and reaches the message of info().'],
            ],
            $this->analyse(__DIR__ . '/data/flow.php'),
        );
    }
}
