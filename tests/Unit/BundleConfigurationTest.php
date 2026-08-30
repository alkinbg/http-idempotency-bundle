<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Unit;

use Alkin\HttpIdempotencyBundle\AlkinHttpIdempotencyBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class BundleConfigurationTest extends TestCase
{
    public function testDefaultConfigurationIsLoaded(): void
    {
        $container = $this->loadContainer();

        self::assertSame('Idempotency-Key', $container->getParameter('http_idempotency.header'));
        self::assertSame(86400, $container->getParameter('http_idempotency.replay_ttl'));
        self::assertSame(300, $container->getParameter('http_idempotency.processing_ttl'));
        self::assertSame(300, $container->getParameter('http_idempotency.lock_ttl'));
        self::assertSame(255, $container->getParameter('http_idempotency.max_key_length'));
        self::assertSame('cache.app', (string) $container->getAlias('http_idempotency.cache_pool'));
        self::assertSame('lock.factory', (string) $container->getAlias('http_idempotency.lock_factory'));
    }

    public function testCustomConfigurationIsPreserved(): void
    {
        $container = $this->loadContainer([
            'header' => 'X-Idempotency-Key',
            'replay_ttl' => 7200,
            'processing_ttl' => 120,
            'lock_ttl' => 180,
            'max_key_length' => 128,
            'cache_pool' => 'app.idempotency_cache',
            'lock_factory' => 'app.idempotency_lock_factory',
        ]);

        self::assertSame('X-Idempotency-Key', $container->getParameter('http_idempotency.header'));
        self::assertSame(7200, $container->getParameter('http_idempotency.replay_ttl'));
        self::assertSame(120, $container->getParameter('http_idempotency.processing_ttl'));
        self::assertSame(180, $container->getParameter('http_idempotency.lock_ttl'));
        self::assertSame(128, $container->getParameter('http_idempotency.max_key_length'));
        self::assertSame('app.idempotency_cache', (string) $container->getAlias('http_idempotency.cache_pool'));
        self::assertSame('app.idempotency_lock_factory', (string) $container->getAlias('http_idempotency.lock_factory'));
    }

    /**
     * @param array<string, mixed> $config
     */
    private function loadContainer(array $config = []): ContainerBuilder
    {
        $bundle = new AlkinHttpIdempotencyBundle();
        $extension = $bundle->getContainerExtension();

        self::assertNotNull($extension);
        self::assertSame('http_idempotency', $extension->getAlias());

        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir().'/alkin-http-idempotency-bundle/build');
        $extension->load([$config], $container);

        return $container;
    }
}
