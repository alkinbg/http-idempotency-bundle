<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service\ExecutionCounter;
use Symfony\Component\HttpFoundation\Response;

#[Idempotent]
final readonly class ClassMarkedController
{
    public function __construct(private ExecutionCounter $counter)
    {
    }

    public function reservations(): Response
    {
        $execution = $this->counter->increment('reservations');

        return new Response('reservation '.$execution, 201);
    }
}
