<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Response;

use Alkin\HttpIdempotencyBundle\Contract\ResponsePolicyInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class DefaultResponsePolicy implements ResponsePolicyInterface
{
    public function isReplayable(Response $response): bool
    {
        return !$response instanceof StreamedResponse && !$response instanceof BinaryFileResponse;
    }
}
