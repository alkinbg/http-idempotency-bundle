<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Request;

use Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface;
use Symfony\Component\HttpFoundation\Request;

final readonly class Sha256RequestFingerprint implements RequestFingerprintInterface
{
    public function fingerprint(Request $request, string $operation): string
    {
        $query = json_encode(
            $this->normalizeQueryValue($request->query->all()),
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE,
        );

        $contentType = strtolower(trim((string) $request->headers->get('Content-Type', '')));

        return hash('sha256', $this->encodeFields([
            $request->getMethod(),
            $operation,
            $request->getPathInfo(),
            $query,
            $contentType,
            $request->getContent(),
        ]));
    }

    private function normalizeQueryValue(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return array_map($this->normalizeQueryValue(...), $value);
        }

        ksort($value, \SORT_STRING);

        foreach ($value as $key => $item) {
            $value[$key] = $this->normalizeQueryValue($item);
        }

        return $value;
    }

    /**
     * @param list<string> $fields
     */
    private function encodeFields(array $fields): string
    {
        $encoded = '';

        foreach ($fields as $field) {
            $encoded .= \strlen($field).':'.$field;
        }

        return $encoded;
    }
}
