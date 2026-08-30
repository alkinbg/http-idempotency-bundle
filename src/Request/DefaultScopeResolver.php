<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Request;

use Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class DefaultScopeResolver implements ScopeResolverInterface
{
    public function __construct(private ?TokenStorageInterface $tokenStorage = null)
    {
    }

    public function resolve(Request $request): string
    {
        $user = $this->tokenStorage?->getToken()?->getUser();

        if (!$user instanceof UserInterface) {
            return 'anonymous';
        }

        return 'user:'.$user::class.':'.$user->getUserIdentifier();
    }
}
