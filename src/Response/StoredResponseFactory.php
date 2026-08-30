<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Response;

use Alkin\HttpIdempotencyBundle\ValueObject\StoredResponse;
use Symfony\Component\HttpFoundation\Response;

final readonly class StoredResponseFactory
{
    /**
     * @var array<string, true>
     */
    private const EXCLUDED_HEADERS = [
        'connection' => true,
        'keep-alive' => true,
        'proxy-authenticate' => true,
        'proxy-authorization' => true,
        'te' => true,
        'trailer' => true,
        'transfer-encoding' => true,
        'upgrade' => true,
        'content-length' => true,
        'date' => true,
        'server' => true,
        'set-cookie' => true,
    ];

    public function capture(Response $response): StoredResponse
    {
        $content = $response->getContent();

        if (false === $content) {
            throw new \LogicException('Response content cannot be captured for idempotent replay.');
        }

        /** @var array<string, list<string>> $sourceHeaders */
        $sourceHeaders = $response->headers->allPreserveCaseWithoutCookies();
        $headers = [];

        foreach ($sourceHeaders as $name => $values) {
            if (isset(self::EXCLUDED_HEADERS[strtolower($name)])) {
                continue;
            }

            $headers[$name] = $values;
        }

        return new StoredResponse(
            statusCode: $response->getStatusCode(),
            body: $content,
            headers: $headers,
        );
    }

    public function replay(StoredResponse $stored): Response
    {
        return new Response(
            content: $stored->body,
            status: $stored->statusCode,
            headers: $stored->headers,
        );
    }
}
