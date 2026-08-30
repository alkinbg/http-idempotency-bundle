<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Response;

use Alkin\HttpIdempotencyBundle\Response\DefaultResponsePolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DefaultResponsePolicyTest extends TestCase
{
    public function testOrdinaryResponsesAreReplayableRegardlessOfStatus(): void
    {
        $policy = new DefaultResponsePolicy();

        self::assertTrue($policy->isReplayable(new Response('created', 201)));
        self::assertTrue($policy->isReplayable(new Response('bad request', 400)));
        self::assertTrue($policy->isReplayable(new Response('failed', 500)));
    }

    public function testStreamedAndFileResponsesAreNotReplayable(): void
    {
        $policy = new DefaultResponsePolicy();

        self::assertFalse($policy->isReplayable(new StreamedResponse(static function (): void {})));
        self::assertFalse($policy->isReplayable(new BinaryFileResponse(__FILE__)));
    }
}
