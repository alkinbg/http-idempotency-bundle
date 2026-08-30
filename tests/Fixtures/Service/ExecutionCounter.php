<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service;

final class ExecutionCounter
{
    /** @var array<string, int> */
    private array $counts = [];

    public function increment(string $name): int
    {
        return $this->counts[$name] = ($this->counts[$name] ?? 0) + 1;
    }

    public function get(string $name): int
    {
        return $this->counts[$name] ?? 0;
    }

    public function reset(): void
    {
        $this->counts = [];
    }
}
