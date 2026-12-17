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
use EugeneErg\AssertSymfony\Tests\Fixtures\AdminController;
use InvalidArgumentException;
use Override;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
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
final class DocumentCommandTest extends TestCase
{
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
            [new Reference('router'), new Reference(RouteDescriber::class), '%kernel.project_dir%/openapi.json', 'API', '1.0.0', '3.1', [], []],
            $container->getDefinition(DocumentCommand::class)->getArguments(),
        );
        self::assertSame(['console.command' => [[]]], $container->getDefinition(DocumentCommand::class)->getTags());
        self::assertEquals([[], new Reference(RequestReader::class), new Reference(ResponseWriter::class)], $container->getDefinition(RouteDescriber::class)->getArguments());

        $container = self::load([['openapi' => [
            'path' => 'docs/api.yaml',
            'title' => 'Shop',
            'version' => '2.0',
            'openapi' => '3.0',
            'security_schemes' => ['bearer' => ['type' => 'bearer', 'format' => 'JWT']],
            'firewalls' => ['^/api' => 'bearer'],
            'servers' => ['https://api.example.com', ['url' => 'https://staging.example.com', 'description' => 'Staging']],
        ]]]);

        self::assertEquals(
            [new Reference('router'), new Reference(RouteDescriber::class), 'docs/api.yaml', 'Shop', '2.0', '3.0', ['bearer' => ['type' => 'bearer', 'format' => 'JWT']], [['url' => 'https://api.example.com', 'description' => null], ['url' => 'https://staging.example.com', 'description' => 'Staging']]],
            $container->getDefinition(DocumentCommand::class)->getArguments(),
        );
        self::assertSame(['^/api' => 'bearer'], $container->getDefinition(RouteDescriber::class)->getArgument(0));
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
    private static function command(string $path, string $openapi = '3.1', ?array $routes = null, ?array $servers = null): DocumentCommand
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
