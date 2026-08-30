<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Response;

use Alkin\HttpIdempotencyBundle\Response\StoredResponseFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

final class StoredResponseFactoryTest extends TestCase
{
    /**
     * @var list<string>
     */
    private const FORBIDDEN_HEADERS = [
        'connection',
        'keep-alive',
        'proxy-authenticate',
        'proxy-authorization',
        'te',
        'trailer',
        'transfer-encoding',
        'upgrade',
        'content-length',
        'date',
        'server',
        'set-cookie',
    ];

    public function testCaptureStoresOnlyReplayableEndToEndHeaders(): void
    {
        $response = $this->createResponse();
        $stored = (new StoredResponseFactory())->capture($response);

        self::assertSame(201, $stored->statusCode);
        self::assertSame('created', $stored->body);
        self::assertSame(['application/json'], $this->header($stored->headers, 'content-type'));
        self::assertSame(['/orders/42'], $this->header($stored->headers, 'location'));
        self::assertSame(['first', 'second'], $this->header($stored->headers, 'x-example'));

        $normalized = array_change_key_case($stored->headers, \CASE_LOWER);

        foreach (self::FORBIDDEN_HEADERS as $header) {
            self::assertArrayNotHasKey($header, $normalized);
        }
    }

    public function testReplayBuildsFreshNormalResponseWithoutCookiesOrStoredProcessHeaders(): void
    {
        $factory = new StoredResponseFactory();
        $stored = $factory->capture($this->createResponse());
        $replayed = $factory->replay($stored);

        self::assertSame(Response::class, $replayed::class);
        self::assertSame(201, $replayed->getStatusCode());
        self::assertSame('created', $replayed->getContent());
        self::assertSame('/orders/42', $replayed->headers->get('Location'));
        self::assertSame(['first', 'second'], $replayed->headers->all('X-Example'));
        self::assertSame([], $replayed->headers->getCookies());
        self::assertNotSame('Sat, 01 Jan 2000 00:00:00 GMT', $replayed->headers->get('Date'));
        self::assertNull($replayed->headers->get('Server'));
        self::assertNull($replayed->headers->get('Connection'));
    }

    private function createResponse(): Response
    {
        $response = new Response('created', 201, [
            'Content-Type' => 'application/json',
            'Location' => '/orders/42',
            'X-Example' => ['first', 'second'],
            'Date' => 'Sat, 01 Jan 2000 00:00:00 GMT',
            'Server' => 'example-server',
            'Content-Length' => '7',
            'cOnNeCtIoN' => 'keep-alive',
            'Keep-Alive' => 'timeout=5',
            'Proxy-Authenticate' => 'Basic',
            'Proxy-Authorization' => 'secret',
            'TE' => 'trailers',
            'Trailer' => 'Expires',
            'Transfer-Encoding' => 'chunked',
            'Upgrade' => 'h2c',
        ]);
        $response->headers->setCookie(Cookie::create('session', 'secret'));

        return $response;
    }

    /**
     * @param array<string, list<string>> $headers
     *
     * @return list<string>|null
     */
    private function header(array $headers, string $name): ?array
    {
        foreach ($headers as $headerName => $values) {
            if (0 === strcasecmp($headerName, $name)) {
                return $values;
            }
        }

        return null;
    }
}
