<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\App;

use EugeneErg\AssertSymfony\AssertBundle;
use Override;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Bundle\WebProfilerBundle\WebProfilerBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * An application with the profiler, or without it.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function __construct(private readonly bool $profiler)
    {
        parent::__construct($profiler ? 'profiled' : 'plain', $profiler);
    }

    /**
     * @return iterable<BundleInterface>
     */
    #[Override]
    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new TwigBundle(), new AssertBundle(), ...($this->profiler ? [new WebProfilerBundle()] : [])];
    }

    #[Override]
    public function getProjectDir(): string
    {
        return __DIR__;
    }

    #[Override]
    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/assert-symfony-' . getmypid() . '/' . $this->environment;
    }

    #[Override]
    public function getLogDir(): string
    {
        return $this->getCacheDir();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'secret',
            'test' => true,
            'http_method_override' => false,
            'handle_all_throwables' => true,
            'php_errors' => ['log' => false],
            ...($this->profiler ? ['profiler' => ['collect' => true]] : []),
        ]);

        $container->services()->set('logger', NullLogger::class);

        if ($this->profiler) {
            $container->extension('web_profiler', ['toolbar' => true]);
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('save', '/save/{email}')->controller([SaveController::class, 'save']);
        $routes->add('idle', '/idle')->controller([SaveController::class, 'idle']);
        $routes->add('order', '/orders/{id}')->controller([SaveController::class, 'order']);

        if ($this->profiler) {
            $routes->import('@WebProfilerBundle/Resources/config/routing/wdt.php')->prefix('/_wdt');
            $routes->import('@WebProfilerBundle/Resources/config/routing/profiler.php')->prefix('/_profiler');
        }
    }
}
