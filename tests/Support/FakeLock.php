<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Support;

use Symfony\Component\Lock\SharedLockInterface;

final class FakeLock implements SharedLockInterface
{
    public bool $acquireResult = true;
    public bool $acquired = false;
    public bool $expired = false;
    public ?float $remainingLifetime = 300.0;
    public ?\Throwable $acquireException = null;
    public ?\Throwable $releaseException = null;
    public int $acquireCalls = 0;
    public int $acquireReadCalls = 0;
    public int $refreshCalls = 0;
    public int $isAcquiredCalls = 0;
    public int $releaseCalls = 0;
    public int $isExpiredCalls = 0;

    /** @var list<bool> */
    public array $blockingCalls = [];

    /** @var (\Closure(string): void)|null */
    public ?\Closure $onCall = null;

    public function acquire(bool $blocking = false): bool
    {
        ++$this->acquireCalls;
        $this->blockingCalls[] = $blocking;
        $this->log('lock.acquire');

        if (null !== $this->acquireException) {
            throw $this->acquireException;
        }

        if ($this->acquireResult) {
            $this->acquired = true;
        }

        return $this->acquireResult;
    }

    public function acquireRead(bool $blocking = false): bool
    {
        ++$this->acquireReadCalls;
        $this->log('lock.acquireRead');

        return $this->acquire($blocking);
    }

    public function refresh(?float $ttl = null): void
    {
        ++$this->refreshCalls;
        $this->remainingLifetime = $ttl ?? $this->remainingLifetime;
        $this->log('lock.refresh');
    }

    public function isAcquired(): bool
    {
        ++$this->isAcquiredCalls;
        $this->log('lock.isAcquired');

        return $this->acquired;
    }

    public function release(): void
    {
        ++$this->releaseCalls;
        $this->log('lock.release');

        if (null !== $this->releaseException) {
            throw $this->releaseException;
        }

        $this->acquired = false;
    }

    public function isExpired(): bool
    {
        ++$this->isExpiredCalls;
        $this->log('lock.isExpired');

        return $this->expired;
    }

    public function getRemainingLifetime(): ?float
    {
        $this->log('lock.getRemainingLifetime');

        return $this->remainingLifetime;
    }

    private function log(string $call): void
    {
        if (null !== $this->onCall) {
            ($this->onCall)($call);
        }
    }
}
