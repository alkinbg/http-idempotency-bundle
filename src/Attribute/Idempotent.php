<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Attribute;

#[\Attribute(\Attribute::TARGET_CLASS | \Attribute::TARGET_METHOD)]
final readonly class Idempotent
{
}
