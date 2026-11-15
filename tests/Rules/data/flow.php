<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

final class Flow
{
    public function __construct(private LoggerInterface $logger, private ?LoggerInterface $maybe = null) {}

    public function named(#[\SensitiveParameter] string $password): void
    {
        $this->logger->info(context: ['password' => $password], message: 'login');
        $this->logger->log(message: 'login', level: LogLevel::INFO, context: [$password]);
        $this->logger->info(message: 'login ' . $password);
    }

    public function notTheValue(#[\SensitiveParameter] ?string $password, #[\SensitiveParameter] array $credentials): void
    {
        $this->logger->info('login', [
            'set'    => $password !== null,
            'given'  => isset($password),
            'empty'  => empty($password),
            'many'   => \count($credentials),
            'secure' => !$password,
            'long'   => $password > 'm' && $password !== '',
        ]);
        $this->logger->info('login', ['user' => $credentials['user'] ?? 'nobody', 'token' => $credentials['token']]);
        $this->logger->info('login', ['password' => $password ?? 'none', 'which' => $password === null ? 'none' : 'given']);
        $this->logger->info('login', ['shown' => (string) $password, 'checked' => (bool) $password]);
    }

    public function assigned(#[\SensitiveParameter] string $password): void
    {
        $copy = $password;
        $this->logger->info('copy ' . $copy);
        $line = 'login ';
        $line .= $password;
        $this->logger->info($line);
        $password = 'masked';
        $this->logger->info('now ' . $password . ' and ' . $copy);
    }

    public function maskedOnlySometimes(#[\SensitiveParameter] string $password, bool $mask): void
    {
        if ($mask) {
            $password = 'masked';
        }

        $this->logger->info('now ' . $password);
    }

    public function nullableWithoutNullsafe(#[\SensitiveParameter] string $password): void
    {
        if ($this->maybe !== null) {
            $this->maybe->info($password);
        }
    }

    public function nullableUnchecked(#[\SensitiveParameter] string $password): void
    {
        $this->maybe->info($password);
    }
}
