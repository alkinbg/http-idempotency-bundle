<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\EventSubscriber;

use Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface;
use Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface;
use Alkin\HttpIdempotencyBundle\EventSubscriber\IdempotencySubscriber;
use Alkin\HttpIdempotencyBundle\Http\ProblemResponseFactory;
use Alkin\HttpIdempotencyBundle\Internal\ExecutionContext;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyKeyResolver;
use Alkin\HttpIdempotencyBundle\Request\OperationResolver;
use Alkin\HttpIdempotencyBundle\Response\DefaultResponsePolicy;
use Alkin\HttpIdempotencyBundle\Response\StoredResponseFactory;
use Alkin\HttpIdempotencyBundle\Tests\Support\FakeLock;
use Alkin\HttpIdempotencyBundle\Tests\Support\FakeLockFactory;
use Alkin\HttpIdempotencyBundle\Tests\Support\InMemoryIdempotencyStore;
use Alkin\HttpIdempotencyBundle\Tests\Support\MarkedController;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Alkin\HttpIdempotencyBundle\ValueObject\StoredResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\LockFactory;

final class IdempotencySubscriberTest extends TestCase
{
    private const KEY = 'checkout-key-42';
    private const SCOPE = 'scope:test';
    private const FINGERPRINT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const OTHER_FINGERPRINT = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    public function testSubscribedEventsUseRequiredPriorities(): void
    {
        self::assertSame([
            KernelEvents::CONTROLLER => ['onKernelController', -1024],
            KernelEvents::RESPONSE => ['onKernelResponse', 1024],
            KernelEvents::FINISH_REQUEST => ['onKernelFinishRequest', -1024],
        ], IdempotencySubscriber::getSubscribedEvents());
    }

    public function testUnmarkedControllerPerformsNoBackendWork(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $factory = new FakeLockFactory($lock);
        $subscriber = $this->subscriber($store, $factory);
        $controller = static fn (): Response => new Response('original');
        $event = $this->controllerEvent($this->request(), $controller, marked: false);

        $subscriber->onKernelController($event);

        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
        self::assertSame(0, $lock->acquireCalls);
        self::assertSame($controller, $event->getController());
    }

    public function testSubrequestIsIgnored(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $factory = new FakeLockFactory($lock);
        $subscriber = $this->subscriber($store, $factory);
        $controller = static fn (): Response => new Response('original');
        $event = $this->controllerEvent($this->request(), $controller, HttpKernelInterface::SUB_REQUEST);
        $protectedController = $event->getController();

        $subscriber->onKernelController($event);

        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
        self::assertSame($protectedController, $event->getController());
    }

    #[DataProvider('safeMethods')]
    public function testMarkedSafeRequestThrowsBeforeBackendAccess(string $method): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $factory = new FakeLockFactory($lock);
        $subscriber = $this->subscriber($store, $factory);
        $event = $this->controllerEvent($this->request($method), static fn (): Response => new Response());

        try {
            $subscriber->onKernelController($event);
            self::fail('Expected safe marked request to be rejected.');
        } catch (\LogicException $exception) {
            self::assertStringContainsString('safe', strtolower($exception->getMessage()));
        }

        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    /** @return iterable<string, array{0: string}> */
    public static function safeMethods(): iterable
    {
        yield 'GET' => ['GET'];
        yield 'QUERY' => ['QUERY'];
    }

    public function testMissingKeyReturns400WithoutBackendAccess(): void
    {
        $store = new InMemoryIdempotencyStore();
        $factory = new FakeLockFactory(new FakeLock());
        $subscriber = $this->subscriber($store, $factory);
        $request = $this->request();
        $request->headers->remove('Idempotency-Key');
        $executions = 0;
        $event = $this->controllerEvent($request, static function () use (&$executions): Response {
            ++$executions;

            return new Response('original');
        });

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:invalid-key', $this->problemType($response));
        self::assertSame(0, $executions);
        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    public function testInvalidKeyReturns400WithoutBackendAccess(): void
    {
        $store = new InMemoryIdempotencyStore();
        $factory = new FakeLockFactory(new FakeLock());
        $subscriber = $this->subscriber($store, $factory, maxKeyLength: 5);
        $request = $this->request();
        $request->headers->set('Idempotency-Key', 'too-long');
        $event = $this->controllerEvent($request, static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame(0, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    public function testExistingCompletedRecordWithSameFingerprintIsReplayed(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = $this->request();
        $store->seed($this->identity($request), $this->completedRecord(self::FINGERPRINT));
        $factory = new FakeLockFactory(new FakeLock());
        $subscriber = $this->subscriber($store, $factory);
        $executions = 0;
        $event = $this->controllerEvent($request, static function () use (&$executions): Response {
            ++$executions;

            return new Response('original');
        });

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('created', $this->responseContent($response));
        self::assertSame('/orders/42', $response->headers->get('Location'));
        self::assertSame(0, $executions);
        self::assertSame(1, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    public function testExistingCompletedRecordWithDifferentFingerprintReturns422(): void
    {
        $store = new InMemoryIdempotencyStore();
        $request = $this->request();
        $store->seed($this->identity($request), $this->completedRecord(self::OTHER_FINGERPRINT));
        $factory = new FakeLockFactory(new FakeLock());
        $subscriber = $this->subscriber($store, $factory);
        $event = $this->controllerEvent($request, static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:key-reused', $this->problemType($response));
        self::assertSame(1, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    public function testLockConflictReturns409WithoutSecondRead(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquireResult = false;
        $factory = new FakeLockFactory($lock);
        $subscriber = $this->subscriber($store, $factory);
        $event = $this->controllerEvent($this->request(), static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:request-in-progress', $this->problemType($response));
        self::assertSame(1, $store->readCalls);
        self::assertSame(1, $factory->createCalls);
        self::assertSame(300.0, $factory->lastTtl);
        self::assertFalse($factory->lastAutoRelease);
        self::assertSame(1, $lock->acquireCalls);
        self::assertSame([false], $lock->blockingCalls);
        self::assertSame(0, $lock->releaseCalls);
    }

    public function testLockResourceUsesOnlyHashedIdentity(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquireResult = false;
        $factory = new FakeLockFactory($lock);
        $subscriber = $this->subscriber($store, $factory);
        $request = $this->request();
        $event = $this->controllerEvent($request, static fn (): Response => new Response());

        $subscriber->onKernelController($event);

        self::assertSame('http_idempotency.'.$this->identity($request)->value(), $factory->lastResource);
        self::assertStringNotContainsString(self::KEY, $factory->lastResource ?? '');
        self::assertStringNotContainsString(self::SCOPE, $factory->lastResource ?? '');
    }

    public function testSecondReadCompletedAfterLockAcquisitionReplaysAndReleases(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->queueReads(null, $this->completedRecord(self::FINGERPRINT));
        $lock = new FakeLock();
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $event = $this->controllerEvent($this->request(), static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(2, $store->readCalls, 'The record must be read again after lock acquisition.');
        self::assertSame(1, $lock->releaseCalls);
        self::assertFalse($lock->acquired);
        self::assertSame(0, $store->saveProcessingCalls);
    }

    public function testSecondReadProcessingAfterLockAcquisitionReturns409AndReleases(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->queueReads(null, IdempotencyRecord::processing(self::FINGERPRINT, 1788038400));
        $lock = new FakeLock();
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $event = $this->controllerEvent($this->request(), static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(2, $store->readCalls);
        self::assertSame(1, $lock->releaseCalls);
        self::assertSame(0, $store->saveProcessingCalls);
    }

    public function testTwoMissingReadsSaveProcessingAndRetainLockForExecution(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->queueReads(null, null);
        $lock = new FakeLock();
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $request = $this->request();
        $controller = static fn (): Response => new Response('original');
        $event = $this->controllerEvent($request, $controller);
        $protectedController = $event->getController();

        $subscriber->onKernelController($event);

        self::assertSame(2, $store->readCalls, 'The post-lock second read is mandatory.');
        self::assertSame(1, $store->saveProcessingCalls);
        self::assertSame(self::FINGERPRINT, $store->lastProcessingFingerprint);
        self::assertSame(300, $store->lastProcessingTtl);
        self::assertSame($this->identity($request)->value(), $store->lastProcessingIdentity?->value());
        self::assertSame(0, $lock->releaseCalls);
        self::assertTrue($lock->acquired);
        self::assertSame($protectedController, $event->getController());

        $context = $request->attributes->get('_alkin_http_idempotency_context');
        self::assertInstanceOf(ExecutionContext::class, $context);
        self::assertSame($this->identity($request)->value(), $context->identity->value());
        self::assertSame(self::FINGERPRINT, $context->fingerprint);
        self::assertSame($lock, $context->lock);
        self::assertFalse($context->finalized);
    }

    public function testStoreReadExceptionReturnsGeneric503BeforeExecution(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->readException = new \RuntimeException('Redis failed for raw-client-key-SECRET');
        $factory = new FakeLockFactory(new FakeLock());
        $subscriber = $this->subscriber($store, $factory);
        $executions = 0;
        $event = $this->controllerEvent($this->request(), static function () use (&$executions): Response {
            ++$executions;

            return new Response('original');
        });

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(503, $response->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:protection-unavailable', $this->problemType($response));
        self::assertStringNotContainsString('raw-client-key-SECRET', $this->responseContent($response));
        self::assertSame(0, $executions);
        self::assertSame(1, $store->readCalls);
        self::assertSame(0, $factory->createCalls);
    }

    public function testLockAcquireExceptionReturnsGeneric503BeforeExecution(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquireException = new \RuntimeException('Lock backend leaked identifier');
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $executions = 0;
        $event = $this->controllerEvent($this->request(), static function () use (&$executions): Response {
            ++$executions;

            return new Response('original');
        });

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(503, $response->getStatusCode());
        self::assertStringNotContainsString('Lock backend leaked identifier', $this->responseContent($response));
        self::assertSame(0, $executions);
        self::assertSame(1, $lock->acquireCalls);
    }

    public function testSaveProcessingExceptionReturns503AndReleasesLock(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->queueReads(null, null);
        $store->saveProcessingException = new \RuntimeException('Cache backend failed');
        $lock = new FakeLock();
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $event = $this->controllerEvent($this->request(), static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(503, $response->getStatusCode());
        self::assertSame(2, $store->readCalls);
        self::assertSame(1, $store->saveProcessingCalls);
        self::assertSame(1, $lock->releaseCalls);
        self::assertFalse($lock->acquired);
    }

    public function testReleaseFailureBeforeExecutionFailsClosed(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->queueReads(null, $this->completedRecord(self::FINGERPRINT));
        $lock = new FakeLock();
        $lock->releaseException = new \RuntimeException('release details');
        $subscriber = $this->subscriber($store, new FakeLockFactory($lock));
        $event = $this->controllerEvent($this->request(), static fn (): Response => new Response('original'));

        $subscriber->onKernelController($event);
        $response = $this->invokeController($event);

        self::assertSame(503, $response->getStatusCode());
        self::assertStringNotContainsString('release details', $this->responseContent($response));
        self::assertSame(1, $lock->releaseCalls);
    }

    private function subscriber(
        InMemoryIdempotencyStore $store,
        LockFactory $lockFactory,
        int $maxKeyLength = 255,
    ): IdempotencySubscriber {
        $scopeResolver = $this->createStub(ScopeResolverInterface::class);
        $scopeResolver->method('resolve')->willReturn(self::SCOPE);

        $fingerprinter = $this->createStub(RequestFingerprintInterface::class);
        $fingerprinter->method('fingerprint')->willReturn(self::FINGERPRINT);

        return new IdempotencySubscriber(
            store: $store,
            scopeResolver: $scopeResolver,
            fingerprint: $fingerprinter,
            responsePolicy: new DefaultResponsePolicy(),
            identityFactory: new IdempotencyIdentityFactory(),
            keyResolver: new IdempotencyKeyResolver('Idempotency-Key', $maxKeyLength),
            operationResolver: new OperationResolver(),
            lockFactory: $lockFactory,
            storedResponses: new StoredResponseFactory(),
            problemResponses: new ProblemResponseFactory(),
            replayTtl: 86400,
            processingTtl: 300,
            lockTtl: 300,
        );
    }

    private function request(string $method = 'POST'): Request
    {
        $request = Request::create(
            '/orders',
            $method,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: '{"sku":"ABC-42"}',
        );
        $request->attributes->set('_route', 'orders_create');
        $request->headers->set('Idempotency-Key', self::KEY);

        return $request;
    }

    private function controllerEvent(
        Request $request,
        callable $controller,
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
        bool $marked = true,
    ): ControllerEvent {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $eventController = $marked ? new MarkedController($controller) : $controller;

        return new ControllerEvent($kernel, $eventController, $request, $requestType);
    }

    private function invokeController(ControllerEvent $event): Response
    {
        $result = ($event->getController())();
        self::assertInstanceOf(Response::class, $result);

        return $result;
    }

    private function identity(Request $request): IdempotencyIdentity
    {
        return (new IdempotencyIdentityFactory())->create(
            (new OperationResolver())->resolve($request),
            self::SCOPE,
            self::KEY,
        );
    }

    private function completedRecord(string $fingerprint): IdempotencyRecord
    {
        return IdempotencyRecord::completed(
            $fingerprint,
            new StoredResponse(
                201,
                'created',
                [
                    'Content-Type' => ['application/json'],
                    'Location' => ['/orders/42'],
                ],
            ),
            1788038400,
        );
    }

    private function problemType(Response $response): string
    {
        $payload = json_decode($this->responseContent($response), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertArrayHasKey('type', $payload);
        self::assertIsString($payload['type']);

        return $payload['type'];
    }

    private function responseContent(Response $response): string
    {
        $content = $response->getContent();

        if (false === $content) {
            self::fail('Expected a string response body.');
        }

        return $content;
    }
}
