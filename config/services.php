<?php

declare(strict_types=1);

use Alkin\HttpIdempotencyBundle\Contract\IdempotencyStoreInterface;
use Alkin\HttpIdempotencyBundle\Contract\RequestFingerprintInterface;
use Alkin\HttpIdempotencyBundle\Contract\ResponsePolicyInterface;
use Alkin\HttpIdempotencyBundle\Contract\ScopeResolverInterface;
use Alkin\HttpIdempotencyBundle\EventSubscriber\IdempotencySubscriber;
use Alkin\HttpIdempotencyBundle\Http\ProblemResponseFactory;
use Alkin\HttpIdempotencyBundle\Request\DefaultScopeResolver;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyIdentityFactory;
use Alkin\HttpIdempotencyBundle\Request\IdempotencyKeyResolver;
use Alkin\HttpIdempotencyBundle\Request\OperationResolver;
use Alkin\HttpIdempotencyBundle\Request\Sha256RequestFingerprint;
use Alkin\HttpIdempotencyBundle\Response\DefaultResponsePolicy;
use Alkin\HttpIdempotencyBundle\Response\StoredResponseFactory;
use Alkin\HttpIdempotencyBundle\Storage\CacheIdempotencyStore;
use Alkin\HttpIdempotencyBundle\Storage\CacheRecordCodec;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();

    $services->set(IdempotencyKeyResolver::class)
        ->args([
            param('http_idempotency.header'),
            param('http_idempotency.max_key_length'),
        ]);

    $services->set(OperationResolver::class);
    $services->set(IdempotencyIdentityFactory::class);
    $services->set(Sha256RequestFingerprint::class);

    $services->set(DefaultScopeResolver::class)
        ->arg('$tokenStorage', service('security.token_storage')->nullOnInvalid());

    $services->set(DefaultResponsePolicy::class);
    $services->set(StoredResponseFactory::class);
    $services->set(ProblemResponseFactory::class);

    $services->set(CacheRecordCodec::class);
    $services->set(CacheIdempotencyStore::class)
        ->args([
            service('http_idempotency.cache_pool'),
            service(CacheRecordCodec::class),
        ]);

    $services->set(IdempotencySubscriber::class)
        ->args([
            service(IdempotencyStoreInterface::class),
            service(ScopeResolverInterface::class),
            service(RequestFingerprintInterface::class),
            service(ResponsePolicyInterface::class),
            service(IdempotencyIdentityFactory::class),
            service(IdempotencyKeyResolver::class),
            service(OperationResolver::class),
            service('http_idempotency.lock_factory'),
            service(StoredResponseFactory::class),
            service(ProblemResponseFactory::class),
            param('http_idempotency.replay_ttl'),
            param('http_idempotency.processing_ttl'),
            param('http_idempotency.lock_ttl'),
        ])
        ->tag('kernel.event_subscriber');

    $services->alias(ScopeResolverInterface::class, DefaultScopeResolver::class);
    $services->alias(RequestFingerprintInterface::class, Sha256RequestFingerprint::class);
    $services->alias(ResponsePolicyInterface::class, DefaultResponsePolicy::class);
    $services->alias(IdempotencyStoreInterface::class, CacheIdempotencyStore::class);
};
