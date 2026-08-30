<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\EventSubscriber;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Alkin\HttpIdempotencyBundle\Contract\IdempotencyStoreInterface;
use Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface;
use Alkin\HttpIdempotencyBundle\Contract\ResponsePolicyInterface;
use Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface;
use Alkin\HttpIdempotencyBundle\Http\ProblemResponseFactory;
use Alkin\HttpIdempotencyBundle\Internal\ExecutionContext;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyKeyResolver;
use Alkin\HttpIdempotencyBundle\Request\OperationResolver;
use Alkin\HttpIdempotencyBundle\Response\StoredResponseFactory;
use Alkin\HttpIdempotencyBundle\ValueObject\IdempotencyRecord;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Event\FinishRequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;

final readonly class IdempotencySubscriber implements EventSubscriberInterface
{
    private const CONTEXT_ATTRIBUTE = '_alkin_http_idempotency_context';
    private const LOCK_PREFIX = 'http_idempotency.';

    public function __construct(
        private IdempotencyStoreInterface $store,
        private ScopeResolverInterface $scopeResolver,
        private RequestFingerprintInterface $fingerprint,
        private ResponsePolicyInterface $responsePolicy,
        private IdempotencyIdentityFactory $identityFactory,
        private IdempotencyKeyResolver $keyResolver,
        private OperationResolver $operationResolver,
        private LockFactory $lockFactory,
        private StoredResponseFactory $storedResponses,
        private ProblemResponseFactory $problemResponses,
        private int $replayTtl,
        private int $processingTtl,
        private int $lockTtl,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::CONTROLLER => ['onKernelController', -1024],
            KernelEvents::RESPONSE => ['onKernelResponse', 1024],
            KernelEvents::FINISH_REQUEST => ['onKernelFinishRequest', -1024],
        ];
    }

    public function onKernelController(ControllerEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if ([] === $event->getAttributes(Idempotent::class)) {
            return;
        }

        $request = $event->getRequest();

        if ($request->isMethodSafe()) {
            throw new \LogicException('Idempotency protection cannot be applied to a safe HTTP method.');
        }

        try {
            $key = $this->keyResolver->resolve($request);
        } catch (\InvalidArgumentException) {
            $this->replaceController($event, $this->problemResponses->invalidKey());

            return;
        }

        $operation = $this->operationResolver->resolve($request);
        $scope = $this->scopeResolver->resolve($request);
        $fingerprint = $this->fingerprint->fingerprint($request, $operation);

        if (1 !== preg_match('/\A[a-f0-9]{64}\z/', $fingerprint)) {
            throw new \LogicException('RequestFingerprintInterface::fingerprint() must return a lowercase 64-character SHA-256 hexadecimal digest.');
        }

        $identity = $this->identityFactory->create($operation, $scope, $key);

        try {
            $record = $this->store->read($identity);
        } catch (\Throwable) {
            $this->replaceController($event, $this->problemResponses->protectionUnavailable());

            return;
        }

        if (null !== $record && $record->isCompleted()) {
            $this->replaceFromCompletedRecord($event, $record, $fingerprint);

            return;
        }

        try {
            $lock = $this->lockFactory->createLock(
                self::LOCK_PREFIX.$identity->value(),
                $this->lockTtl,
                false,
            );

            if (!$lock->acquire(false)) {
                $this->replaceController($event, $this->problemResponses->requestInProgress());

                return;
            }
        } catch (\Throwable) {
            $this->replaceController($event, $this->problemResponses->protectionUnavailable());

            return;
        }

        try {
            $record = $this->store->read($identity);
        } catch (\Throwable) {
            $this->releaseBestEffort($lock);
            $this->replaceController($event, $this->problemResponses->protectionUnavailable());

            return;
        }

        if (null !== $record) {
            if (!$this->releaseBestEffort($lock)) {
                $this->replaceController($event, $this->problemResponses->protectionUnavailable());

                return;
            }

            if ($record->isCompleted()) {
                $this->replaceFromCompletedRecord($event, $record, $fingerprint);

                return;
            }

            $this->replaceController($event, $this->problemResponses->requestInProgress());

            return;
        }

        try {
            $this->store->saveProcessing($identity, $fingerprint, $this->processingTtl);
        } catch (\Throwable) {
            $this->releaseBestEffort($lock);
            $this->replaceController($event, $this->problemResponses->protectionUnavailable());

            return;
        }

        $request->attributes->set(
            self::CONTEXT_ATTRIBUTE,
            new ExecutionContext($identity, $fingerprint, $lock),
        );
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $context = $event->getRequest()->attributes->get(self::CONTEXT_ATTRIBUTE);

        if (!$context instanceof ExecutionContext || $context->finalized) {
            return;
        }

        try {
            $lockAcquired = $context->lock->isAcquired();
            $lockExpired = $lockAcquired && $context->lock->isExpired();
        } catch (\Throwable) {
            $context->finalized = true;
            $event->setResponse($this->problemResponses->protectionUnavailable());

            return;
        }

        if (!$lockAcquired || $lockExpired) {
            $context->finalized = true;
            $event->setResponse($this->problemResponses->protectionUnavailable());

            return;
        }

        $response = $event->getResponse();

        try {
            if (!$this->responsePolicy->isReplayable($response)) {
                $context->finalized = true;
                $event->setResponse($this->problemResponses->unsupportedResponse());
                $this->releaseKnownAcquiredBestEffort($context->lock);

                return;
            }

            $storedResponse = $this->storedResponses->capture($response);
            $record = IdempotencyRecord::completed($context->fingerprint, $storedResponse, time());
            $this->store->saveCompleted($context->identity, $record, $this->replayTtl);
        } catch (\Throwable) {
            $context->finalized = true;
            $event->setResponse($this->problemResponses->protectionUnavailable());
            $this->releaseKnownAcquiredBestEffort($context->lock);

            return;
        }

        $context->finalized = true;
        $this->releaseKnownAcquiredBestEffort($context->lock);
    }

    public function onKernelFinishRequest(FinishRequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $context = $event->getRequest()->attributes->get(self::CONTEXT_ATTRIBUTE);

        if (!$context instanceof ExecutionContext || $context->finalized) {
            return;
        }

        $context->finalized = true;
        $this->releaseBestEffort($context->lock);
    }

    private function replaceFromCompletedRecord(
        ControllerEvent $event,
        IdempotencyRecord $record,
        string $fingerprint,
    ): void {
        if (!hash_equals($record->fingerprint(), $fingerprint)) {
            $this->replaceController($event, $this->problemResponses->keyReused());

            return;
        }

        $storedResponse = $record->storedResponse();

        if (null === $storedResponse) {
            $this->replaceController($event, $this->problemResponses->protectionUnavailable());

            return;
        }

        $this->replaceController($event, $this->storedResponses->replay($storedResponse));
    }

    private function replaceController(ControllerEvent $event, Response $response): void
    {
        $event->setController(static fn (): Response => $response);
    }

    private function releaseBestEffort(LockInterface $lock): bool
    {
        try {
            if ($lock->isAcquired()) {
                $lock->release();
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function releaseKnownAcquiredBestEffort(LockInterface $lock): void
    {
        try {
            $lock->release();
        } catch (\Throwable) {
        }
    }
}
