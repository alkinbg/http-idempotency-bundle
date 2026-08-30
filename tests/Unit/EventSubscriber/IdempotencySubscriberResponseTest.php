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
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyIdentity;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class IdempotencySubscriberResponseTest extends TestCase
{
    private const CONTEXT_ATTRIBUTE = '_alkin_http_idempotency_context';
    private const FINGERPRINT = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function testResponseWithoutExecutionContextIsUntouched(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('plain', 201);
        $event = $this->responseEvent(new Request(), $response);

        $subscriber->onKernelResponse($event);

        self::assertSame($response, $event->getResponse());
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertSame(0, $lock->isAcquiredCalls);
        self::assertSame(0, $lock->releaseCalls);
    }

    public function testSubrequestResponseIsUntouched(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('subrequest', 201);
        $event = $this->responseEvent($request, $response, HttpKernelInterface::SUB_REQUEST);

        $subscriber->onKernelResponse($event);

        self::assertSame($response, $event->getResponse());
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertSame(0, $lock->releaseCalls);
        self::assertFalse($this->context($request)->finalized);
    }

    public function testOrdinary201IsPersistedBeforeLockRelease(): void
    {
        $calls = [];
        $store = new InMemoryIdempotencyStore();
        $store->onCall = static function (string $call) use (&$calls): void {
            $calls[] = $call;
        };
        $lock = new FakeLock();
        $lock->acquired = true;
        $lock->onCall = static function (string $call) use (&$calls): void {
            $calls[] = $call;
        };
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('created', 201, ['Content-Type' => 'application/json', 'Location' => '/orders/42']);
        $event = $this->responseEvent($request, $response);

        $subscriber->onKernelResponse($event);

        self::assertSame($response, $event->getResponse());
        self::assertSame(1, $store->saveCompletedCalls);
        self::assertSame(86400, $store->lastCompletedTtl);
        self::assertSame($this->identity()->value(), $store->lastCompletedIdentity?->value());

        $record = $store->lastCompletedRecord;
        self::assertInstanceOf(IdempotencyRecord::class, $record);
        self::assertTrue($record->isCompleted());
        self::assertSame(self::FINGERPRINT, $record->fingerprint());
        $storedResponse = $record->storedResponse();
        self::assertNotNull($storedResponse);
        self::assertSame(201, $storedResponse->statusCode);
        self::assertSame('created', $storedResponse->body);
        self::assertSame([
            'lock.isAcquired',
            'lock.isExpired',
            'store.saveCompleted',
            'lock.release',
        ], $calls);
        self::assertTrue($this->context($request)->finalized);
        self::assertFalse($lock->acquired);
    }

    public function testApplication500IsPersistedAsCompleted(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('application failure', 500);
        $event = $this->responseEvent($request, $response);

        $subscriber->onKernelResponse($event);

        self::assertSame($response, $event->getResponse());
        self::assertSame(1, $store->saveCompletedCalls);
        $record = $store->lastCompletedRecord;
        self::assertInstanceOf(IdempotencyRecord::class, $record);
        $storedResponse = $record->storedResponse();
        self::assertNotNull($storedResponse);
        self::assertSame(500, $storedResponse->statusCode);
        self::assertSame('application failure', $storedResponse->body);
        self::assertTrue($this->context($request)->finalized);
        self::assertSame(1, $lock->releaseCalls);
    }

    public function testStreamedResponseFailsExplicitlyAndLeavesProcessingMarker(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->seed($this->identity(), IdempotencyRecord::processing(self::FINGERPRINT, 1788038400));
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->responseEvent($request, new StreamedResponse(static function (): void {}));

        $subscriber->onKernelResponse($event);

        self::assertSame(500, $event->getResponse()->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:unsupported-response', $this->problemType($event->getResponse()));
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertTrue($store->records[$this->identity()->value()]->isProcessing());
        self::assertSame(1, $lock->releaseCalls);
        self::assertTrue($this->context($request)->finalized);
    }

    public function testBinaryFileResponseFailsExplicitlyAndLeavesProcessingMarker(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->seed($this->identity(), IdempotencyRecord::processing(self::FINGERPRINT, 1788038400));
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->responseEvent($request, new BinaryFileResponse(__FILE__));

        $subscriber->onKernelResponse($event);

        self::assertSame(500, $event->getResponse()->getStatusCode());
        self::assertSame('urn:alkinbg:http-idempotency:unsupported-response', $this->problemType($event->getResponse()));
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertTrue($store->records[$this->identity()->value()]->isProcessing());
        self::assertSame(1, $lock->releaseCalls);
        self::assertTrue($this->context($request)->finalized);
    }

    public function testLostLockFailsClosedWithoutSavingCompleted(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = false;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->responseEvent($request, new Response('created', 201));

        $subscriber->onKernelResponse($event);

        self::assertSame(503, $event->getResponse()->getStatusCode());
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertTrue($this->context($request)->finalized);
        self::assertSame(0, $lock->releaseCalls);
    }

    public function testExpiredLockFailsClosedWithoutSavingCompleted(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = true;
        $lock->expired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->responseEvent($request, new Response('created', 201));

        $subscriber->onKernelResponse($event);

        self::assertSame(503, $event->getResponse()->getStatusCode());
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertTrue($this->context($request)->finalized);
        self::assertSame(0, $lock->releaseCalls);
    }

    public function testSaveCompletedFailureReturns503AndLeavesProcessingMarker(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->seed($this->identity(), IdempotencyRecord::processing(self::FINGERPRINT, 1788038400));
        $store->saveCompletedException = new \RuntimeException('Redis details should not leak');
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->responseEvent($request, new Response('created', 201));

        $subscriber->onKernelResponse($event);

        self::assertSame(503, $event->getResponse()->getStatusCode());
        self::assertStringNotContainsString('Redis details should not leak', $this->responseContent($event->getResponse()));
        self::assertSame(1, $store->saveCompletedCalls);
        self::assertTrue($store->records[$this->identity()->value()]->isProcessing());
        self::assertSame(1, $lock->releaseCalls);
        self::assertTrue($this->context($request)->finalized);
    }

    public function testReleaseFailureAfterDurableCompletionKeepsSuccessfulResponse(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = true;
        $lock->releaseException = new \RuntimeException('release failed');
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('created', 201);
        $event = $this->responseEvent($request, $response);

        $subscriber->onKernelResponse($event);

        self::assertSame($response, $event->getResponse());
        self::assertSame(1, $store->saveCompletedCalls);
        self::assertTrue($store->records[$this->identity()->value()]->isCompleted());
        self::assertSame(1, $lock->releaseCalls);
        self::assertTrue($this->context($request)->finalized);
    }

    public function testFinishRequestReleasesUnfinishedContextWithoutDeletingProcessing(): void
    {
        $store = new InMemoryIdempotencyStore();
        $store->seed($this->identity(), IdempotencyRecord::processing(self::FINGERPRINT, 1788038400));
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $subscriber = $this->subscriber($store, $lock);
        $event = $this->finishEvent($request);

        $subscriber->onKernelFinishRequest($event);

        self::assertSame(1, $lock->releaseCalls);
        self::assertTrue($store->records[$this->identity()->value()]->isProcessing());
        self::assertSame(0, $store->saveCompletedCalls);
        self::assertTrue($this->context($request)->finalized);
    }

    public function testFinalizedContextDoesNotSaveOrReleaseTwice(): void
    {
        $store = new InMemoryIdempotencyStore();
        $lock = new FakeLock();
        $lock->acquired = true;
        $request = $this->requestWithContext($lock);
        $context = $this->context($request);
        $context->finalized = true;
        $subscriber = $this->subscriber($store, $lock);
        $response = new Response('created', 201);

        $subscriber->onKernelResponse($this->responseEvent($request, $response));
        $subscriber->onKernelFinishRequest($this->finishEvent($request));

        self::assertSame(0, $store->saveCompletedCalls);
        self::assertSame(0, $lock->releaseCalls);
        self::assertSame(0, $lock->isAcquiredCalls);
    }

    private function subscriber(InMemoryIdempotencyStore $store, FakeLock $lock): IdempotencySubscriber
    {
        $scopeResolver = $this->createStub(ScopeResolverInterface::class);
        $scopeResolver->method('resolve')->willReturn('scope:test');
        $fingerprint = $this->createStub(RequestFingerprintInterface::class);
        $fingerprint->method('fingerprint')->willReturn(self::FINGERPRINT);

        return new IdempotencySubscriber(
            store: $store,
            scopeResolver: $scopeResolver,
            fingerprint: $fingerprint,
            responsePolicy: new DefaultResponsePolicy(),
            identityFactory: new IdempotencyIdentityFactory(),
            keyResolver: new IdempotencyKeyResolver('Idempotency-Key', 255),
            operationResolver: new OperationResolver(),
            lockFactory: new FakeLockFactory($lock),
            storedResponses: new StoredResponseFactory(),
            problemResponses: new ProblemResponseFactory(),
            replayTtl: 86400,
            processingTtl: 300,
            lockTtl: 300,
        );
    }

    private function requestWithContext(FakeLock $lock): Request
    {
        $request = Request::create('/orders', 'POST');
        $request->attributes->set(
            self::CONTEXT_ATTRIBUTE,
            new ExecutionContext($this->identity(), self::FINGERPRINT, $lock),
        );

        return $request;
    }

    private function context(Request $request): ExecutionContext
    {
        $context = $request->attributes->get(self::CONTEXT_ATTRIBUTE);
        self::assertInstanceOf(ExecutionContext::class, $context);

        return $context;
    }

    private function identity(): IdempotencyIdentity
    {
        return new IdempotencyIdentity(str_repeat('c', 64));
    }

    private function responseEvent(
        Request $request,
        Response $response,
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
    ): ResponseEvent {
        return new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, $requestType, $response);
    }

    private function finishEvent(
        Request $request,
        int $requestType = HttpKernelInterface::MAIN_REQUEST,
    ): FinishRequestEvent {
        return new FinishRequestEvent($this->createStub(HttpKernelInterface::class), $request, $requestType);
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
