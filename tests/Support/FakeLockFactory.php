<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Support;

use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\SharedLockInterface;
use Symfony\Component\Lock\Store\InMemoryStore;

final class FakeLockFactory extends LockFactory
{
    public int $createCalls = 0;
    public ?string $lastResource = null;
    public ?float $lastTtl = null;
    public ?bool $lastAutoRelease = null;
    public ?\Throwable $createException = null;

    public function __construct(private readonly SharedLockInterface $lock)
    {
        parent::__construct(new InMemoryStore());
    }

    public function createLock(string $resource, ?float $ttl = 300.0, bool $autoRelease = true): SharedLockInterface
    {
        ++$this->createCalls;
        $this->lastResource = $resource;
        $this->lastTtl = $ttl;
        $this->lastAutoRelease = $autoRelease;

        if (null !== $this->createException) {
            throw $this->createException;
        }

        return $this->lock;
    }
}
