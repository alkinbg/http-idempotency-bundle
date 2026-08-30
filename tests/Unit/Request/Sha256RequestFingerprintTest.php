<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Request;

use Alkin\HttpIdempotencyBundle\Request\Sha256RequestFingerprint;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class Sha256RequestFingerprintTest extends TestCase
{
    public function testEquivalentQueryOrderAndContentTypeCaseProduceSameFingerprint(): void
    {
        $fingerprinter = new Sha256RequestFingerprint();

        $first = Request::create(
            '/orders?a=1&b=2',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"x":1}',
        );
        $second = Request::create(
            '/orders?b=2&a=1',
            'POST',
            server: ['CONTENT_TYPE' => 'Application/JSON'],
            content: '{"x":1}',
        );

        self::assertSame(
            $fingerprinter->fingerprint($first, 'POST route:orders'),
            $fingerprinter->fingerprint($second, 'POST route:orders'),
        );
    }

    public function testBodyBytesAreNotSemanticallyCanonicalized(): void
    {
        $fingerprinter = new Sha256RequestFingerprint();
        $first = Request::create('/orders', 'POST', content: '{"x":1}');
        $second = Request::create('/orders', 'POST', content: '{ "x": 1 }');

        self::assertNotSame(
            $fingerprinter->fingerprint($first, 'POST route:orders'),
            $fingerprinter->fingerprint($second, 'POST route:orders'),
        );
    }

    public function testPathAndOperationAreFingerprintInputs(): void
    {
        $fingerprinter = new Sha256RequestFingerprint();
        $request = Request::create('/orders', 'POST', content: 'same');
        $otherPath = Request::create('/payments', 'POST', content: 'same');

        $base = $fingerprinter->fingerprint($request, 'POST route:orders');

        self::assertNotSame($base, $fingerprinter->fingerprint($otherPath, 'POST route:orders'));
        self::assertNotSame($base, $fingerprinter->fingerprint($request, 'POST route:other'));
    }

    public function testNestedAssociativeQueryKeysAreSortedButListOrderIsPreserved(): void
    {
        $fingerprinter = new Sha256RequestFingerprint();
        $first = Request::create('/orders?filter[b]=2&filter[a]=1&list[]=first&list[]=second', 'POST');
        $same = Request::create('/orders?list[]=first&list[]=second&filter[a]=1&filter[b]=2', 'POST');
        $differentListOrder = Request::create('/orders?filter[a]=1&filter[b]=2&list[]=second&list[]=first', 'POST');

        $firstFingerprint = $fingerprinter->fingerprint($first, 'POST route:orders');

        self::assertSame($firstFingerprint, $fingerprinter->fingerprint($same, 'POST route:orders'));
        self::assertNotSame($firstFingerprint, $fingerprinter->fingerprint($differentListOrder, 'POST route:orders'));
    }

    public function testLengthDelimitedFieldsAvoidAmbiguousConcatenation(): void
    {
        $fingerprinter = new Sha256RequestFingerprint();
        $request = Request::create('/bc', 'POST', content: 'd');

        self::assertNotSame(
            $fingerprinter->fingerprint($request, 'a'),
            $fingerprinter->fingerprint($request, 'ab'),
        );
    }
}
