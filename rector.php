<?php

declare(strict_types=1);
/*
 * This file is part of phpstan-crucible.
 *
 * Copyright (c) 2026 Luciano Federico Pereira
 * Licensed under the MIT License.
 */

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__ . '/src',
        __DIR__ . '/tests',
    ])
    // The fixtures are what the rules are run on: their exact shape is the test.
    ->withSkip([
        __DIR__ . '/tests/Rules/data',
    ])
    ->withPhpSets()
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
    );
