<?php

namespace App\Service;

use Symfony\Contracts\Service\ResetInterface;

/** Reset requests of the current HTTP request, handled once the answer has left. */
final class PasswordResetQueue implements ResetInterface
{
    /** @var list<array{string, string}> */
    private array $requests = [];

    public function add(string $email, string $locale): void
    {
        $this->requests[] = [$email, $locale];
    }

    /** @return list<array{string, string}> */
    public function take(): array
    {
        [$requests, $this->requests] = [$this->requests, []];

        return $requests;
    }

    public function reset(): void
    {
        $this->requests = [];
    }
}
