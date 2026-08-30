<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class FreshResponseSubscriber implements EventSubscriberInterface
{
    private static int $passes = 0;

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => ['onKernelResponse', 0]];
    }

    public static function reset(): void
    {
        self::$passes = 0;
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $event->getResponse()->headers->set('X-Fresh-Response-Pass', (string) ++self::$passes);
    }
}
