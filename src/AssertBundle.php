<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use EugeneErg\AssertSymfony\Http\ReplyListener;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\RequestValueResolver;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use Override;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Classes of #[FromRequest] as arguments of controllers, and a Reply as their response. Its services can be
 * replaced: a RequestReader with decoders of your own, a ResponseWriter with another encoder.
 *
 *     // config/bundles.php
 *     EugeneErg\AssertSymfony\AssertBundle::class => ['all' => true],
 */
final class AssertBundle extends Bundle
{
    #[Override]
    public function build(ContainerBuilder $container): void
    {
        $container->register(RequestReader::class, RequestReader::class);
        $container->register(ResponseWriter::class, ResponseWriter::class);
        $container->register(RequestValueResolver::class, RequestValueResolver::class)
            ->setArguments([new Reference(RequestReader::class)])
            // before the resolver of services, which would take the class for one
            ->addTag('controller.argument_value_resolver', ['priority' => 150])
        ;
        $container->register(ReplyListener::class, ReplyListener::class)
            ->setArguments([new Reference(ResponseWriter::class)])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::VIEW])
        ;
    }
}
