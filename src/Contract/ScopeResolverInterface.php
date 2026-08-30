<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Contract;

use Symfony\Component\HttpFoundation\Request;

interface ScopeResolverInterface
{
    public function resolve(Request $request): string;
}
