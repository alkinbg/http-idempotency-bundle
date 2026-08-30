<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class ConvertedExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 0]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        if ('converted-test-exception' !== $event->getThrowable()->getMessage()) {
            return;
        }

        $event->setResponse(new Response('converted failure', 500));
    }
}
