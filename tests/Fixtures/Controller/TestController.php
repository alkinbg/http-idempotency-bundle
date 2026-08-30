<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller;

use Alkin\HttpIdempotencyBundle\Attribute\Idempotent;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service\ExecutionCounter;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class TestController
{
    public function __construct(private ExecutionCounter $counter)
    {
    }

    public function plain(): Response
    {
        $execution = $this->counter->increment('plain');

        return new Response('plain '.$execution, 201);
    }

    #[Idempotent]
    public function orders(): Response
    {
        $execution = $this->counter->increment('orders');

        return new Response('order '.$execution, 201, ['X-Origin' => 'controller']);
    }

    #[Idempotent]
    public function cookie(): Response
    {
        $execution = $this->counter->increment('cookie');
        $response = new Response('cookie '.$execution, 201);
        $response->headers->setCookie(Cookie::create('first-only', (string) $execution));

        return $response;
    }

    #[Idempotent]
    public function applicationError(): Response
    {
        $execution = $this->counter->increment('application-error');

        return new Response('application error '.$execution, 500);
    }

    #[Idempotent]
    public function convertedException(): Response
    {
        $this->counter->increment('converted-exception');

        throw new \RuntimeException('converted-test-exception');
    }

    #[Idempotent]
    public function stream(): StreamedResponse
    {
        $this->counter->increment('stream');

        return new StreamedResponse(static function (): void {
            echo 'stream';
        });
    }

    #[Idempotent]
    public function file(): BinaryFileResponse
    {
        $this->counter->increment('file');

        return new BinaryFileResponse(__FILE__);
    }

    #[Idempotent]
    public function safe(): Response
    {
        $this->counter->increment('safe');

        return new Response('safe');
    }

    #[Idempotent]
    public function safeQuery(): Response
    {
        $this->counter->increment('safe-query');

        return new Response('safe query');
    }
}
