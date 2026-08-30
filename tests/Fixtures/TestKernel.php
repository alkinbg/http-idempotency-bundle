<?php

declare(strict_types=1);

namespace Alkin\HttpIdempotencyBundle\Tests\Fixtures;

use Alkin\HttpIdempotencyBundle\AlkinHttpIdempotencyBundle;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller\ClassMarkedController;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller\SubrequestController;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Controller\TestController;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\EventSubscriber\ConvertedExceptionSubscriber;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\EventSubscriber\FreshResponseSubscriber;
use Alkin\HttpIdempotencyBundle\Tests\Fixtures\Service\ExecutionCounter;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new AlkinHttpIdempotencyBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__, 2);
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/alkin-http-idempotency-bundle/'.$this->environment;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'http-idempotency-functional-test',
            'test' => true,
            'cache' => [
                'app' => 'cache.adapter.filesystem',
            ],
            'lock' => 'in-memory',
        ]);

        $container->extension('http_idempotency', [
            'replay_ttl' => 3600,
            'processing_ttl' => 60,
            'lock_ttl' => 60,
        ]);

        $services = $container->services();
        $services->set(ExecutionCounter::class)->public();

        $services->set(TestController::class)
            ->args([service(ExecutionCounter::class)])
            ->public();
        $services->set(ClassMarkedController::class)
            ->args([service(ExecutionCounter::class)])
            ->public();
        $services->set(SubrequestController::class)
            ->args([
                service(ExecutionCounter::class),
                service('http_kernel'),
            ])
            ->public();

        $services->set(FreshResponseSubscriber::class)
            ->tag('kernel.event_subscriber');
        $services->set(ConvertedExceptionSubscriber::class)
            ->tag('kernel.event_subscriber');

        $services->set(TokenStorage::class)->public();
        $services->alias(TokenStorageInterface::class, TokenStorage::class)->public();
        $services->alias('security.token_storage', TokenStorage::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('plain', '/plain')
            ->controller(TestController::class.'::plain')
            ->methods(['POST']);
        $routes->add('orders', '/orders')
            ->controller(TestController::class.'::orders')
            ->methods(['POST']);
        $routes->add('reservations', '/reservations')
            ->controller(ClassMarkedController::class.'::reservations')
            ->methods(['POST']);
        $routes->add('cookie', '/cookie')
            ->controller(TestController::class.'::cookie')
            ->methods(['POST']);
        $routes->add('application_error', '/application-error')
            ->controller(TestController::class.'::applicationError')
            ->methods(['POST']);
        $routes->add('converted_exception', '/converted-exception')
            ->controller(TestController::class.'::convertedException')
            ->methods(['POST']);
        $routes->add('stream', '/stream')
            ->controller(TestController::class.'::stream')
            ->methods(['POST']);
        $routes->add('file', '/file')
            ->controller(TestController::class.'::file')
            ->methods(['POST']);
        $routes->add('safe', '/safe')
            ->controller(TestController::class.'::safe')
            ->methods(['GET']);
        $routes->add('safe_query', '/safe-query')
            ->controller(TestController::class.'::safeQuery')
            ->methods(['QUERY']);
        $routes->add('subrequest_outer', '/subrequest')
            ->controller(SubrequestController::class.'::outer')
            ->methods(['POST']);
        $routes->add('subrequest_target', '/subrequest-target')
            ->controller(SubrequestController::class.'::target')
            ->methods(['POST']);
    }
}
