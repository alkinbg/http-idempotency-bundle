<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Support;

use Alkin\HttpIdempotencyBundle\Contract\IdempotencyStoreInterface;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;

final class InMemoryIdempotencyStore implements IdempotencyStoreInterface
{
    /** @var array<string, IdempotencyRecord> */
    public array $records = [];

    /** @var list<IdempotencyRecord|null> */
    public array $readQueue = [];

    public ?\Throwable $readException = null;
    public ?\Throwable $saveProcessingException = null;
    public ?\Throwable $saveCompletedException = null;
    public int $readCalls = 0;
    public int $saveProcessingCalls = 0;
    public int $saveCompletedCalls = 0;
    public ?IdempotencyIdentity $lastProcessingIdentity = null;
    public ?string $lastProcessingFingerprint = null;
    public ?int $lastProcessingTtl = null;
    public ?IdempotencyIdentity $lastCompletedIdentity = null;
    public ?IdempotencyRecord $lastCompletedRecord = null;
    public ?int $lastCompletedTtl = null;

    /** @var (\Closure(string): void)|null */
    public ?\Closure $onCall = null;

    public function read(IdempotencyIdentity $identity): ?IdempotencyRecord
    {
        ++$this->readCalls;
        $this->log('store.read');

        if (null !== $this->readException) {
            throw $this->readException;
        }

        if ([] !== $this->readQueue) {
            return array_shift($this->readQueue);
        }

        return $this->records[$identity->value()] ?? null;
    }

    public function saveProcessing(
        IdempotencyIdentity $identity,
        string $fingerprint,
        int $ttl,
    ): void {
        ++$this->saveProcessingCalls;
        $this->lastProcessingIdentity = $identity;
        $this->lastProcessingFingerprint = $fingerprint;
        $this->lastProcessingTtl = $ttl;
        $this->log('store.saveProcessing');

        if (null !== $this->saveProcessingException) {
            throw $this->saveProcessingException;
        }

        $this->records[$identity->value()] = IdempotencyRecord::processing($fingerprint, time());
    }

    public function saveCompleted(
        IdempotencyIdentity $identity,
        IdempotencyRecord $record,
        int $ttl,
    ): void {
        ++$this->saveCompletedCalls;
        $this->lastCompletedIdentity = $identity;
        $this->lastCompletedRecord = $record;
        $this->lastCompletedTtl = $ttl;
        $this->log('store.saveCompleted');

        if (null !== $this->saveCompletedException) {
            throw $this->saveCompletedException;
        }

        $this->records[$identity->value()] = $record;
    }

    public function seed(IdempotencyIdentity $identity, IdempotencyRecord $record): void
    {
        $this->records[$identity->value()] = $record;
    }

    public function queueReads(?IdempotencyRecord ...$records): void
    {
        array_push($this->readQueue, ...$records);
    }

    private function log(string $call): void
    {
        if (null !== $this->onCall) {
            ($this->onCall)($call);
        }
    }
}
