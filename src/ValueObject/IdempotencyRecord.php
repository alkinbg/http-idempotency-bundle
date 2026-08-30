<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\ValueObject;

final readonly class IdempotencyRecord
{
    private const STATE_PROCESSING = 'processing';
    private const STATE_COMPLETED = 'completed';

    private function __construct(
        private string $state,
        private string $fingerprint,
        private ?StoredResponse $storedResponse,
        private int $createdAt,
    ) {
        if (1 !== preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
            throw new \InvalidArgumentException('Idempotency fingerprint must be a lowercase SHA-256 digest.');
        }

        if (0 > $createdAt) {
            throw new \InvalidArgumentException('Idempotency record creation time must not be negative.');
        }
    }

    public static function processing(string $fingerprint, int $createdAt): self
    {
        return new self(self::STATE_PROCESSING, $fingerprint, null, $createdAt);
    }

    public static function completed(string $fingerprint, StoredResponse $response, int $createdAt): self
    {
        return new self(self::STATE_COMPLETED, $fingerprint, $response, $createdAt);
    }

    public function isProcessing(): bool
    {
        return self::STATE_PROCESSING === $this->state;
    }

    public function isCompleted(): bool
    {
        return self::STATE_COMPLETED === $this->state;
    }

    public function fingerprint(): string
    {
        return $this->fingerprint;
    }

    public function storedResponse(): ?StoredResponse
    {
        return $this->storedResponse;
    }

    public function createdAt(): int
    {
        return $this->createdAt;
    }
}
