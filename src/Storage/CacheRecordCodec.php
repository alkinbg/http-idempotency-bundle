<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Storage;

use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Alkin\HttpIdempotencyBundle\ValueObject\StoredResponse;

final readonly class CacheRecordCodec
{
    private const VERSION = 1;

    /**
     * @return array{
     *     v: 1,
     *     state: 'processing'|'completed',
     *     fingerprint: string,
     *     created_at: int,
     *     response: array{status: int, body: string, headers: array<string, list<string>>}|null
     * }
     */
    public function encode(IdempotencyRecord $record): array
    {
        if ($record->isProcessing()) {
            return [
                'v' => self::VERSION,
                'state' => 'processing',
                'fingerprint' => $record->fingerprint(),
                'created_at' => $record->createdAt(),
                'response' => null,
            ];
        }

        $response = $record->storedResponse();

        if (null === $response) {
            throw new \LogicException('Completed idempotency record must contain a stored response.');
        }

        return [
            'v' => self::VERSION,
            'state' => 'completed',
            'fingerprint' => $record->fingerprint(),
            'created_at' => $record->createdAt(),
            'response' => [
                'status' => $response->statusCode,
                'body' => $response->body,
                'headers' => $response->headers,
            ],
        ];
    }

    public function decode(mixed $data): IdempotencyRecord
    {
        if (!\is_array($data)) {
            throw $this->invalidRecord();
        }

        if (
            5 !== \count($data)
            || !\array_key_exists('v', $data)
            || !\array_key_exists('state', $data)
            || !\array_key_exists('fingerprint', $data)
            || !\array_key_exists('created_at', $data)
            || !\array_key_exists('response', $data)
        ) {
            throw $this->invalidRecord();
        }

        $version = $data['v'];

        if (!\is_int($version)) {
            throw $this->invalidRecord();
        }

        if (self::VERSION !== $version) {
            throw new \UnexpectedValueException('Unsupported idempotency record version.');
        }

        $state = $data['state'];
        $fingerprint = $data['fingerprint'];
        $createdAt = $data['created_at'];
        $response = $data['response'];

        if (!\is_string($state) || !\in_array($state, ['processing', 'completed'], true)) {
            throw $this->invalidRecord();
        }

        if (!\is_string($fingerprint) || 1 !== preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
            throw $this->invalidRecord();
        }

        if (!\is_int($createdAt) || 0 > $createdAt) {
            throw $this->invalidRecord();
        }

        if ('processing' === $state) {
            if (null !== $response) {
                throw $this->invalidRecord();
            }

            return IdempotencyRecord::processing($fingerprint, $createdAt);
        }

        if (null === $response) {
            throw $this->invalidRecord();
        }

        return IdempotencyRecord::completed(
            $fingerprint,
            $this->decodeResponse($response),
            $createdAt,
        );
    }

    private function decodeResponse(mixed $data): StoredResponse
    {
        if (
            !\is_array($data)
            || 3 !== \count($data)
            || !\array_key_exists('status', $data)
            || !\array_key_exists('body', $data)
            || !\array_key_exists('headers', $data)
        ) {
            throw $this->invalidRecord();
        }

        $status = $data['status'];
        $body = $data['body'];
        $headers = $data['headers'];

        if (!\is_int($status) || 100 > $status || 599 < $status) {
            throw $this->invalidRecord();
        }

        if (!\is_string($body) || !\is_array($headers)) {
            throw $this->invalidRecord();
        }

        /** @var array<string, list<string>> $validatedHeaders */
        $validatedHeaders = [];

        foreach ($headers as $name => $values) {
            if (!\is_string($name) || '' === $name || !\is_array($values) || !array_is_list($values)) {
                throw $this->invalidRecord();
            }

            $validatedValues = [];

            foreach ($values as $value) {
                if (!\is_string($value)) {
                    throw $this->invalidRecord();
                }

                $validatedValues[] = $value;
            }

            $validatedHeaders[$name] = $validatedValues;
        }

        return new StoredResponse($status, $body, $validatedHeaders);
    }

    private function invalidRecord(): \UnexpectedValueException
    {
        return new \UnexpectedValueException('Malformed idempotency record.');
    }
}
