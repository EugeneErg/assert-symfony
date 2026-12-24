<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use Doctrine\Persistence\ManagerRegistry;
use EugeneErg\Assert\Assert;
use EugeneErg\AssertSymfony\Database\Entities;
use EugeneErg\AssertSymfony\Profiler\Checks;
use EugeneErg\AssertSymfony\Profiler\ProfilerPass;
use EugeneErg\AssertSymfony\Http\ProblemListener;
use EugeneErg\AssertSymfony\Http\ReplyListener;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\RequestValueResolver;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertOpenApi\Http\DocumentBuilder;
use EugeneErg\AssertSymfony\OpenApi\AccessRules;
use EugeneErg\AssertSymfony\OpenApi\DocumentCommand;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use EugeneErg\AssertSymfony\OpenApi\RouteDescriber;
use Override;
use RuntimeException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Classes of #[FromRequest] as arguments of controllers, a Reply as their response, the requests they refuse as
 * Problems (application/problem+json). Its services can be
 * replaced: a RequestReader with decoders of your own, a ResponseWriter with another encoder.
 *
 *     // config/bundles.php
 *     EugeneErg\AssertSymfony\AssertBundle::class => ['all' => true],
 *
 * Where the profiler of Symfony is on, its panel "Assert" shows the checks of the request.
 *
 * With eugene-erg/assert-open-api and symfony/console, the command assert:openapi writes the document of OpenAPI
 * of the routes, as config/packages/assert.yaml says:
 *
 *     assert:
 *         openapi:
 *             path: '%kernel.project_dir%/openapi.json'
 *             title: Shop
 *             version: 1.0.0
 *             openapi: '3.1'
 *             security_schemes: { bearer: { type: bearer, format: JWT } }
 *             firewalls: { '^/api': bearer }
 *             servers: [{ url: 'https://api.example.com', description: Production }]
 *             base: '%kernel.project_dir%/legacy.json'   # an older document the routes are laid into
 *             examples: false                    # an example of each pattern of a string: it is a promise
 */
final class AssertBundle extends AbstractBundle
{
    /** who tells the profiler of the checks, while the kernel runs with one */
    private ?Checks $checks = null;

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
            // a Reply the controller does not declare is refused in debug: in dev and in the tests
            ->setArguments([new Reference(ResponseWriter::class), '%kernel.debug%'])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::CONTROLLER_ARGUMENTS, 'method' => 'remember'])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::VIEW])
        ;
        $container->register(ProblemListener::class, ProblemListener::class)
            ->setArguments([new Reference(ResponseWriter::class)])
            ->addTag('kernel.event_listener', ['event' => KernelEvents::EXCEPTION])
        ;
        // before the pass of FrameworkBundle, which takes the collectors there are
        $container->addCompilerPass(new ProfilerPass(), priority: 10);
    }

    /**
     * #[Exists] and #[Unique] find the managers of Doctrine here: an attribute is given no service. And the checks are
     * told to the profiler, where there is one.
     */
    #[Override]
    public function boot(): void
    {
        Entities::from(function (): ?ManagerRegistry {
            $managers = $this->container?->get('doctrine', ContainerInterface::NULL_ON_INVALID_REFERENCE);

            return $managers instanceof ManagerRegistry ? $managers : null;
        });

        $checks = $this->container?->get(Checks::class, ContainerInterface::NULL_ON_INVALID_REFERENCE);

        if ($checks instanceof Checks) {
            $this->checks = $checks;
            $checks->before = Assert::observe($checks);
        }
    }

    #[Override]
    public function shutdown(): void
    {
        Entities::from(null);

        if ($this->checks !== null) {
            Assert::observe($this->checks->before);
            $this->checks = null;
        }
    }

    /**
     * @throws RuntimeException a tree the builder refuses, never this one
     */
    #[Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
            ->arrayNode('openapi')
            ->addDefaultsIfNotSet()
            ->children()
            ->scalarNode('path')->defaultValue('%kernel.project_dir%/openapi.json')->end()
            ->scalarNode('title')->defaultValue('API')->end()
            ->scalarNode('version')->defaultValue('1.0.0')->end()
            ->scalarNode('openapi')->defaultValue('3.1')->end()
            ->scalarNode('base')->defaultNull()->end()
            ->booleanNode('examples')->defaultFalse()->end()
            ->arrayNode('security_schemes')->useAttributeAsKey('name')->variablePrototype()->end()->end()
            ->arrayNode('firewalls')->useAttributeAsKey('pattern')->scalarPrototype()->end()->end()
            ->arrayNode('servers')
            ->arrayPrototype()
            ->beforeNormalization()->ifString()->then(static fn(string $url): array => ['url' => $url])->end()
            ->children()
            ->scalarNode('url')->isRequired()->cannotBeEmpty()->end()
            ->scalarNode('description')->defaultNull()->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
            ->end()
        ;
    }

    /**
     * @param array<array-key, mixed> $config
     */
    #[Override]
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        // the command needs the bridge and the console, which an application may have or not
        if (!class_exists(DocumentBuilder::class) || !class_exists(Command::class)) {
            return;
        }

        /** @var array{openapi: array{path: string, title: string, version: string, openapi: string, base: null|string, examples: bool, security_schemes: array<string, array<string, mixed>>, firewalls: array<string, string>, servers: list<array{url: string, description: null|string}>}} $config as configure() makes it */
        $openapi = $config['openapi'];
        $builder->register(RouteDescriber::class, RouteDescriber::class)
            ->setArguments([
                $openapi['firewalls'],
                new Reference(RequestReader::class),
                new Reference(ResponseWriter::class),
                new Definition(AccessRules::class, [
                    new Reference('security.access_map', ContainerInterface::NULL_ON_INVALID_REFERENCE),
                    array_values(array_filter(array_map(static fn(array $server): mixed => parse_url($server['url'], PHP_URL_HOST), $openapi['servers']), is_string(...))),
                ]),
            ])
        ;
        $builder->register(DocumentCommand::class, DocumentCommand::class)
            ->setArguments([
                new Reference('router'),
                new Reference(RouteDescriber::class),
                $openapi['path'],
                $openapi['title'],
                $openapi['version'],
                $openapi['openapi'],
                $openapi['security_schemes'],
                $openapi['servers'],
                $openapi['base'],
                $openapi['examples'],
            ])
            ->addTag('console.command')
        ;
    }
}
