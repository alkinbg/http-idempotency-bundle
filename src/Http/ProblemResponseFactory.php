<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Http;

use Symfony\Component\HttpFoundation\Response;

final readonly class ProblemResponseFactory
{
    public function invalidKey(): Response
    {
        return new Response(
            content: json_encode([
                'type' => 'urn:alkinbg:http-idempotency:invalid-key',
                'title' => 'Invalid idempotency key',
                'status' => 400,
                'detail' => 'The request must include exactly one valid idempotency key.',
            ], \JSON_THROW_ON_ERROR),
            status: 400,
            headers: ['Content-Type' => 'application/problem+json'],
        );
    }

    public function requestInProgress(): Response
    {
        return new Response(
            content: json_encode([
                'type' => 'urn:alkinbg:http-idempotency:request-in-progress',
                'title' => 'Request already in progress',
                'status' => 409,
                'detail' => 'A request with this idempotency key is still being processed.',
            ], \JSON_THROW_ON_ERROR),
            status: 409,
            headers: ['Content-Type' => 'application/problem+json'],
        );
    }

    public function keyReused(): Response
    {
        return new Response(
            content: json_encode([
                'type' => 'urn:alkinbg:http-idempotency:key-reused',
                'title' => 'Idempotency key reused',
                'status' => 422,
                'detail' => 'This idempotency key was already used for a different request.',
            ], \JSON_THROW_ON_ERROR),
            status: 422,
            headers: ['Content-Type' => 'application/problem+json'],
        );
    }

    public function unsupportedResponse(): Response
    {
        return new Response(
            content: json_encode([
                'type' => 'urn:alkinbg:http-idempotency:unsupported-response',
                'title' => 'Unsupported response type',
                'status' => 500,
                'detail' => 'The response cannot be safely stored for idempotent replay.',
            ], \JSON_THROW_ON_ERROR),
            status: 500,
            headers: ['Content-Type' => 'application/problem+json'],
        );
    }

    public function protectionUnavailable(): Response
    {
        return new Response(
            content: json_encode([
                'type' => 'urn:alkinbg:http-idempotency:protection-unavailable',
                'title' => 'Idempotency protection unavailable',
                'status' => 503,
                'detail' => 'Idempotency protection is temporarily unavailable.',
            ], \JSON_THROW_ON_ERROR),
            status: 503,
            headers: ['Content-Type' => 'application/problem+json'],
        );
    }
}
