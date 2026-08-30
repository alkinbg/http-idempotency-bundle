<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle;

use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class AlkinHttpIdempotencyBundle extends AbstractBundle
{
    protected string $extensionAlias = 'http_idempotency';

    public function configure(DefinitionConfigurator $definition): void
    {
        /** @var ArrayNodeDefinition<TreeBuilder<'array'>> $rootNode */
        $rootNode = $definition->rootNode();

        $rootNode
            ->children()
                ->scalarNode('header')
                    ->defaultValue('Idempotency-Key')
                    ->cannotBeEmpty()
                ->end()
                ->integerNode('replay_ttl')
                    ->defaultValue(86400)
                    ->min(1)
                ->end()
                ->integerNode('processing_ttl')
                    ->defaultValue(300)
                    ->min(1)
                ->end()
                ->integerNode('lock_ttl')
                    ->defaultValue(300)
                    ->min(1)
                ->end()
                ->integerNode('max_key_length')
                    ->defaultValue(255)
                    ->min(1)
                ->end()
                ->scalarNode('cache_pool')
                    ->defaultValue('cache.app')
                    ->cannotBeEmpty()
                ->end()
                ->scalarNode('lock_factory')
                    ->defaultValue('lock.factory')
                    ->cannotBeEmpty()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array{
     *     header: string,
     *     replay_ttl: int,
     *     processing_ttl: int,
     *     lock_ttl: int,
     *     max_key_length: int,
     *     cache_pool: string,
     *     lock_factory: string
     * } $config
     */
    public function loadExtension(
        array $config,
        ContainerConfigurator $configurator,
        ContainerBuilder $container,
    ): void {
        $configurator->import(__DIR__.'/../config/services.php');

        $parameters = $configurator->parameters();
        $parameters->set('http_idempotency.header', $config['header']);
        $parameters->set('http_idempotency.replay_ttl', $config['replay_ttl']);
        $parameters->set('http_idempotency.processing_ttl', $config['processing_ttl']);
        $parameters->set('http_idempotency.lock_ttl', $config['lock_ttl']);
        $parameters->set('http_idempotency.max_key_length', $config['max_key_length']);

        $services = $configurator->services();
        $services->alias('http_idempotency.cache_pool', $config['cache_pool']);
        $services->alias('http_idempotency.lock_factory', $config['lock_factory']);
    }
}
