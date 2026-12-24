<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

use Override;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Adds the panel "Assert" where the profiler is on; elsewhere, in production, nobody watches the checks.
 *
 * @internal
 */
final class ProfilerPass implements CompilerPassInterface
{
    #[Override]
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition('profiler')) {
            return;
        }

        $container->register(Caller::class, Caller::class)
            ->setArguments(['%kernel.project_dir%', ['%kernel.project_dir%/vendor', '%kernel.cache_dir%', '%kernel.build_dir%']])
        ;
        $container->register(Checks::class, Checks::class)
            ->setArguments([new Reference(Caller::class)])
            // the bundle takes it when it boots
            ->setPublic(true)
            ->addTag('kernel.reset', ['method' => 'reset'])
        ;
        $container->register(ChecksCollector::class, ChecksCollector::class)
            ->setArguments([new Reference(Checks::class)])
            ->addTag('data_collector', ['id' => ChecksCollector::NAME, 'template' => '@Assert/profiler.html.twig', 'priority' => 310])
        ;
    }
}
