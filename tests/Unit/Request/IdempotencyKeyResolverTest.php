<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit\Request;

use Alkin\HttpIdempotencyBundle\Request\IdempotencyKeyResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class IdempotencyKeyResolverTest extends TestCase
{
    public function testValidOpaqueKeyIsReturned(): void
    {
        $request = Request::create('/orders', 'POST');
        $request->headers->set('Idempotency-Key', 'checkout-42-A');

        self::assertSame(
            'checkout-42-A',
            (new IdempotencyKeyResolver('Idempotency-Key', 255))->resolve($request),
        );
    }

    public function testSurroundingWhitespaceIsTrimmed(): void
    {
        $request = Request::create('/orders', 'POST');
        $request->headers->set('Idempotency-Key', '  checkout-42-A  ');

        self::assertSame(
            'checkout-42-A',
            (new IdempotencyKeyResolver('Idempotency-Key', 255))->resolve($request),
        );
    }

    /**
     * @param list<string>|null $values
     */
    #[DataProvider('invalidKeys')]
    public function testInvalidKeysAreRejectedWithoutEchoingRawInput(
        ?array $values,
        int $maxLength,
        string $expectedMessage,
    ): void {
        $request = Request::create('/orders', 'POST');

        if (null !== $values) {
            $request->headers->set('Idempotency-Key', $values);
        }

        $resolver = new IdempotencyKeyResolver('Idempotency-Key', $maxLength);

        try {
            $resolver->resolve($request);
            self::fail('Expected invalid key to be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertSame($expectedMessage, $exception->getMessage());

            foreach ($values ?? [] as $value) {
                if ('' !== trim($value)) {
                    self::assertStringNotContainsString($value, $exception->getMessage());
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: list<string>|null, 1: int, 2: string}>
     */
    public static function invalidKeys(): iterable
    {
        yield 'missing' => [null, 255, 'Exactly one idempotency key header value is required.'];
        yield 'empty' => [['   '], 255, 'Idempotency key must not be empty.'];
        yield 'multiple' => [['first', 'second'], 255, 'Exactly one idempotency key header value is required.'];
        yield 'control character' => [["abc\x01def"], 255, 'Idempotency key must not contain control characters.'];
        yield 'too long' => [['123456'], 5, 'Idempotency key exceeds the configured maximum length.'];
    }
}
