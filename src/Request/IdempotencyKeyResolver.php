<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Request;

use Symfony\Component\HttpFoundation\Request;

final readonly class IdempotencyKeyResolver
{
    public function __construct(
        private string $headerName,
        private int $maxByteLength,
    ) {
        if ('' === trim($headerName)) {
            throw new \InvalidArgumentException('Idempotency header name must not be empty.');
        }

        if ($maxByteLength < 1) {
            throw new \InvalidArgumentException('Maximum idempotency key length must be at least one byte.');
        }
    }

    public function resolve(Request $request): string
    {
        $values = $request->headers->all($this->headerName);

        if (1 !== \count($values) || !\is_string($values[0])) {
            throw new \InvalidArgumentException('Exactly one idempotency key header value is required.');
        }

        $key = trim($values[0]);

        if ('' === $key) {
            throw new \InvalidArgumentException('Idempotency key must not be empty.');
        }

        if (1 === preg_match('/[\x00-\x1F\x7F]/', $key)) {
            throw new \InvalidArgumentException('Idempotency key must not contain control characters.');
        }

        if (\strlen($key) > $this->maxByteLength) {
            throw new \InvalidArgumentException('Idempotency key exceeds the configured maximum length.');
        }

        return $key;
    }
}
