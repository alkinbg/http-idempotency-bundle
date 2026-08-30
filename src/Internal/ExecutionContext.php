<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Internal;

use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Symfony\Component\Lock\LockInterface;

final class ExecutionContext
{
    public bool $finalized = false;

    public function __construct(
        public readonly IdempotencyIdentity $identity,
        public readonly string $fingerprint,
        public readonly LockInterface $lock,
    ) {
    }
}
