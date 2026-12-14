<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Attributes\Responds;
use LogicException;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;

/**
 * A Reply a controller returned, as its response (kernel.view). Checking, it refuses a Reply the #[Responds] of the
 * controller do not declare, so that the document of the route says what it answers: on in debug, the bundle sets.
 */
final readonly class ReplyListener
{
    private const string RESPONDS = '_assert_responds';

    public function __construct(
        private ResponseWriter $writer = new ResponseWriter(),
        private bool $check = false,
    ) {}

    /**
     * The #[Responds] of the controller kept on the request (kernel.controller_arguments), when told to check.
     */
    public function remember(ControllerArgumentsEvent $event): void
    {
        if ($this->check) {
            $event->getRequest()->attributes->set(self::RESPONDS, $event->getAttributes(Responds::class));
        }
    }

    /**
     * @throws LogicException data the format cannot hold, a Reply the controller does not declare
     */
    public function __invoke(ViewEvent $event): void
    {
        $reply = $event->getControllerResult();

        if (!$reply instanceof Reply) {
            return;
        }

        $attributes = $event->getRequest()->attributes;
        $responds = $attributes->get(self::RESPONDS);

        if ($this->check && \is_array($responds)) {
            [$name, $route] = [$attributes->get('_controller'), $attributes->get('_route')];
            self::declared($reply, array_filter($responds, static fn(mixed $item): bool => $item instanceof Responds), match (true) {
                \is_string($name) => $name,
                \is_string($route) => 'The controller of the route ' . $route,
                default => 'The controller',
            });
        }

        $event->setResponse($this->writer->write(Output::of($reply->data), $reply->status));
    }

    /**
     * @param array<Responds> $responds
     *
     * @throws LogicException a Reply none of them declares
     */
    private static function declared(Reply $reply, array $responds, string $controller): void
    {
        foreach ($responds as $declared) {
            if ($declared->status === $reply->status && $declared->class !== null && $reply->data instanceof $declared->class) {
                return;
            }
        }

        throw new LogicException(\sprintf(
            '%s answered %s with %d, which no #[Responds] of it declares: add #[Responds(%s::class, %d)].',
            $controller,
            $reply->data::class,
            $reply->status,
            $reply->data::class,
            $reply->status,
        ));
    }
}
