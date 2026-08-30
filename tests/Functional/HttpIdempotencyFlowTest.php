<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Functional;

use Alkin\HttpIdempotencyBundle\Tests\Fixtures\EventSubscriber\FreshResponseSubscriber;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Model\TestUser;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service\ExecutionCounter;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\TestKernel;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class HttpIdempotencyFlowTest extends TestCase
{
    private TestKernel $kernel;
    private KernelBrowser $client;

    protected function setUp(): void
    {
        FreshResponseSubscriber::reset();
        $this->kernel = new TestKernel('test', true);
        $this->kernel->boot();
        $this->client = new KernelBrowser($this->kernel);
        $this->client->disableReboot();
        $this->counter()->reset();
        self::assertTrue($this->cachePool()->clear());
    }

    protected function tearDown(): void
    {
        $this->kernel->shutdown();
    }

    public function testUnmarkedControllerIsUnchangedWithoutIdempotencyKey(): void
    {
        $this->client->request('POST', '/plain');

        self::assertSame(201, $this->response()->getStatusCode());
        self::assertSame('plain 1', $this->responseContent());
        self::assertSame(1, $this->counter()->get('plain'));
    }

    public function testSubrequestPathIsNotProtected(): void
    {
        $this->client->request('POST', '/subrequest');

        self::assertSame(201, $this->response()->getStatusCode());
        self::assertSame('subrequest 1', $this->responseContent());
        self::assertSame(1, $this->counter()->get('outer'));
        self::assertSame(1, $this->counter()->get('subrequest-target'));
    }

    public function testMethodMarkedControllerExecutesOnceAndReplayTraversesFreshResponsePhase(): void
    {
        $this->postJson('/orders', 'orders-key', '{"sku":"A"}');
        $first = $this->response();

        self::assertSame(201, $first->getStatusCode());
        self::assertSame('order 1', $this->responseContent());
        self::assertSame('1', $first->headers->get('X-Fresh-Response-Pass'));
        self::assertSame('controller', $first->headers->get('X-Origin'));

        $this->postJson('/orders', 'orders-key', '{"sku":"A"}');
        $replay = $this->response();

        self::assertSame(201, $replay->getStatusCode());
        self::assertSame('order 1', $this->responseContent());
        self::assertSame('2', $replay->headers->get('X-Fresh-Response-Pass'));
        self::assertSame('controller', $replay->headers->get('X-Origin'));
        self::assertSame(1, $this->counter()->get('orders'));
    }

    public function testClassMarkedControllerExecutesOnce(): void
    {
        $this->postJson('/reservations', 'reservation-key', '{"slot":42}');
        self::assertSame(201, $this->response()->getStatusCode());
        self::assertSame('reservation 1', $this->responseContent());

        $this->postJson('/reservations', 'reservation-key', '{"slot":42}');
        self::assertSame(201, $this->response()->getStatusCode());
        self::assertSame('reservation 1', $this->responseContent());
        self::assertSame(1, $this->counter()->get('reservations'));
    }

    public function testSameKeyWithDifferentPayloadReturns422WithoutSecondExecution(): void
    {
        $this->postJson('/orders', 'reuse-key', '{"sku":"A"}');
        self::assertSame(201, $this->response()->getStatusCode());

        $this->postJson('/orders', 'reuse-key', '{"sku":"B"}');

        self::assertSame(422, $this->response()->getStatusCode());
        self::assertSame(1, $this->counter()->get('orders'));
    }

    public function testSameKeyDoesNotCollideAcrossOperations(): void
    {
        $this->postJson('/orders', 'shared-key', '{"value":1}');
        self::assertSame(201, $this->response()->getStatusCode());

        $this->postJson('/reservations', 'shared-key', '{"value":1}');
        self::assertSame(201, $this->response()->getStatusCode());

        self::assertSame(1, $this->counter()->get('orders'));
        self::assertSame(1, $this->counter()->get('reservations'));
    }

    public function testSetCookieIsNotReplayed(): void
    {
        $this->postJson('/cookie', 'cookie-key', '{}');
        self::assertNotSame([], $this->response()->headers->getCookies());

        $this->postJson('/cookie', 'cookie-key', '{}');

        self::assertSame(201, $this->response()->getStatusCode());
        self::assertSame([], $this->response()->headers->getCookies());
        self::assertSame(1, $this->counter()->get('cookie'));
    }

    public function testApplication500IsStoredAndReplayed(): void
    {
        $this->postJson('/application-error', 'app-error-key', '{}');
        self::assertSame(500, $this->response()->getStatusCode());
        self::assertSame('application error 1', $this->responseContent());

        $this->postJson('/application-error', 'app-error-key', '{}');

        self::assertSame(500, $this->response()->getStatusCode());
        self::assertSame('application error 1', $this->responseContent());
        self::assertSame(1, $this->counter()->get('application-error'));
    }

    public function testExceptionConvertedTo500IsStoredAndReplayed(): void
    {
        $this->postJson('/converted-exception', 'converted-key', '{}');
        self::assertSame(500, $this->response()->getStatusCode());
        self::assertSame('converted failure', $this->responseContent());

        $this->postJson('/converted-exception', 'converted-key', '{}');

        self::assertSame(500, $this->response()->getStatusCode());
        self::assertSame('converted failure', $this->responseContent());
        self::assertSame(1, $this->counter()->get('converted-exception'));
    }

    public function testStreamedAndBinaryResponsesFailExplicitly(): void
    {
        $this->postJson('/stream', 'stream-key', '{}');
        self::assertSame(500, $this->response()->getStatusCode());
        self::assertStringContainsString('unsupported-response', $this->responseContent());

        $this->postJson('/file', 'file-key', '{}');
        self::assertSame(500, $this->response()->getStatusCode());
        self::assertStringContainsString('unsupported-response', $this->responseContent());

        self::assertSame(1, $this->counter()->get('stream'));
        self::assertSame(1, $this->counter()->get('file'));
    }

    public function testMarkedSafeMethodsThrowBeforeControllerExecution(): void
    {
        $this->client->catchExceptions(false);

        try {
            foreach ([['GET', '/safe', 'safe'], ['QUERY', '/safe-query', 'safe-query']] as [$method, $path, $counter]) {
                try {
                    $this->client->request($method, $path);
                    self::fail('Expected marked safe request to throw.');
                } catch (\LogicException $exception) {
                    self::assertStringContainsString('safe', strtolower($exception->getMessage()));
                }

                self::assertSame(0, $this->counter()->get($counter));
            }
        } finally {
            $this->client->catchExceptions(true);
        }
    }

    public function testAuthenticatedUsersHaveIndependentIdempotencyScopes(): void
    {
        $storage = $this->tokenStorage();
        $storage->setToken(new UsernamePasswordToken(new TestUser('alice'), 'main', ['ROLE_USER']));
        $this->postJson('/orders', 'user-key', '{"sku":"A"}');
        self::assertSame('order 1', $this->responseContent());

        $storage->setToken(new UsernamePasswordToken(new TestUser('bob'), 'main', ['ROLE_USER']));
        $this->postJson('/orders', 'user-key', '{"sku":"A"}');
        self::assertSame('order 2', $this->responseContent());

        $storage->setToken(new UsernamePasswordToken(new TestUser('alice'), 'main', ['ROLE_USER']));
        $this->postJson('/orders', 'user-key', '{"sku":"A"}');
        self::assertSame('order 1', $this->responseContent());
        self::assertSame(2, $this->counter()->get('orders'));
    }

    private function postJson(string $path, string $key, string $content): void
    {
        $this->client->request(
            'POST',
            $path,
            server: [
                'HTTP_IDEMPOTENCY_KEY' => $key,
                'CONTENT_TYPE' => 'application/json',
            ],
            content: $content,
        );
    }

    private function response(): Response
    {
        $response = $this->client->getResponse();
        self::assertInstanceOf(Response::class, $response);

        return $response;
    }

    private function responseContent(): string
    {
        $content = $this->response()->getContent();
        self::assertNotFalse($content);

        return $content;
    }

    private function counter(): ExecutionCounter
    {
        $counter = $this->client->getContainer()->get(ExecutionCounter::class);
        self::assertInstanceOf(ExecutionCounter::class, $counter);

        return $counter;
    }

    private function cachePool(): CacheItemPoolInterface
    {
        $pool = $this->client->getContainer()->get('cache.app');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);

        return $pool;
    }

    private function tokenStorage(): TokenStorageInterface
    {
        $storage = $this->client->getContainer()->get(TokenStorageInterface::class);
        self::assertInstanceOf(TokenStorageInterface::class, $storage);

        return $storage;
    }
}
