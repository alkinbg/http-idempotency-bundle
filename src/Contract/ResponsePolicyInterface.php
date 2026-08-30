<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Contract;

use Symfony\Component\HttpFoundation\Response;

interface ResponsePolicyInterface
{
    public function isReplayable(Response $response): bool;
}
