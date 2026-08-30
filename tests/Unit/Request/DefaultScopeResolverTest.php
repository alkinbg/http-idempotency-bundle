<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Request;

use Alkin\HttpIdempotencyBundle\Request\DefaultScopeResolver;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Model\TestUser;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class DefaultScopeResolverTest extends TestCase
{
    public function testAnonymousScopeWithoutTokenStorage(): void
    {
        self::assertSame(
            'anonymous',
            (new DefaultScopeResolver())->resolve(Request::create('/orders', 'POST')),
        );
    }

    public function testAnonymousScopeWithoutToken(): void
    {
        self::assertSame(
            'anonymous',
            (new DefaultScopeResolver(new TokenStorage()))->resolve(Request::create('/orders', 'POST')),
        );
    }

    public function testAuthenticatedUserContributesToScope(): void
    {
        $user = new TestUser('alice@example.test');
        $storage = new TokenStorage();
        $storage->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));

        self::assertSame(
            'user:'.TestUser::class.':alice@example.test',
            (new DefaultScopeResolver($storage))->resolve(Request::create('/orders', 'POST')),
        );
    }
}
