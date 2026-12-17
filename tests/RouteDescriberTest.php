<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Formats\Text;
use EugeneErg\AssertOpenApi\Http\Access;
use EugeneErg\AssertOpenApi\Http\Requirement;
use EugeneErg\AssertOpenApi\Http\ResponseDescription;
use EugeneErg\AssertOpenApi\Http\RouteDescription;
use EugeneErg\AssertSymfony\Http\Action;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertSymfony\OpenApi\Described;
use EugeneErg\AssertSymfony\OpenApi\RouteDescriber;
use EugeneErg\AssertSymfony\Tests\Fixtures\AdminController;
use EugeneErg\AssertSymfony\Tests\Fixtures\OrderController;
use EugeneErg\AssertSymfony\Tests\Fixtures\ProfileController;
use EugeneErg\AssertSymfony\Tests\Fixtures\ShowOrder;
use EugeneErg\AssertSymfony\Tests\Fixtures\Line;
use EugeneErg\AssertSymfony\Tests\Fixtures\TypedController;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertSymfony\Tests\Fixtures\Upload;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsRequests;
use LogicException;
use Override;
use Symfony\Component\HttpFoundation\Request;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * @internal
 */
#[CoversClass(RouteDescriber::class)]
#[CoversClass(Described::class)]
#[CoversClass(RequestReader::class)]
#[CoversClass(ResponseWriter::class)]
#[CoversClass(Action::class)]
final class RouteDescriberTest extends TestCase
{
    private const array CONSUMES = ['application/json', 'application/x-www-form-urlencoded'];

    public function testARoute(): void
    {
        $described = self::describe(['order_show' => new Route('/orders/{id}', ['_controller' => OrderController::class . '::show'], ['id' => '\d+'], methods: ['GET', 'HEAD'])]);

        self::assertEquals(new Described([new RouteDescription(
            '/orders/{id}',
            ['get'],
            'order_show',
            ShowOrder::class,
            self::CONSUMES,
            ['id' => '\d+'],
            [new ResponseDescription(201, ShowOrder::class, 'application/json'), new ResponseDescription(404)],
            tags: ['Order'],
        )], []), $described);
    }

    public function testOptionalVariablesAtTheEnd(): void
    {
        $described = self::describe(['blog' => new Route('/blog/{page}.{_format}', ['_controller' => ProfileController::class, 'page' => 1, '_format' => 'json'], ['page' => '\d+', '_format' => 'json|xml'], methods: ['GET'])]);

        self::assertSame(
            [['/blog/{page}.{_format}', ['page' => '\d+', '_format' => 'json|xml']], ['/blog/{page}', ['page' => '\d+']], ['/blog', []]],
            array_map(static fn(RouteDescription $route): array => [$route->path, $route->requirements], $described->routes),
        );
        self::assertSame(['blog', 'blog', 'blog'], array_map(static fn(RouteDescription $route): ?string => $route->name, $described->routes));
    }

    public function testAnOptionalVariableOnly(): void
    {
        self::assertSame(['/{page}', '/'], self::paths(new Route('/{page}', ['_controller' => ProfileController::class, 'page' => 1], methods: ['GET'])));
    }

    public function testAVariableWithoutADefaultStops(): void
    {
        self::assertSame(['/{id}/{page}', '/{id}'], self::paths(new Route('/{id}/{page}', ['_controller' => ProfileController::class, 'page' => 1], methods: ['GET'])));
        self::assertSame(['/{id}/{page}', '/{id}'], self::paths(new Route('/{!id}/{page}', ['_controller' => ProfileController::class, 'id' => 1, 'page' => 1], methods: ['GET'])));
    }

    public function testRequirementsOfTheVariablesOfAPath(): void
    {
        $described = self::describe(['r' => new Route('/x/{pid}/{ids}/{id}', ['_controller' => ProfileController::class, 'id' => 1], ['pid' => 'a', 'ids' => 'b', 'id' => 'c'], methods: ['GET'])]);

        self::assertSame([['pid' => 'a', 'ids' => 'b', 'id' => 'c'], ['pid' => 'a', 'ids' => 'b']], array_map(static fn(RouteDescription $route): array => $route->requirements, $described->routes));
    }

    public function testTheMultipartOfAReaderOnlyForFiles(): void
    {
        $reader = new
        /**
         * @implements ReadsRequests<Request>
         */
        class implements ReadsRequests {
            #[Override]
            public function read(object $request, array $path = []): Input
            {
                throw new LogicException('not read');
            }

            #[Override]
            public function consumes(): array
            {
                return ['multipart/form-data', 'application/json'];
            }
        };
        $described = (new RouteDescriber(reader: $reader))->describe(self::collection(['r' => new Route('/r', ['_controller' => ProfileController::class], methods: ['GET'])]));

        self::assertSame(['application/json'], $described->routes[0]->consumes ?? null);
    }

    public function testMethods(): void
    {
        $described = self::describe([
            'any' => new Route('/any', ['_controller' => ProfileController::class]),
            'head' => new Route('/head', ['_controller' => ProfileController::class], methods: ['HEAD']),
            'post' => new Route('/post', ['_controller' => ProfileController::class], methods: ['POST', 'PUT']),
            'head first' => new Route('/head-first', ['_controller' => ProfileController::class], methods: ['HEAD', 'GET']),
            'keyed' => new Route('/keyed', ['_controller' => ProfileController::class], methods: [5 => 'DELETE']),
        ]);

        self::assertSame([['head'], ['post', 'put'], ['get'], ['delete']], array_map(static fn(RouteDescription $route): array => $route->methods, $described->routes));
        self::assertSame(['The route any answers any method: give it the methods it answers to describe it.'], $described->warnings);
    }

    public function testControllers(): void
    {
        $described = self::describe([
            'undeclared first' => new Route('/z', ['_controller' => OrderController::class . '::bare'], methods: ['GET']),
            'invokable' => new Route('/a', ['_controller' => ProfileController::class], methods: ['GET']),
            'pair' => new Route('/b', ['_controller' => [ProfileController::class, 'open']], methods: ['GET']),
            'object' => new Route('/c', ['_controller' => [new ProfileController(), 'open']], methods: ['GET']),
            'closure' => new Route('/d', ['_controller' => #[Responds(status: 204)] static fn(): null => null], methods: ['GET']),
            'undeclared' => new Route('/e', ['_controller' => OrderController::class . '::bare'], methods: ['GET']),
            'no method' => new Route('/f', ['_controller' => OrderController::class . '::none'], methods: ['GET']),
            'no class' => new Route('/g', ['_controller' => 'App\Nowhere::show'], methods: ['GET']),
            'one of a pair' => new Route('/h', ['_controller' => [ProfileController::class]], methods: ['GET']),
            'not a name' => new Route('/i', ['_controller' => [1, 2]], methods: ['GET']),
            'none' => new Route('/j', methods: ['GET']),
            'more than a pair' => new Route('/k', ['_controller' => OrderController::class . '::show::more'], methods: ['GET']),
        ]);

        self::assertSame(
            [['invokable', ['Profile']], ['pair', ['Profile']], ['object', ['Profile']], ['closure', []]],
            array_map(static fn(RouteDescription $route): array => [$route->name, $route->tags], $described->routes),
        );
        self::assertSame([], $described->warnings);
    }

    public function testTheMediaTypes(): void
    {
        $routes = ['upload' => new Route('/upload', ['_controller' => ProfileController::class . '::upload'], methods: ['POST']), 'show' => new Route('/orders/{id}', ['_controller' => OrderController::class . '::show'], methods: ['GET'])];
        $described = (new RouteDescriber(reader: new RequestReader((new Decoders())->with('text/csv', new Fixtures\Csv())), writer: new ResponseWriter(new Text())))->describe(self::collection($routes));

        $upload = $described->routes[0] ?? null;
        $show = $described->routes[1] ?? null;

        self::assertNotNull($upload);
        self::assertNotNull($show);
        self::assertSame([Upload::class, ['multipart/form-data']], [$upload->request, $upload->consumes]);
        self::assertSame(['text/csv', ...self::CONSUMES], $show->consumes);
        self::assertSame(['text/plain; charset=utf-8', null], array_map(static fn(ResponseDescription $response): ?string => $response->mediaType, $show->responses));
    }

    public function testAccess(): void
    {
        $routes = [
            'roles' => new Route('/api/roles', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
            'voter' => new Route('/api/voter', ['_controller' => AdminController::class . '::voter'], methods: ['POST']),
            'signed in' => new Route('/api/me', ['_controller' => ProfileController::class . '::signedIn'], methods: ['GET']),
            'open' => new Route('/api/open', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'public then a role' => new Route('/api/both', ['_controller' => ProfileController::class . '::publicThenRole'], methods: ['GET']),
            'admin' => new Route('/admin/roles', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
        ];
        $described = (new RouteDescriber(['^/admin' => 'session', '^/api' => 'bearer']))->describe(self::collection($routes));

        self::assertEquals([
            new Access([new Requirement('bearer', ['ROLE_ADMIN', 'ROLE_EDITOR'])]),
            new Access([new Requirement('bearer', ['ROLE_ADMIN'])], true),
            new Access([new Requirement('bearer')]),
            null,
            new Access([new Requirement('bearer', ['ROLE_USER'])]),
            new Access([new Requirement('session', ['ROLE_ADMIN', 'ROLE_EDITOR'])]),
        ], array_map(static fn(RouteDescription $route): ?Access => $route->access, $described->routes));
        self::assertSame([], $described->warnings);
    }

    public function testGrantedWhereNoFirewallTakes(): void
    {
        $this->expectExceptionObject(new LogicException(
            "The route nowhere is granted by #[IsGranted], and no firewall given takes its path /nowhere: give the firewall its security scheme.\n"
            . 'The route elsewhere is granted by #[IsGranted], and no firewall given takes its path /elsewhere: give the firewall its security scheme.',
        ));

        (new RouteDescriber(['^/api' => 'bearer']))->describe(self::collection([
            'nowhere' => new Route('/nowhere', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
            'open' => new Route('/api/open', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'elsewhere' => new Route('/elsewhere', ['_controller' => AdminController::class . '::voter'], methods: ['POST']),
        ]));
    }

    public function testTheSummaryAndTheDescription(): void
    {
        $described = self::describe([
            'documented' => new Route('/documented', ['_controller' => ProfileController::class . '::documented'], methods: ['GET']),
            'open' => new Route('/open', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
        ]);

        self::assertSame(
            [['Shows the profile.', 'Of the user signed in.'], [null, null]],
            array_map(static fn(RouteDescription $route): array => [$route->summary, $route->description], $described->routes),
        );
    }

    public function testAnswersOfTheReturnTypeAndFailuresOfThrows(): void
    {
        $described = self::describe([
            'show' => new Route('/show', ['_controller' => TypedController::class . '::show'], methods: ['GET']),
            'create' => new Route('/create', ['_controller' => [TypedController::class, 'create']], methods: ['POST']),
            'delete' => new Route('/delete', ['_controller' => TypedController::class . '::delete'], methods: ['DELETE']),
            'invokable' => new Route('/invokable', ['_controller' => new TypedController()], methods: ['GET']),
            'legacy' => new Route('/legacy', ['_controller' => TypedController::class . '::legacy'], methods: ['GET']),
        ]);

        self::assertEquals(
            [
                'show' => [
                    new ResponseDescription(200, Line::class, 'application/json'),
                    new ResponseDescription(404, Problem::class, 'application/problem+json'),
                    new ResponseDescription(409, Problem::class, 'application/problem+json'),
                ],
                'create' => [new ResponseDescription(201, Line::class, 'application/json')],
                'delete' => [new ResponseDescription(204)],
                'invokable' => [new ResponseDescription(200, Line::class, 'application/json')],
            ],
            array_combine(
                array_map(static fn(RouteDescription $route): string => (string) $route->name, $described->routes),
                array_map(static fn(RouteDescription $route): array => $route->responses, $described->routes),
            ),
        );
    }

    /**
     * @return list<string>
     */
    private static function paths(Route $route): array
    {
        return array_map(static fn(RouteDescription $route): string => $route->path, self::describe(['r' => $route])->routes);
    }

    /**
     * @param array<string, Route> $routes
     */
    private static function describe(array $routes): Described
    {
        return (new RouteDescriber())->describe(self::collection($routes));
    }

    /**
     * @param array<string, Route> $routes
     */
    private static function collection(array $routes): RouteCollection
    {
        $collection = new RouteCollection();

        foreach ($routes as $name => $route) {
            $collection->add($name, $route);
        }

        return $collection;
    }
}
