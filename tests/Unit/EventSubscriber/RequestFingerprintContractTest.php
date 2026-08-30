<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\EventSubscriber;

use Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface;
use Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface;
use Alkin\HttpIdempotencyBundle\EventSubscriber\IdempotencySubscriber;
use Alkin\HttpIdempotencyBundle\Http\ProblemResponseFactory;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyKeyResolver;
use Alkin\HttpIdempotencyBundle\Request\OperationResolver;
use Alkin\HttpIdempotencyBundle\Response\DefaultResponsePolicy;
use Alkin\HttpIdempotencyBundle\Response\StoredResponseFactory;
use Alkin\HttpIdempotencyBundle\Tests\Support\FakeLock;
use Alkin\HttpIdempotencyBundle\Tests\Support\FakeLockFactory;
use Alkin\HttpIdempotencyBundle\Tests\Support\InMemoryIdempotencyStore;
use Alkin\HttpIdempotencyBundle\Tests\Support\MarkedController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class RequestFingerprintContractTest extends TestCase
{
    public function testInvalidCustomFingerprintIsRejectedBeforeBackendAccess(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lockFactory = new FakeLockFactory(new FakeLock());

        $scopeResolver = $this->createStub(ScopeResolverInterface::class);
        $scopeResolver->method('resolve')->willReturn('scope:test');

        $fingerprint = $this->createStub(RequestFingerprintInterface::class);
        $fingerprint->method('fingerprint')->willReturn('not-a-lowercase-sha256-digest');

        $subscriber = new IdempotencySubscriber(
            store: $store,
            scopeResolver: $scopeResolver,
            fingerprint: $fingerprint,
            responsePolicy: new DefaultResponsePolicy(),
            identityFactory: new IdempotencyIdentityFactory(),
            keyResolver: new IdempotencyKeyResolver('Idempotency-Key', 255),
            operationResolver: new OperationResolver(),
            lockFactory: $lockFactory,
            storedResponses: new StoredResponseFactory(),
            problemResponses: new ProblemResponseFactory(),
            replayTtl: 86400,
            processingTtl: 300,
            lockTtl: 300,
        );

        $request = Request::create(
            '/orders',
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"sku":"ABC-42"}',
        );
        $request->attributes->set('_route', 'orders_create');
        $request->headers->set('Idempotency-Key', 'checkout-key-42');

        $kernel = $this->createStub(HttpKernelInterface::class);
        $event = new ControllerEvent(
            $kernel,
            new MarkedController(static fn (): Response => new Response('created', 201)),
            $request,
            HttpKernelInterface::MAIN_REQUEST,
        );

        try {
            $subscriber->onKernelController($event);
            self::fail('Expected an invalid custom request fingerprint to be rejected as a configuration error.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('SHA-256', $exception->getMessage());
        }

        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $lockFactory->createCalls);
    }
}
