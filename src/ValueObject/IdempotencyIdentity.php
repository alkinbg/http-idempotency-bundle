<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\ValueObject;

final readonly class IdempotencyIdentity
{
    public function __construct(private string $value)
    {
        if (1 !== preg_match('/\A[a-f0-9]{64}\z/', $value)) {
            throw new \InvalidArgumentException('Idempotency identity must be a lowercase SHA-256 digest.');
        }
    }

    public function value(): string
    {
        return $this->value;
    }
}
