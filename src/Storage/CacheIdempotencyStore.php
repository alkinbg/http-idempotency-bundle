<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Storage;

use Alkin\HttpIdempotencyBundle\Contract\IdempotencyStoreInterface;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Psr\Cache\CacheItemPoolInterface;

final readonly class CacheIdempotencyStore implements IdempotencyStoreInterface
{
    private const KEY_PREFIX = 'http_idempotency.';

    public function __construct(
        private CacheItemPoolInterface $pool,
        private CacheRecordCodec $codec,
    ) {
    }

    public function read(IdempotencyIdentity $identity): ?IdempotencyRecord
    {
        $item = $this->pool->getItem($this->key($identity));

        if (!$item->isHit()) {
            return null;
        }

        return $this->codec->decode($item->get());
    }

    public function saveProcessing(
        IdempotencyIdentity $identity,
        string $fingerprint,
        int $ttl,
    ): void {
        $this->saveRecord(
            $identity,
            IdempotencyRecord::processing($fingerprint, time()),
            $ttl,
        );
    }

    public function saveCompleted(
        IdempotencyIdentity $identity,
        IdempotencyRecord $record,
        int $ttl,
    ): void {
        if (!$record->isCompleted()) {
            throw new \InvalidArgumentException('Only completed idempotency records can be saved as completed.');
        }

        $this->saveRecord($identity, $record, $ttl);
    }

    private function saveRecord(IdempotencyIdentity $identity, IdempotencyRecord $record, int $ttl): void
    {
        if (1 > $ttl) {
            throw new \InvalidArgumentException('Idempotency record TTL must be at least one second.');
        }

        $item = $this->pool->getItem($this->key($identity));
        $item->set($this->codec->encode($record));
        $item->expiresAfter($ttl);

        if (!$this->pool->save($item)) {
            throw new \RuntimeException('Unable to persist idempotency record.');
        }
    }

    private function key(IdempotencyIdentity $identity): string
    {
        return self::KEY_PREFIX.$identity->value();
    }
}
