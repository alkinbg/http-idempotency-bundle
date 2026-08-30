<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Support;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Symfony\Component\HttpFoundation\Response;

final class MarkedController
{
    private \Closure $controller;

    public function __construct(callable $controller)
    {
        $this->controller = \Closure::fromCallable($controller);
    }

    #[Idempotent]
    public function __invoke(): Response
    {
        $response = ($this->controller)();

        if (!$response instanceof Response) {
            throw new \LogicException('Marked test controller must return a Response.');
        }

        return $response;
    }
}
