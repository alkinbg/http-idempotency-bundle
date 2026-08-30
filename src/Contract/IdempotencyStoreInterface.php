<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Contract;

use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;

interface IdempotencyStoreInterface
{
    public function read(IdempotencyIdentity $identity): ?IdempotencyRecord;

    public function saveProcessing(
        IdempotencyIdentity $identity,
        string $fingerprint,
        int $ttl,
    ): void;

    public function saveCompleted(
        IdempotencyIdentity $identity,
        IdempotencyRecord $record,
        int $ttl,
    ): void;
}
