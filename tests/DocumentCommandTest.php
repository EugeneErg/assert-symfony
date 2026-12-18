<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\AssertSymfony\AssertBundle;
use EugeneErg\AssertSymfony\Http\ReplyListener;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertSymfony\OpenApi\Described;
use EugeneErg\AssertSymfony\OpenApi\DocumentCommand;
use EugeneErg\AssertSymfony\OpenApi\RouteDescriber;
use EugeneErg\AssertSymfony\Tests\Fixtures\AccountController;
use EugeneErg\AssertSymfony\Tests\Fixtures\TypedController;
use EugeneErg\AssertSymfony\Tests\Fixtures\AdminController;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\OutputInterface;
use EugeneErg\AssertSymfony\OpenApi\BaseDocument;
use EugeneErg\AssertSymfony\OpenApi\AccessRules;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\OutOfBoundsException;
use Symfony\Component\DependencyInjection\Reference;
use RuntimeException;
use Symfony\Component\Routing\Loader\ClosureLoader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\Router;
use EugeneErg\AssertSymfony\Http\Action;
use EugeneErg\AssertSymfony\OpenApi\YamlDecoder;

/**
 * @internal
 */
#[CoversClass(DocumentCommand::class)]
#[CoversClass(AssertBundle::class)]
#[UsesClass(RouteDescriber::class)]
#[UsesClass(Action::class)]
#[UsesClass(Described::class)]
#[UsesClass(RequestReader::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(ReplyListener::class)]
#[UsesClass(AccessRules::class)]
#[CoversClass(BaseDocument::class)]
#[CoversClass(YamlDecoder::class)]
final class DocumentCommandTest extends TestCase
{
    /** an older document: the route account described anew, with a schema only it needed, a path the routes have not */
    private const string LEGACY = <<<'JSON'
        {
            "openapi": "3.1.0",
            "info": {"title": "Old", "version": "1"},
            "paths": {
                "/api/account": {
                    "get": {"responses": {"200": {"description": "Old", "content": {"application/json": {"schema": {"$ref": "#/components/schemas/OldAccount"}}}}}},
                    "post": {"responses": {"204": {"description": "Made"}}}
                },
                "/legacy": {"get": {"responses": {"204": {"description": "Gone"}}}}
            },
            "info": {"title": "Old twice, which JSON reads and YAML does not", "version": "1"},
            "components": {"schemas": {"OldAccount": {"type": "object"}}}
        }
        JSON;

    private string $directory = '';

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/assert-symfony-' . uniqid();
    }

    #[Override]
    protected function tearDown(): void
    {
        $files = glob($this->directory . '/*');

        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }

        is_dir($this->directory) && rmdir($this->directory);
    }

    /**
     * @throws RuntimeException
     */
    public function testWrittenThenCurrent(): void
    {
        $path = $this->directory . '/openapi.json';
        $tester = new CommandTester(self::command($path));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('openapi.json is written: 2 routes.', self::text($tester));
        self::assertStringContainsString('The document does not say iban of Account.iban: no JSON Schema keyword', self::text($tester));

        /** @var array{openapi: string, info: array<string, string>, servers: list<array<string, string>>, components: array{securitySchemes: array<string, mixed>}} $document what the file holds */
        $document = json_decode((string) file_get_contents($path), true);

        self::assertSame(['3.1.0', ['title' => 'Shop', 'version' => '2.0'], ['bearer' => ['type' => 'http', 'scheme' => 'bearer']]], [$document['openapi'], $document['info'], $document['components']['securitySchemes']]);
        self::assertSame([['url' => 'https://api.example.com'], ['url' => 'https://staging.example.com', 'description' => 'Staging']], $document['servers']);
        self::assertSame(0, $tester->execute(['--check' => true]));
        self::assertStringContainsString('openapi.json is the document of the routes.', self::text($tester));
    }

    /**
     * @throws RuntimeException
     */
    public function testCheckedAndBehind(): void
    {
        $path = $this->directory . '/openapi.json';
        mkdir($this->directory);
        file_put_contents($path, '{}');
        $tester = new CommandTester(self::command($path));

        self::assertSame(1, $tester->execute(['--check' => true]));
        self::assertStringContainsString('openapi.json is not the document of the routes: run bin/console assert:openapi and commit it.', self::text($tester));
        self::assertSame('{}', file_get_contents($path));
    }

    public function testExamplesWhenAsked(): void
    {
        $routes = ['line' => new Route('/api/line', ['_controller' => TypedController::class . '::create'], methods: ['POST'])];
        $path = $this->directory . '/openapi.json';

        self::assertSame(0, (new CommandTester(self::command($path, routes: $routes)))->execute([]));
        self::assertStringNotContainsString('"examples"', (string) file_get_contents($path));
        self::assertSame(0, (new CommandTester(self::command($path, routes: $routes, examples: true)))->execute([]));
        self::assertStringContainsString('"examples": [ "A" ]', (string) preg_replace('{\s+}', ' ', (string) file_get_contents($path)));
    }

    /**
     * @throws RuntimeException
     */
    public function testANoteOfAPattern(): void
    {
        // @phpstan-ignore regularExpression.framework.redos (a pattern of ReDoS is what is tested)
        $route = new Route('/api/account/{id}', ['_controller' => AccountController::class . '::show'], ['id' => '(a+)+b'], methods: ['GET']);
        $tester = new CommandTester(self::command($this->directory . '/openapi.json', routes: ['account' => $route]));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('The requirement of path.id is worth a second look:', self::text($tester));
    }

    /**
     * @throws RuntimeException
     */
    public function testLaidIntoABase(): void
    {
        $path = $this->directory . '/openapi.json';
        $base = $this->base('legacy.json', self::LEGACY);
        $tester = new CommandTester(self::command($path));

        self::assertSame(0, $tester->execute(['--base' => $base]));
        self::assertStringContainsString('The routes replace 2 of the base', self::text($tester));
        self::assertStringContainsString('(-v lists them).', self::text($tester));

        /** @var array{paths: array<string, array<string, mixed>>, components: array{schemas?: array<string, mixed>}} $document what the file holds */
        $document = json_decode((string) file_get_contents($path), true);

        self::assertSame(['/api/account', '/legacy', '/api/roles'], array_keys($document['paths']));
        self::assertSame(['get', 'post'], array_keys($document['paths']['/api/account'] ?? []));
        self::assertArrayNotHasKey('OldAccount', $document['components']['schemas'] ?? []);

        self::assertSame(0, $tester->execute(['--base' => $base, '--check' => true], ['verbosity' => OutputInterface::VERBOSITY_VERBOSE]));
        self::assertStringContainsString('openapi.json is the document of the routes.', self::text($tester));
        self::assertStringContainsString(': GET /api/account', self::text($tester));
        self::assertSame(1, $tester->execute(['--check' => true]));
    }

    /**
     * @throws RuntimeException
     */
    public function testABaseOfTheConfigurationInYaml(): void
    {
        $base = $this->base('legacy.yaml', "openapi: 3.1.0\ninfo: { title: Old, version: '1' }\npaths:\n  /legacy: { get: { responses: { '204': { description: Gone } } } }\n");
        $tester = new CommandTester(self::command($this->directory . '/openapi.yaml', base: $base));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('/legacy:', (string) file_get_contents($this->directory . '/openapi.yaml'));
        self::assertSame(0, $tester->execute(['--base' => '']));
        self::assertStringNotContainsString('/legacy:', (string) file_get_contents($this->directory . '/openapi.yaml'));
    }

    /**
     * @throws RuntimeException
     */
    #[DataProvider('provideABaseRefusedCases')]
    public function testABaseRefused(string $name, string $content, string $error): void
    {
        $path = $this->directory . '/openapi.json';
        $base = $name === '' ? $this->directory . '/none.json' : $this->base($name, $content);
        $tester = new CommandTester(self::command($path));

        self::assertSame(1, $tester->execute(['--base' => $base]));
        self::assertStringContainsString($error, self::text($tester));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function provideABaseRefusedCases(): iterable
    {
        yield 'the document written' => ['openapi.json', self::LEGACY, 'is the document written: give the older document, kept apart'];

        yield 'none' => ['', '', 'Cannot read the base'];

        yield 'not YAML' => ['legacy.yaml', 'a: [b', 'base: Document is not valid YAML'];

        yield 'YAML of no map' => ['legacy.yml', '- a', 'base: Document must be a mapping at the top level, got array.'];

        yield 'not one document with the routes' => ['legacy.json', '{"openapi": "3.0.3", "info": {"title": "Old", "version": "1"}, "paths": {}}', 'base.openapi: '];
    }

    /**
     * @throws RuntimeException
     */
    public function testTheWarningsOfTheMerge(): void
    {
        $base = $this->base('legacy.json', '{"openapi": "3.1.0", "info": {"title": "Old", "version": "1"}, "paths": {"/api/account/{account}": {"parameters": [{"name": "account", "in": "path", "required": true, "schema": {"type": "string"}}], "get": {"responses": {"204": {"description": "Old"}}}, "delete": {"responses": {"204": {"description": "Gone"}}}}}}');
        $tester = new CommandTester(self::command($this->directory . '/openapi.json', routes: ['account' => new Route('/api/account/{id}', ['_controller' => AccountController::class . '::show'], methods: ['GET'])]));

        self::assertSame(0, $tester->execute(['--base' => $base]));
        self::assertStringContainsString('The routes have /api/account/{id} where the base has /api/account/{account}', self::text($tester));
    }

    public function testAnotherFileAndVersion(): void
    {
        $tester = new CommandTester(self::command($this->directory . '/openapi.json', '3.0.3', servers: []));

        self::assertSame(0, $tester->execute(['path' => $this->directory . '/openapi.yaml']));
        self::assertStringStartsWith("openapi: 3.0.3\ninfo:\n  title: Shop\n  version: \"2.0\"\npaths:", (string) file_get_contents($this->directory . '/openapi.yaml'));
        self::assertFileDoesNotExist($this->directory . '/openapi.json');
    }

    /**
     * @throws RuntimeException
     */
    public function testTheWarningsOfTheRoutes(): void
    {
        $tester = new CommandTester(self::command($this->directory . '/openapi.json', routes: ['any' => new Route('/any', ['_controller' => AccountController::class . '::show'])]));
        $tester->execute([]);

        self::assertStringContainsString('The route any answers any method', self::text($tester));
    }

    public function testAVersionOpenApiHasNot(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('2.0 is no version of OpenAPI: "3.0", "3.1" or "3.2".'));

        (new CommandTester(self::command($this->directory . '/openapi.json', '2.0')))->execute([]);
    }

    /**
     * @throws OutOfBoundsException
     */
    public function testTheConfigurationOfTheBundle(): void
    {
        $container = self::load([]);

        self::assertEquals(
            [new Reference('router'), new Reference(RouteDescriber::class), '%kernel.project_dir%/openapi.json', 'API', '1.0.0', '3.1', [], [], null, false],
            $container->getDefinition(DocumentCommand::class)->getArguments(),
        );
        self::assertSame(['console.command' => [[]]], $container->getDefinition(DocumentCommand::class)->getTags());
        self::assertEquals(
            [[], new Reference(RequestReader::class), new Reference(ResponseWriter::class), new Definition(AccessRules::class, [new Reference('security.access_map', ContainerInterface::NULL_ON_INVALID_REFERENCE), []])],
            $container->getDefinition(RouteDescriber::class)->getArguments(),
        );

        $container = self::load([['openapi' => [
            'path' => 'docs/api.yaml',
            'title' => 'Shop',
            'version' => '2.0',
            'openapi' => '3.0',
            'security_schemes' => ['bearer' => ['type' => 'bearer', 'format' => 'JWT']],
            'firewalls' => ['^/api' => 'bearer'],
            'servers' => ['https://api.example.com', '/v1', ['url' => 'https://staging.example.com', 'description' => 'Staging']],
            'base' => 'docs/legacy.json',
            'examples' => true,
        ]]]);

        self::assertEquals(
            [new Reference('router'), new Reference(RouteDescriber::class), 'docs/api.yaml', 'Shop', '2.0', '3.0', ['bearer' => ['type' => 'bearer', 'format' => 'JWT']], [['url' => 'https://api.example.com', 'description' => null], ['url' => '/v1', 'description' => null], ['url' => 'https://staging.example.com', 'description' => 'Staging']], 'docs/legacy.json', true],
            $container->getDefinition(DocumentCommand::class)->getArguments(),
        );
        self::assertSame(['^/api' => 'bearer'], $container->getDefinition(RouteDescriber::class)->getArgument(0));

        /** @var Definition $rules a definition the bundle gives */
        $rules = $container->getDefinition(RouteDescriber::class)->getArgument(3);

        self::assertSame(['api.example.com', 'staging.example.com'], $rules->getArgument(1));
    }

    private function base(string $name, string $content): string
    {
        is_dir($this->directory) || mkdir($this->directory);
        file_put_contents($this->directory . '/' . $name, $content);

        return $this->directory . '/' . $name;
    }

    /**
     * @param list<array<string, mixed>> $configs
     */
    private static function load(array $configs): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new AssertBundle())->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load($configs, $container);

        return $container;
    }

    /**
     * @param null|array<string, Route>                                $routes
     * @param null|list<array{url: string, description?: null|string}> $servers
     */
    private static function command(string $path, string $openapi = '3.1', ?array $routes = null, ?array $servers = null, ?string $base = null, bool $examples = false): DocumentCommand
    {
        $collection = new RouteCollection();

        foreach ($routes ?? [
            'account' => new Route('/api/account', ['_controller' => AccountController::class . '::show'], methods: ['GET']),
            'roles' => new Route('/api/roles', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
        ] as $name => $route) {
            $collection->add($name, $route);
        }

        return new DocumentCommand(
            new Router(new ClosureLoader(), static fn(): RouteCollection => $collection),
            new RouteDescriber(['^/api' => 'bearer']),
            $path,
            'Shop',
            '2.0',
            $openapi,
            ['bearer' => ['type' => 'bearer']],
            $servers ?? [['url' => 'https://api.example.com'], ['url' => 'https://staging.example.com', 'description' => 'Staging']],
            $base,
            // by default, without it: an example is asked for
            ...($examples ? [true] : []),
        );
    }

    /**
     * @throws RuntimeException
     */
    private static function text(CommandTester $tester): string
    {
        return (string) preg_replace('{\s+}', ' ', $tester->getDisplay());
    }
}
