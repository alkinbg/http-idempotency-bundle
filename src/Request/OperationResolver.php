<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Request;

use Symfony\Component\HttpFoundation\Request;

final readonly class OperationResolver
{
    public function resolve(Request $request): string
    {
        $method = $request->getMethod();
        $route = $request->attributes->get('_route');

        if (\is_string($route) && '' !== $route) {
            return $method.' route:'.$route;
        }

        $controller = $request->attributes->get('_controller');

        if (\is_string($controller) && '' !== $controller) {
            return $method.' controller:'.$controller;
        }

        if (
            \is_array($controller)
            && \array_key_exists(0, $controller)
            && \array_key_exists(1, $controller)
            && (\is_object($controller[0]) || \is_string($controller[0]))
            && \is_string($controller[1])
            && '' !== $controller[1]
        ) {
            $class = \is_object($controller[0]) ? $controller[0]::class : ltrim($controller[0], '\\');

            if ('' !== $class) {
                return $method.' controller:'.$class.'::'.$controller[1];
            }
        }

        if (\is_object($controller) && !$controller instanceof \Closure && \is_callable($controller)) {
            return $method.' controller:'.$controller::class.'::__invoke';
        }

        throw new \LogicException('Unable to derive a deterministic idempotency operation; use a named route for the protected controller.');
    }
}
