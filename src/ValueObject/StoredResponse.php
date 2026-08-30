<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\ValueObject;

final readonly class StoredResponse
{
    /**
     * @param array<string, list<string>> $headers
     */
    public function __construct(
        public int $statusCode,
        public string $body,
        public array $headers,
    ) {
    }
}
