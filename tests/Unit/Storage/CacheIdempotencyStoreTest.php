<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Storage;

use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use Alkin\HttpIdempotencyBundle\Storage\CacheIdempotencyStore;
use Alkin\HttpIdempotencyBundle\Storage\CacheRecordCodec;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Alkin\HttpIdempotencyBundle\ValueObject\StoredResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class CacheIdempotencyStoreTest extends TestCase
{
    private const FINGERPRINT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testMissingIdentityReturnsNull(): void
    {
        $store = $this->createStore();

        self::assertNull($store->read($this->identity('b')));
    }

    public function testProcessingRecordRoundTrips(): void
    {
        $store = $this->createStore();
        $identity = $this->identity('c');
        $before = time();

        $store->saveProcessing($identity, self::FINGERPRINT, 60);
        $record = $store->read($identity);

        self::assertNotNull($record);
        self::assertTrue($record->isProcessing());
        self::assertFalse($record->isCompleted());
        self::assertSame(self::FINGERPRINT, $record->fingerprint());
        self::assertNull($record->storedResponse());
        self::assertGreaterThanOrEqual($before, $record->createdAt());
        self::assertLessThanOrEqual(time(), $record->createdAt());
    }

    public function testCompletedRecordRoundTripsIncludingStoredResponse(): void
    {
        $store = $this->createStore();
        $identity = $this->identity('d');
        $storedResponse = new StoredResponse(
            201,
            'created',
            [
                'Content-Type' => ['application/json'],
                'Location' => ['/orders/42'],
            ],
        );
        $record = IdempotencyRecord::completed(self::FINGERPRINT, $storedResponse, 1788038400);

        $store->saveCompleted($identity, $record, 3600);
        $loaded = $store->read($identity);

        self::assertNotNull($loaded);
        self::assertTrue($loaded->isCompleted());
        self::assertFalse($loaded->isProcessing());
        self::assertSame(self::FINGERPRINT, $loaded->fingerprint());
        self::assertSame(1788038400, $loaded->createdAt());

        $loadedResponse = $loaded->storedResponse();
        self::assertNotNull($loadedResponse);
        self::assertSame(201, $loadedResponse->statusCode);
        self::assertSame('created', $loadedResponse->body);
        self::assertSame($storedResponse->headers, $loadedResponse->headers);
    }

    public function testCompletedRecordReplacesProcessingRecord(): void
    {
        $store = $this->createStore();
        $identity = $this->identity('e');

        $store->saveProcessing($identity, self::FINGERPRINT, 60);
        $store->saveCompleted(
            $identity,
            IdempotencyRecord::completed(
                self::FINGERPRINT,
                new StoredResponse(204, '', []),
                1788038400,
            ),
            3600,
        );

        $record = $store->read($identity);

        self::assertNotNull($record);
        self::assertTrue($record->isCompleted());
        self::assertSame(204, $record->storedResponse()?->statusCode);
    }

    public function testCacheKeyUsesOnlyFixedSizeIdentityDigest(): void
    {
        $pool = new ArrayAdapter();
        $store = new CacheIdempotencyStore($pool, new CacheRecordCodec());
        $identity = (new IdempotencyIdentityFactory())->create(
            'POST route:orders',
            'anonymous',
            'raw-client-idempotency-key',
        );

        $store->saveProcessing($identity, self::FINGERPRINT, 60);

        $keys = array_keys($pool->getValues());
        $expected = 'http_idempotency.'.$identity->value();

        self::assertSame([$expected], $keys);
        self::assertSame(81, \strlen($expected));
        self::assertStringNotContainsString('raw-client-idempotency-key', $expected);
    }

    public function testSaveCompletedRejectsProcessingRecord(): void
    {
        $store = $this->createStore();

        $this->expectException(\InvalidArgumentException::class);
        $store->saveCompleted(
            $this->identity('f'),
            IdempotencyRecord::processing(self::FINGERPRINT, 1788038400),
            60,
        );
    }

    public function testCodecRejectsUnknownVersion(): void
    {
        $codec = new CacheRecordCodec();

        $this->expectException(\UnexpectedValueException::class);
        $codec->decode([
            'v' => 2,
            'state' => 'processing',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => null,
        ]);
    }

    #[DataProvider('malformedRecords')]
    public function testCodecRejectsMalformedRecordShapes(mixed $value): void
    {
        $codec = new CacheRecordCodec();

        $this->expectException(\UnexpectedValueException::class);
        $codec->decode($value);
    }

    /**
     * @return iterable<string, array{0: mixed}>
     */
    public static function malformedRecords(): iterable
    {
        yield 'not an array' => ['invalid'];
        yield 'missing state' => [[
            'v' => 1,
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => null,
        ]];
        yield 'unknown state' => [[
            'v' => 1,
            'state' => 'unknown',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => null,
        ]];
        yield 'invalid fingerprint' => [[
            'v' => 1,
            'state' => 'processing',
            'fingerprint' => 'not-a-digest',
            'created_at' => 1788038400,
            'response' => null,
        ]];
        yield 'invalid created_at' => [[
            'v' => 1,
            'state' => 'processing',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 'yesterday',
            'response' => null,
        ]];
        yield 'processing with response' => [[
            'v' => 1,
            'state' => 'processing',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => [
                'status' => 201,
                'body' => 'created',
                'headers' => [],
            ],
        ]];
        yield 'completed without response' => [[
            'v' => 1,
            'state' => 'completed',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => null,
        ]];
        yield 'invalid response status' => [[
            'v' => 1,
            'state' => 'completed',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => [
                'status' => '201',
                'body' => 'created',
                'headers' => [],
            ],
        ]];
        yield 'invalid response body' => [[
            'v' => 1,
            'state' => 'completed',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => [
                'status' => 201,
                'body' => ['created'],
                'headers' => [],
            ],
        ]];
        yield 'invalid response headers' => [[
            'v' => 1,
            'state' => 'completed',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => [
                'status' => 201,
                'body' => 'created',
                'headers' => ['X-Test' => 'not-a-list'],
            ],
        ]];
        yield 'invalid response header value' => [[
            'v' => 1,
            'state' => 'completed',
            'fingerprint' => self::FINGERPRINT,
            'created_at' => 1788038400,
            'response' => [
                'status' => 201,
                'body' => 'created',
                'headers' => ['X-Test' => ['ok', 42]],
            ],
        ]];
    }

    private function createStore(): CacheIdempotencyStore
    {
        return new CacheIdempotencyStore(new ArrayAdapter(), new CacheRecordCodec());
    }

    private function identity(string $hexCharacter): IdempotencyIdentity
    {
        return new IdempotencyIdentity(str_repeat($hexCharacter, 64));
    }
}
