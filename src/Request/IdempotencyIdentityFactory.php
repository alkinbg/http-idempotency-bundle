<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Request;

use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;

final readonly class IdempotencyIdentityFactory
{
    public function create(string $operation, string $scope, string $key): IdempotencyIdentity
    {
        return new IdempotencyIdentity(hash('sha256', $this->encodeFields([$operation, $scope, $key])));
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
