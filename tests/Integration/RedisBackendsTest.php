<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Integration;

use Alkin\HttpIdempotencyBundle\Storage\CacheIdempotencyStore;
use Alkin\HttpIdempotencyBundle\Storage\CacheRecordCodec;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Alkin\HttpIdempotencyBundle\ValueObject\StoredResponse;
use PHPUnit\Framework\TestCase;
use Predis\Client;
use Predis\Response\Status;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\RedisStore;

final class RedisBackendsTest extends TestCase
{
    private string $redisUrl;
    private Client $clientA;
    private Client $clientB;
    private RedisAdapter $poolA;
    private RedisAdapter $poolB;
    private CacheIdempotencyStore $storeA;
    private CacheIdempotencyStore $storeB;

    protected function setUp(): void
    {
        $redisUrl = getenv('REDIS_URL');

        if (false === $redisUrl || '' === $redisUrl) {
            self::markTestSkipped('REDIS_URL is required for shared Redis backend integration tests.');
        }

        $this->redisUrl = $redisUrl;
        $this->clientA = new Client($this->redisUrl);
        $this->clientB = new Client($this->redisUrl);

        $pongA = $this->clientA->ping();
        self::assertInstanceOf(Status::class, $pongA);
        self::assertSame('PONG', $pongA->getPayload());

        $pongB = $this->clientB->ping();
        self::assertInstanceOf(Status::class, $pongB);
        self::assertSame('PONG', $pongB->getPayload());

        $namespace = 'http_idempotency_test_'.bin2hex(random_bytes(8));
        $this->poolA = new RedisAdapter($this->clientA, $namespace);
        $this->poolB = new RedisAdapter($this->clientB, $namespace);
        $codec = new CacheRecordCodec();
        $this->storeA = new CacheIdempotencyStore($this->poolA, $codec);
        $this->storeB = new CacheIdempotencyStore($this->poolB, $codec);
    }

    protected function tearDown(): void
    {
        if (isset($this->poolA)) {
            $this->poolA->clear();
        }

        if (isset($this->clientA)) {
            $this->clientA->disconnect();
        }

        if (isset($this->clientB)) {
            $this->clientB->disconnect();
        }
    }

    public function testProcessingAndCompletedStateAreVisibleAcrossIndependentClients(): void
    {
        $identity = $this->identity();
        $fingerprint = hash('sha256', 'shared-redis-payload');

        $this->storeA->saveProcessing($identity, $fingerprint, 30);

        $processing = $this->storeB->read($identity);
        self::assertInstanceOf(IdempotencyRecord::class, $processing);
        self::assertTrue($processing->isProcessing());
        self::assertSame($fingerprint, $processing->fingerprint());

        $completed = IdempotencyRecord::completed(
            $fingerprint,
            new StoredResponse(
                201,
                '{"ok":true}',
                [
                    'Content-Type' => ['application/json'],
                    'Location' => ['/orders/42'],
                ],
            ),
            time(),
        );
        $this->storeA->saveCompleted($identity, $completed, 30);

        $readCompleted = $this->storeB->read($identity);
        self::assertInstanceOf(IdempotencyRecord::class, $readCompleted);
        self::assertTrue($readCompleted->isCompleted());
        self::assertSame($fingerprint, $readCompleted->fingerprint());

        $storedResponse = $readCompleted->storedResponse();
        self::assertNotNull($storedResponse);
        self::assertSame(201, $storedResponse->statusCode);
        self::assertSame('{"ok":true}', $storedResponse->body);
        self::assertSame('/orders/42', $storedResponse->headers['Location'][0]);
    }

    public function testLockOwnershipIsExclusiveAcrossIndependentClients(): void
    {
        $factoryA = new LockFactory(new RedisStore($this->clientA));
        $factoryB = new LockFactory(new RedisStore($this->clientB));
        $resource = 'http_idempotency.'.bin2hex(random_bytes(32));
        $lockA = $factoryA->createLock($resource, 10.0, false);
        $lockB = $factoryB->createLock($resource, 10.0, false);

        try {
            self::assertTrue($lockA->acquire(false));
            self::assertFalse($lockB->acquire(false));

            $lockA->release();

            self::assertTrue($lockB->acquire(false));
        } finally {
            if ($lockA->isAcquired()) {
                $lockA->release();
            }

            if ($lockB->isAcquired()) {
                $lockB->release();
            }
        }
    }

    private function identity(): IdempotencyIdentity
    {
        return new IdempotencyIdentity(bin2hex(random_bytes(32)));
    }
}
