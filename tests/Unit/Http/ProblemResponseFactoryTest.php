<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Http;

use Alkin\HttpIdempotencyBundle\Http\ProblemResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProblemResponseFactoryTest extends TestCase
{
    /**
     * @param 'invalidKey'|'keyReused'|'protectionUnavailable'|'requestInProgress'|'unsupportedResponse' $method
     * @param non-empty-string                                                                           $type
     * @param non-empty-string                                                                           $title
     * @param non-empty-string                                                                           $detail
     */
    #[DataProvider('problems')]
    public function testProblemResponsesAreStableAndContainOnlySafeFields(
        string $method,
        int $status,
        string $type,
        string $title,
        string $detail,
    ): void {
        $factory = new ProblemResponseFactory();
        $response = match ($method) {
            'invalidKey' => $factory->invalidKey(),
            'requestInProgress' => $factory->requestInProgress(),
            'keyReused' => $factory->keyReused(),
            'unsupportedResponse' => $factory->unsupportedResponse(),
            'protectionUnavailable' => $factory->protectionUnavailable(),
        };

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->headers->get('Content-Type'));

        $content = $response->getContent();

        if (false === $content) {
            self::fail('Problem response content must be available as a string.');
        }

        self::assertSame(
            [
                'type' => $type,
                'title' => $title,
                'status' => $status,
                'detail' => $detail,
            ],
            json_decode($content, true, 512, \JSON_THROW_ON_ERROR),
        );

        foreach ([
            'raw-client-key-SECRET',
            '{"card":"4111111111111111"}',
            'user:App\\User:alice@example.test',
            'http_idempotency.deadbeef',
            'security.token_storage',
            'Redis connection refused at 10.0.0.42',
        ] as $sensitiveValue) {
            self::assertStringNotContainsString($sensitiveValue, $content);
        }
    }

    /**
     * @return iterable<string, array{0: 'invalidKey'|'keyReused'|'protectionUnavailable'|'requestInProgress'|'unsupportedResponse', 1: int, 2: non-empty-string, 3: non-empty-string, 4: non-empty-string}>
     */
    public static function problems(): iterable
    {
        yield 'invalid key' => [
            'invalidKey',
            400,
            'urn:alkinbg:http-idempotency:invalid-key',
            'Invalid idempotency key',
            'The request must include exactly one valid idempotency key.',
        ];
        yield 'request in progress' => [
            'requestInProgress',
            409,
            'urn:alkinbg:http-idempotency:request-in-progress',
            'Request already in progress',
            'A request with this idempotency key is still being processed.',
        ];
        yield 'key reused' => [
            'keyReused',
            422,
            'urn:alkinbg:http-idempotency:key-reused',
            'Idempotency key reused',
            'This idempotency key was already used for a different request.',
        ];
        yield 'unsupported response' => [
            'unsupportedResponse',
            500,
            'urn:alkinbg:http-idempotency:unsupported-response',
            'Unsupported response type',
            'The response cannot be safely stored for idempotent replay.',
        ];
        yield 'protection unavailable' => [
            'protectionUnavailable',
            503,
            'urn:alkinbg:http-idempotency:protection-unavailable',
            'Idempotency protection unavailable',
            'Idempotency protection is temporarily unavailable.',
        ];
    }
}
