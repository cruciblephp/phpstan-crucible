<?php

declare(strict_types=1);

namespace PHPStanCrucible\Tests\Rules\Data;

use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

final class Login
{
    public function __construct(private LoggerInterface $logger, private ?LoggerInterface $maybe = null) {}

    public function attempt(string $user, #[\SensitiveParameter] string $password, #[\SensitiveParameter] string $token): void
    {
        $this->logger->info('login for ' . $user);
        $this->logger->info("login for {$user} with {$password}");
        $this->logger->warning('login', ['user' => $user, 'password' => $password]);
        $this->logger->log(LogLevel::DEBUG, sprintf('token %s', $token));
        $this->logger->log(LogLevel::DEBUG, 'token', ['token' => $token, 'length' => strlen($token)]);
        $this->logger->debug('digest', ['password' => hash('sha256', $password)]);
        $this->logger->error($password);
        $this->maybe?->notice('retry', [$password => 'key only']);
        $this->maybe?->notice('retry ' . $token);

        $closure = function (#[\SensitiveParameter] string $pin) use ($user): void {
            $this->logger->alert('pin ' . $pin . ' for ' . $user);
        };
        $closure('1234');
    }

    public function byName(#[\SensitiveParameter] string $password): void
    {
        $copy = $password;
        $this->logger->info('copy ' . $copy);
        $password = 'masked';
        $this->logger->info('now ' . $password);
    }

    public function plain(string $password): void
    {
        $this->logger->info('password ' . $password);
    }

    public function notALogger(#[\SensitiveParameter] string $password, Notes $notes): void
    {
        $notes->info('password ' . $password);
    }
}

final class Notes
{
    public function info(string $message): void {}
}
