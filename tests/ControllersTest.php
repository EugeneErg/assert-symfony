<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests;

use EugeneErg\AssertSymfony\AssertBundle;
use EugeneErg\AssertSymfony\Http\Reply;
use EugeneErg\AssertSymfony\Http\ReplyListener;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\RequestValueResolver;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use EugeneErg\AssertSymfony\Tests\Fixtures\Order;
use EugeneErg\AssertSymfony\Tests\Fixtures\ShowOrder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Override;
use EugeneErg\AssertSymfony\Paths;
use EugeneErg\AssertSymfony\Violations;

/**
 * @internal
 */
#[CoversClass(RequestValueResolver::class)]
#[CoversClass(Reply::class)]
#[CoversClass(ReplyListener::class)]
#[CoversClass(AssertBundle::class)]
#[UsesClass(RequestReader::class)]
#[UsesClass(ResponseWriter::class)]
#[UsesClass(Paths::class)]
#[UsesClass(Violations::class)]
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
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertSame("path.id must be greater than 0\nquery.page must be of type int, string given", $exception->getMessage());
            self::assertInstanceOf(ValidationFailedException::class, $exception->getPrevious());
        }
    }

    /**
     * @throws HttpException
     */
    public function testAnUnreadableRequestIs400(): void
    {
        $request = Request::create('/orders/7', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: '{');

        $this->expectException(BadRequestHttpException::class);

        (new RequestValueResolver())->resolve($request, self::argument(ShowOrder::class));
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
        self::assertEquals([new Reference(ResponseWriter::class)], $listener->getArguments());
        self::assertSame(['kernel.event_listener' => [['event' => KernelEvents::VIEW]]], $listener->getTags());
        self::assertSame(
            [RequestReader::class, ResponseWriter::class, RequestValueResolver::class, ReplyListener::class],
            array_map(static fn(string $id): ?string => $container->getDefinition($id)->getClass(), [RequestReader::class, ResponseWriter::class, RequestValueResolver::class, ReplyListener::class]),
        );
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
        $kernel = new class implements HttpKernelInterface {
            #[Override]
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };

        return new ViewEvent($kernel, Request::create('/'), HttpKernelInterface::MAIN_REQUEST, $result);
    }
}
