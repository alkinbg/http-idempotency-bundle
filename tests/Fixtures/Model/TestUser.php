<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\Model;

use Symfony\Component\Security\Core\User\UserInterface;

final readonly class TestUser implements UserInterface
{
    /** @var non-empty-string */
    private string $identifier;

    /**
     * @param non-empty-string $identifier
     */
    public function __construct(string $identifier)
    {
        $this->identifier = $identifier;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->identifier;
    }
}
