<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\AssertSymfony\AssertBundle;
use Closure;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Problems\Error;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertSymfony\Http\Action;
use EugeneErg\AssertSymfony\Http\ProblemException;
use EugeneErg\AssertSymfony\Http\ProblemListener;
use EugeneErg\AssertSymfony\Http\Reply;
use EugeneErg\AssertSymfony\Http\ReplyListener;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\RequestValueResolver;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertSymfony\Tests\Fixtures\Order;
use EugeneErg\AssertSymfony\Tests\Fixtures\ShowOrder;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Override;
use EugeneErg\AssertSymfony\Paths;
use EugeneErg\AssertSymfony\Violations;
use EugeneErg\AssertHttp\UnreadableInput;
use Throwable;

/**
 * @internal
 */
#[CoversClass(RequestValueResolver::class)]
#[CoversClass(Reply::class)]
#[CoversClass(ReplyListener::class)]
#[CoversClass(AssertBundle::class)]
#[CoversClass(ProblemException::class)]
#[CoversClass(ProblemListener::class)]
#[UsesClass(RequestReader::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(Paths::class)]
#[UsesClass(Violations::class)]
#[CoversClass(Action::class)]
final class ControllersTest extends TestCase
{
    /**
     * @throws HttpException
     */
    public function testAnArgumentOfAClassFromTheRequest(): void
    {
        $request = self::request('/orders/7?page=2', ['id' => '7']);

        self::assertEquals([new ShowOrder(7, 'r', 2)], (new RequestValueResolver())->resolve($request, self::argument(ShowOrder::class)));
    }

    /**
     * @throws HttpException
     */
    public function testOtherArguments(): void
    {
        $request = self::request('/orders/7', ['id' => '7']);
        $resolver = new RequestValueResolver();

        self::assertSame([[], [], []], [
            $resolver->resolve($request, self::argument(Order::class)),
            $resolver->resolve($request, self::argument('int')),
            $resolver->resolve($request, self::argument(null)),
        ]);
    }

    public function testAnInvalidRequestIs422(): void
    {
        try {
            (new RequestValueResolver())->resolve(self::request('/orders/0?page=x', ['id' => '0']), self::argument(ShowOrder::class));
            self::fail('an id of 0');
        } catch (ProblemException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertEquals(Problem::invalid([
                new Error('path', '/id', 'greaterThan', 'path.id must be greater than 0'),
                new Error('query', '/page', 'type', 'query.page must be of type int, string given'),
            ]), $exception->problem);
            self::assertInstanceOf(ValidationFailedException::class, $exception->getPrevious());
        }
    }

    /**
     * @throws HttpException
     */
    public function testAnUnreadableRequestIs400(): void
    {
        $request = Request::create('/orders/7', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        try {
            (new RequestValueResolver())->resolve($request, self::argument(ShowOrder::class));
            self::fail('a body not of JSON');
        } catch (ProblemException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertEquals(Problem::unreadable(self::notJson()), $exception->problem);
            self::assertInstanceOf(UnreadableInput::class, $exception->getPrevious());
        }
    }

    public function testAReplyIsTheResponse(): void
    {
        $event = self::view(new Reply(new ShowOrder(7, 'r', 2, note: 'n'), 201));
        (new ReplyListener())($event);
        $response = $event->getResponse();

        self::assertInstanceOf(Response::class, $response);
        self::assertSame([201, '{"note":"n"}', 'r'], [$response->getStatusCode(), $response->getContent(), $response->headers->get('X-Request-Id')]);
        self::assertSame(200, (new Reply(new ShowOrder(1, 'r')))->status);
    }

    public function testAnythingElseIsLeft(): void
    {
        $event = self::view(['a' => 1]);
        (new ReplyListener())($event);

        self::assertNull($event->getResponse());
    }

    /**
     * @param callable(): mixed $controller
     *
     * @throws LogicException
     */
    #[DataProvider('provideAReturnedObjectIsItsAnswerCases')]
    public function testAReturnedObjectIsItsAnswer(callable $controller, mixed $result, ?int $status, ?string $content): void
    {
        $request = Request::create('/');
        $listener = new ReplyListener();
        $listener->remember(new ControllerArgumentsEvent(self::kernel(), $controller, [], $request, HttpKernelInterface::MAIN_REQUEST));
        $event = new ViewEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST, $result);
        $listener($event);
        $response = $event->getResponse();

        self::assertSame([$status, $content], [$response?->getStatusCode(), $response?->getContent()]);
    }

    /**
     * @return iterable<string, array{callable(): mixed, mixed, ?int, ?string}>
     */
    public static function provideAReturnedObjectIsItsAnswerCases(): iterable
    {
        $controller = new Fixtures\TypedController();
        $line = new Fixtures\Line('A', 1);

        yield 'its status' => [[$controller, 'create'], $line, 201, '{"sku":"A","qty":1}'];

        yield 'invokable' => [$controller, $line, 200, '{"sku":"A","qty":1}'];

        yield 'void' => [[$controller, 'delete'], null, 204, ''];

        yield 'another class' => [[$controller, 'create'], new ShowOrder(1, 'r'), null, null];

        yield 'nothing of a void' => [[$controller, 'delete'], $line, null, null];

        yield 'a reply of the framework' => [[$controller, 'legacy'], null, null, null];

        yield 'declared by #[Responds]' => [[new Fixtures\ProfileController(), 'open'], null, null, null];
    }

    public function testAnswersOnlyOfTheListener(): void
    {
        $request = Request::create('/');
        $request->attributes->set('_assert_answers', ['App\View', new Responds(status: 204), new Responds(status: 205)]);
        $event = new ViewEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST, null);
        (new ReplyListener())($event);

        self::assertSame(204, $event->getResponse()?->getStatusCode());

        $request->attributes->set('_assert_answers', 'App\View');
        $event = new ViewEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST, null);
        (new ReplyListener())($event);

        self::assertNull($event->getResponse());
    }

    public function testAFailureIsItsProblem(): void
    {
        $event = self::exception(new Fixtures\Missing('No order 7'));
        (new ProblemListener())($event);
        $response = $event->getResponse();

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(
            [404, 'application/problem+json', '{"title":"Not Found","status":404,"type":"about:blank","detail":"No order 7"}'],
            [$response->getStatusCode(), $response->headers->get('Content-Type'), $response->getContent()],
        );
    }

    public function testTheBundle(): void
    {
        $container = new ContainerBuilder();
        (new AssertBundle())->build($container);
        $resolver = $container->getDefinition(RequestValueResolver::class);
        $listener = $container->getDefinition(ReplyListener::class);

        self::assertTrue($container->hasDefinition(RequestReader::class));
        self::assertTrue($container->hasDefinition(ResponseWriter::class));
        self::assertEquals([new Reference(RequestReader::class)], $resolver->getArguments());
        self::assertSame(['controller.argument_value_resolver' => [['priority' => 150]]], $resolver->getTags());
        self::assertEquals([new Reference(ResponseWriter::class), '%kernel.debug%'], $listener->getArguments());
        self::assertEquals([new Reference(ResponseWriter::class)], $container->getDefinition(ProblemListener::class)->getArguments());
        self::assertSame(['kernel.event_listener' => [['event' => KernelEvents::EXCEPTION]]], $container->getDefinition(ProblemListener::class)->getTags());
        self::assertSame(['kernel.event_listener' => [['event' => KernelEvents::CONTROLLER_ARGUMENTS, 'method' => 'remember'], ['event' => KernelEvents::VIEW]]], $listener->getTags());
        self::assertSame(
            [RequestReader::class, ResponseWriter::class, RequestValueResolver::class, ReplyListener::class],
            array_map(static fn(string $id): ?string => $container->getDefinition($id)->getClass(), [RequestReader::class, ResponseWriter::class, RequestValueResolver::class, ReplyListener::class]),
        );
    }

    public function testAProblemIsItsResponse(): void
    {
        $event = self::exception(new ProblemException(Problem::unreadable('Not JSON')));
        (new ProblemListener())($event);
        $response = $event->getResponse();

        self::assertInstanceOf(Response::class, $response);
        self::assertSame(
            [400, 'application/problem+json', '{"title":"Bad Request","status":400,"type":"about:blank","detail":"Not JSON"}'],
            [$response->getStatusCode(), $response->headers->get('Content-Type'), $response->getContent()],
        );
        self::assertSame('Not JSON', (new ProblemException(Problem::unreadable('Not JSON')))->getMessage());
        self::assertSame('Bad Request', (new ProblemException(new Problem('Bad Request', 400)))->getMessage());
    }

    public function testOtherExceptionsAreLeft(): void
    {
        $event = self::exception(new HttpException(422, 'of another'));
        (new ProblemListener())($event);

        self::assertNull($event->getResponse());
    }

    /**
     * @param Closure(): Reply|Closure(ShowOrder): Reply $controller
     */
    #[DataProvider('provideTheCheckOfRepliesCases')]
    public function testTheCheckOfReplies(Closure $controller, Reply $reply, bool $check, ?string $refused): void
    {
        if ($refused !== null) {
            $this->expectExceptionObject(new LogicException($refused));
        }

        $request = Request::create('/');
        $request->attributes->set('_controller', 'App\OrderController::show');

        self::assertSame($reply->status, self::answer(new ReplyListener(check: $check), $controller, $reply, $request));
    }

    /**
     * @return iterable<string, array{Closure(): Reply|Closure(ShowOrder): Reply, Reply, bool, ?string}>
     */
    public static function provideTheCheckOfRepliesCases(): iterable
    {
        $controller = new Fixtures\OrderController();
        $order = new ShowOrder(1, 'r');
        $refused = static fn(string $class, int $status): string => 'App\OrderController::show answered ' . $class . ' with ' . $status . ', which no #[Responds] of it declares: add #[Responds(' . $class . '::class, ' . $status . ')].';

        yield 'declared' => [$controller->show(...), new Reply($order, 201), true, null];

        yield 'another status' => [$controller->show(...), new Reply($order, 200), true, $refused(ShowOrder::class, 200)];

        yield 'another class' => [$controller->show(...), new Reply(new Fixtures\Line('a', 1), 201), true, $refused(Fixtures\Line::class, 201)];

        yield 'a status without a body' => [$controller->show(...), new Reply($order, 404), true, $refused(ShowOrder::class, 404)];

        yield 'nothing declared' => [$controller->bare(...), new Reply($order), true, $refused(ShowOrder::class, 200)];

        yield 'not checked' => [$controller->bare(...), new Reply($order), false, null];
    }

    public function testAControllerNameNotAString(): void
    {
        $request = Request::create('/');
        $request->attributes->set('_controller', ['a', 'b']);

        $this->expectExceptionObject(new LogicException('The controller answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'));

        self::answer(new ReplyListener(check: true), (new Fixtures\OrderController())->bare(...), new Reply(new ShowOrder(1, 'r')), $request);
    }

    public function testAClosure(): void
    {
        $request = Request::create('/');
        $request->attributes->set('_controller', static fn(): null => null);
        $request->attributes->set('_route', 'orders.show');
        $listener = new ReplyListener(check: true);

        self::assertSame(201, self::answer($listener, #[Responds(ShowOrder::class, 201)] static fn(): Reply => new Reply(new ShowOrder(1, 'r'), 201), new Reply(new ShowOrder(1, 'r'), 201), $request));

        $this->expectExceptionObject(new LogicException('The controller of the route orders.show answered ' . ShowOrder::class . ' with 200, which no #[Responds] of it declares: add #[Responds(' . ShowOrder::class . '::class, 200)].'));

        self::answer($listener, static fn(): Reply => new Reply(new ShowOrder(1, 'r')), new Reply(new ShowOrder(1, 'r')), $request);
    }

    public function testNotRememberedUnlessToldSo(): void
    {
        $request = Request::create('/');
        $controller = (new Fixtures\OrderController())->bare(...);
        (new ReplyListener())->remember(new ControllerArgumentsEvent(self::kernel(), $controller, [], $request, HttpKernelInterface::MAIN_REQUEST));
        $event = new ViewEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST, new Reply(new ShowOrder(1, 'r')));
        (new ReplyListener(check: true))($event);

        self::assertSame(200, $event->getResponse()?->getStatusCode());
    }

    public function testOnlyTheResponds(): void
    {
        $request = Request::create('/');
        $request->attributes->set('_assert_responds', ['App\View', new Responds(ShowOrder::class, 201)]);

        self::assertSame(201, self::answer(new ReplyListener(check: true), null, new Reply(new ShowOrder(1, 'r'), 201), $request));
    }

    public function testNotCheckedUnlessToldSo(): void
    {
        self::assertSame(200, self::answer(new ReplyListener(), (new Fixtures\OrderController())->bare(...), new Reply(new ShowOrder(1, 'r')), Request::create('/')));
    }

    public function testNoArgumentsNoCheck(): void
    {
        $event = self::view(new Reply(new ShowOrder(1, 'r')));
        (new ReplyListener(check: true))($event);

        self::assertSame(200, $event->getResponse()?->getStatusCode());
    }

    /**
     * The status the listener answers with, the controller of the request remembered first.
     *
     * @param null|Closure(): Reply|Closure(ShowOrder): Reply $controller
     *
     * @throws LogicException
     */
    private static function answer(ReplyListener $listener, ?Closure $controller, Reply $reply, Request $request): ?int
    {
        if ($controller !== null) {
            $listener->remember(new ControllerArgumentsEvent(self::kernel(), $controller, [], $request, HttpKernelInterface::MAIN_REQUEST));
        }

        $event = new ViewEvent(self::kernel(), $request, HttpKernelInterface::MAIN_REQUEST, $reply);
        $listener($event);

        return $event->getResponse()?->getStatusCode();
    }

    private static function exception(Throwable $exception): ExceptionEvent
    {
        return new ExceptionEvent(self::kernel(), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, $exception);
    }

    /**
     * @param array<string, string> $route
     */
    private static function request(string $uri, array $route): Request
    {
        $request = Request::create($uri, server: ['HTTP_X_REQUEST_ID' => 'r']);
        $request->attributes->set('_route_params', $route);

        return $request;
    }

    private static function argument(?string $type): ArgumentMetadata
    {
        return new ArgumentMetadata('order', $type, false, false, null);
    }

    private static function view(mixed $result): ViewEvent
    {
        return new ViewEvent(self::kernel(), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, $result);
    }

    private static function kernel(): HttpKernelInterface
    {
        return new class implements HttpKernelInterface {
            #[Override]
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
    }

    /**
     * In the words of PHP: since 8.6 they tell the place too.
     */
    private static function notJson(): string
    {
        json_decode('{');

        return 'Not JSON: ' . json_last_error_msg();
    }
}
