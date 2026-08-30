<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Contract;

use Symfony\Component\HttpFoundation\Request;

interface RequestFingerprintInterface
{
    /**
     * Return a lowercase 64-character SHA-256 hexadecimal digest describing
     * request equivalence for the protected operation.
     *
     * Implementations should hash a deterministic canonical representation of
     * the request and must not return raw request payloads, credentials, or
     * other sensitive values.
     */
    public function fingerprint(Request $request, string $operation): string;
}
