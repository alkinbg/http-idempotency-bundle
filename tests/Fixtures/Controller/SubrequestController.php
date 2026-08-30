<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service\ExecutionCounter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final readonly class SubrequestController
{
    public function __construct(
        private ExecutionCounter $counter,
        private HttpKernelInterface $kernel,
    ) {
    }

    public function outer(): Response
    {
        $this->counter->increment('outer');
        $request = Request::create('/subrequest-target', 'POST');

        return $this->kernel->handle($request, HttpKernelInterface::SUB_REQUEST);
    }

    #[Idempotent]
    public function target(): Response
    {
        $execution = $this->counter->increment('subrequest-target');

        return new Response('subrequest '.$execution, 201);
    }
}
