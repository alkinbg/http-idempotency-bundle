<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Request;

use Alkin\HttpIdempotencyBundle\Request\OperationResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class OperationResolverTest extends TestCase
{
    public function testNamedRouteIsPreferred(): void
    {
        $request = Request::create('/orders', 'POST');
        $request->attributes->set('_route', 'app_orders_create');
        $request->attributes->set('_controller', 'App\\Controller\\OrderController::create');

        self::assertSame(
            'POST route:app_orders_create',
            (new OperationResolver())->resolve($request),
        );
    }

    public function testStringControllerIsUsedAsFallback(): void
    {
        $request = Request::create('/orders', 'POST');
        $request->attributes->set('_controller', 'App\\Controller\\OrderController::create');

        self::assertSame(
            'POST controller:App\\Controller\\OrderController::create',
            (new OperationResolver())->resolve($request),
        );
    }

    public function testArrayControllerIsDeterministic(): void
    {
        $request = Request::create('/orders', 'PATCH');
        $request->attributes->set('_controller', [new OperationTestController(), 'update']);

        self::assertSame(
            'PATCH controller:'.OperationTestController::class.'::update',
            (new OperationResolver())->resolve($request),
        );
    }

    public function testMissingDeterministicOperationThrows(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('named route');

        (new OperationResolver())->resolve(Request::create('/orders', 'POST'));
    }
}

final class OperationTestController
{
    public function update(): void
    {
    }
}
