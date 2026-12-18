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
use EugeneErg\AssertSymfony\OpenApi\AccessRules;
use Symfony\Component\HttpFoundation\ChainRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\AttributesRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\HostRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\IpsRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\MethodRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\PathRequestMatcher;
use Symfony\Component\HttpFoundation\RequestMatcher\SchemeRequestMatcher;
use Symfony\Component\Security\Http\AccessMap;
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
use ArrayObject;

/**
 * @internal
 */
#[CoversClass(RouteDescriber::class)]
#[CoversClass(Described::class)]
#[CoversClass(RequestReader::class)]
#[CoversClass(ResponseWriter::class)]
#[CoversClass(Action::class)]
#[CoversClass(AccessRules::class)]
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
            ['id' => '{^(?:\d+)$}sD'],
            [new ResponseDescription(201, ShowOrder::class, 'application/json'), new ResponseDescription(404)],
            tags: ['Order'],
        )], []), $described);
    }

    public function testARequirementOfAUtf8Route(): void
    {
        $described = self::describe(['r' => new Route('/x/{id}', ['_controller' => ProfileController::class], ['id' => '\w+'], ['utf8' => true], methods: ['GET'])]);

        self::assertSame([['id' => '{^(?:\w+)$}sDu']], array_map(static fn(RouteDescription $route): array => $route->requirements, $described->routes));
    }

    public function testOptionalVariablesAtTheEnd(): void
    {
        $described = self::describe(['blog' => new Route('/blog/{page}.{_format}', ['_controller' => ProfileController::class, 'page' => 1, '_format' => 'json'], ['page' => '\d+', '_format' => 'json|xml'], methods: ['GET'])]);

        self::assertSame(
            [['/blog/{page}.{_format}', ['page' => '{^(?:\d+)$}sD', '_format' => '{^(?:json|xml)$}sD']], ['/blog/{page}', ['page' => '{^(?:\d+)$}sD']], ['/blog', []]],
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

        self::assertSame([['pid' => '{^(?:a)$}sD', 'ids' => '{^(?:b)$}sD', 'id' => '{^(?:c)$}sD'], ['pid' => '{^(?:a)$}sD', 'ids' => '{^(?:b)$}sD']], array_map(static fn(RouteDescription $route): array => $route->requirements, $described->routes));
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

    public function testAccessControl(): void
    {
        $rules = new AccessRules(self::map([
            ['^/api/admin', ['ROLE_ADMIN', 'ROLE_OWNER']],
            ['^/api/me', ['IS_AUTHENTICATED_FULLY']],
            ['^/api/voter', ['POST_EDIT']],
            ['^/api/mixed', ['ROLE_ADMIN', 'IS_AUTHENTICATED_FULLY']],
            ['^/api/pub', ['PUBLIC_ACCESS']],
            ['^/api/orders/\d+$', ['ROLE_CLERK']],
            ['^/api/hosted', ['ROLE_HOST'], 'host' => '^api\.example\.com$'],
            ['^/api/routed', ['ROLE_ROUTED'], 'route' => 'routed'],
            ['^/api/voted', ['POST_EDIT', 'ROLE_A']],
            ['^/api/internal', ['PUBLIC_ACCESS'], 'ips' => ['127.0.0.1', '10.0.0.0/8']],
            ['^/api/internal', ['ROLE_ADMIN']],
            ['^/api/served', ['ROLE_SERVED'], 'host' => '^api\.example\.com$'],
        ]), ['api.example.com']);
        $open = ['_controller' => ProfileController::class . '::open'];
        $routes = [
            'admin' => new Route('/api/admin', $open, methods: ['GET']),
            'admin and granted' => new Route('/api/admin/roles', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
            'me' => new Route('/api/me', $open, methods: ['GET']),
            'voter' => new Route('/api/voter', $open, methods: ['GET']),
            'mixed' => new Route('/api/mixed', $open, methods: ['GET']),
            'public and granted' => new Route('/api/pub', ['_controller' => AdminController::class . '::roles'], methods: ['POST']),
            'order' => new Route('/api/orders/{id}', $open, requirements: ['id' => '\d+'], methods: ['GET']),
            'order or orders' => new Route('/api/orders/{!id}', $open + ['id' => 1], requirements: ['id' => '\d+'], methods: ['GET']),
            'hosted' => new Route('/api/hosted', $open, host: 'api.example.com', methods: ['GET']),
            'routed' => new Route('/api/routed', $open, methods: ['GET']),
            'voted' => new Route('/api/voted', $open, methods: ['GET']),
            'internal' => new Route('/api/internal', $open, methods: ['GET']),
            'served' => new Route('/api/served', $open, methods: ['GET']),
            'open' => new Route('/api/open', $open, methods: ['GET']),
        ];
        $described = (new RouteDescriber(['^/api' => 'bearer'], rules: $rules))->describe(self::collection($routes));

        self::assertSame(['The route internal lets in otherwise from addresses inside (access_control by ips): its description says so, its security is what a caller from outside meets.'], $described->warnings);
        self::assertEquals([
            'admin' => new Access([new Requirement('bearer', ['ROLE_ADMIN']), new Requirement('bearer', ['ROLE_OWNER'])]),
            'admin and granted' => new Access([new Requirement('bearer', ['ROLE_ADMIN', 'ROLE_EDITOR']), new Requirement('bearer', ['ROLE_OWNER', 'ROLE_ADMIN', 'ROLE_EDITOR'])]),
            'me' => new Access([new Requirement('bearer')]),
            'voter' => new Access([new Requirement('bearer')], true),
            'mixed' => new Access([new Requirement('bearer')]),
            'public and granted' => new Access([new Requirement('bearer', ['ROLE_ADMIN', 'ROLE_EDITOR'])]),
            'order' => new Access([new Requirement('bearer', ['ROLE_CLERK'])]),
            'hosted' => new Access([new Requirement('bearer', ['ROLE_HOST'])]),
            'routed' => new Access([new Requirement('bearer', ['ROLE_ROUTED'])]),
            'voted' => new Access([new Requirement('bearer')], true),
            'internal' => new Access([new Requirement('bearer', ['ROLE_ADMIN'])]),
            'served' => new Access([new Requirement('bearer', ['ROLE_SERVED'])]),
            'open' => null,
        ], array_combine(
            array_map(static fn(RouteDescription $route): string => (string) $route->name, array_values(array_filter($described->routes, static fn(RouteDescription $route): bool => $route->name !== 'order or orders'))),
            array_map(static fn(RouteDescription $route): ?Access => $route->access, array_values(array_filter($described->routes, static fn(RouteDescription $route): bool => $route->name !== 'order or orders'))),
        ));
    }

    public function testAccessControlInside(): void
    {
        $rules = new AccessRules(self::map([
            ['^/open', ['PUBLIC_ACCESS'], 'ips' => ['127.0.0.1', '10.0.0.0/8']],
            ['^/ops', ['ROLE_OPS', new ArrayObject()], 'ips' => ['192.168.0.0/16', 'fd00::/8']],
            ['^/ops', ['ROLE_ADMIN']],
            ['^/hosted', ['ROLE_A'], 'ips' => ['10.0.0.0/8'], 'host' => '^a\.example\.com$'],
            ['^/outside', ['ROLE_OUT'], 'ips' => ['203.0.113.0/24']],
            ['^/two', ['PUBLIC_ACCESS'], 'ips' => ['10.0.0.0/8']],
            ['^/two', ['ROLE_OPS'], 'ips' => ['192.168.0.0/16']],
        ]), ['a.example.com', 'b.example.com']);
        $routes = [
            'open' => new Route('/open', ['_controller' => ProfileController::class . '::documented'], methods: ['GET']),
            'ops' => new Route('/ops', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'hosted' => new Route('/hosted', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'outside' => new Route('/outside', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'none' => new Route('/none', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
            'two' => new Route('/two', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
        ];
        $described = (new RouteDescriber(['^/' => 'bearer'], rules: $rules))->describe(self::collection($routes));

        self::assertSame(
            [
                'open' => "Of the user signed in.\n\nCalled from an address inside (127.0.0.1, 10.0.0.1): access_control lets in anyone.",
                'ops' => 'Called from an address inside (192.168.0.1, fd00::1): access_control lets in a caller of ROLE_OPS or an expression.',
                'hosted' => 'Called from an address inside (10.0.0.1): access_control lets in as the host, the scheme, the path or the method is.',
                'outside' => 'Called from an address inside (127.0.0.1, 10.0.0.1, 172.16.0.1, 192.168.0.1, ::1, fd00::1): no rule of access_control takes it.',
                'none' => null,
                'two' => "Called from an address inside (10.0.0.1): access_control lets in anyone.\n\nCalled from an address inside (192.168.0.1): access_control lets in a caller of ROLE_OPS.",
            ],
            array_combine(
                array_map(static fn(RouteDescription $route): string => (string) $route->name, $described->routes),
                array_map(static fn(RouteDescription $route): ?string => $route->description, $described->routes),
            ),
        );
        self::assertCount(5, $described->warnings);
    }

    public function testAccessControlOfNoServers(): void
    {
        $described = (new RouteDescriber(['^/' => 'bearer'], rules: new AccessRules(self::map([['^/x', ['ROLE_X']]]))))->describe(self::collection([
            'x' => new Route('/x', ['_controller' => ProfileController::class . '::open'], methods: ['GET']),
        ]));

        self::assertEquals(new Access([new Requirement('bearer', ['ROLE_X'])]), $described->routes[0]->access ?? null);
    }

    public function testAccessControlOfWhoCallsFromWhere(): void
    {
        $rules = new AccessRules(self::map([
            ['^/hosted', ['ROLE_HOST'], 'host' => '^api\.example\.com$'],
            ['^/posted', ['ROLE_POSTER'], 'methods' => ['POST']],
            ['^/secure', ['ROLE_SECURE'], 'schemes' => ['https']],
            ['^/orders$', ['ROLE_ORDERS']],
        ]), ['www.example.com', 'api.example.com']);
        $open = ['_controller' => ProfileController::class . '::open'];

        $expected = implode("\n", [
            'The access_control of the route hosted depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.',
            'The access_control of the route posted depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.',
            'The access_control of the route secure depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.',
            'The access_control of the route orders depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.',
            'The route odd has {code} of [x]{3}, which no value of a request asked takes: give it one of 1, a, a1, 00000000-0000-0000-0000-000000000000, A, a-1, 2026-01-01, or let access_control not tell its paths apart.',
        ]);

        // a route of an error is not described further: odd, granted, is taken by no firewall
        try {
            (new RouteDescriber(['^/(?!odd)' => 'bearer'], rules: $rules))->describe(self::collection([
                'internal' => new Route('/internal', $open, methods: ['GET']),
                'hosted' => new Route('/hosted', $open, methods: ['GET']),
                'posted' => new Route('/posted', $open, methods: ['GET', 'POST']),
                'secure' => new Route('/secure', $open, methods: ['GET']),
                'orders' => new Route('/orders/{page}', $open + ['page' => 1], methods: ['GET']),
                'odd' => new Route('/odd/{code}', ['_controller' => AdminController::class . '::roles'], requirements: ['code' => '[x]{3}'], methods: ['POST']),
            ]));
            self::fail('Described.');
        } catch (LogicException $exception) {
            self::assertSame($expected, $exception->getMessage());
        }
    }

    public function testGrantedWhereNoFirewallTakes(): void
    {
        $this->expectExceptionObject(new LogicException(
            "The route nowhere is let in by its security (access_control, #[IsGranted]), and no firewall given takes its path /nowhere: give the firewall its security scheme.\n"
            . 'The route elsewhere is let in by its security (access_control, #[IsGranted]), and no firewall given takes its path /elsewhere: give the firewall its security scheme.',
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
     * An access map as security.yaml makes it of its access_control.
     *
     * @param list<array{0: string, 1: list<mixed>, host?: string, ips?: list<string>, methods?: list<string>, schemes?: list<string>, route?: string}> $rules
     */
    private static function map(array $rules): AccessMap
    {
        $map = new AccessMap();

        foreach ($rules as $rule) {
            $map->add(new ChainRequestMatcher(array_filter([
                new PathRequestMatcher($rule[0]),
                isset($rule['host']) ? new HostRequestMatcher($rule['host']) : null,
                isset($rule['ips']) ? new IpsRequestMatcher($rule['ips']) : null,
                isset($rule['methods']) ? new MethodRequestMatcher($rule['methods']) : null,
                isset($rule['schemes']) ? new SchemeRequestMatcher($rule['schemes']) : null,
                isset($rule['route']) ? new AttributesRequestMatcher(['_route' => $rule['route']]) : null,
            ])), $rule[1]);
        }

        return $map;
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
