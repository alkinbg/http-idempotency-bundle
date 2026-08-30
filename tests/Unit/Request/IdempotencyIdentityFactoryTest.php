<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Request;

use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use PHPUnit\Framework\TestCase;

final class IdempotencyIdentityFactoryTest extends TestCase
{
    public function testIdenticalTupleProducesStableOpaqueDigest(): void
    {
        $factory = new IdempotencyIdentityFactory();

        $first = $factory->create('POST route:orders', 'user:example:alice', 'secret-client-key');
        $second = $factory->create('POST route:orders', 'user:example:alice', 'secret-client-key');

        self::assertSame($first->value(), $second->value());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first->value());
        self::assertStringNotContainsString('secret-client-key', $first->value());
        self::assertStringNotContainsString('alice', $first->value());
    }

    public function testEveryIdentityFieldContributesToDigest(): void
    {
        $factory = new IdempotencyIdentityFactory();
        $base = $factory->create('POST route:orders', 'anonymous', 'key')->value();

        self::assertNotSame($base, $factory->create('POST route:payments', 'anonymous', 'key')->value());
        self::assertNotSame($base, $factory->create('POST route:orders', 'tenant:2', 'key')->value());
        self::assertNotSame($base, $factory->create('POST route:orders', 'anonymous', 'other-key')->value());
    }
}
