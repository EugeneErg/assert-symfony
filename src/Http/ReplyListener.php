<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Attributes\Responds;
use LogicException;
use Symfony\Component\HttpKernel\Event\ViewEvent;

/**
 * A Reply a controller returned, as its response (kernel.view). Checking, it refuses a Reply the #[Responds] of the
 * controller do not declare, so that the document of the route says what it answers: on in debug, the bundle sets.
 */
final readonly class ReplyListener
{
    public function __construct(
        private ResponseWriter $writer = new ResponseWriter(),
        private bool $check = false,
    ) {}

    /**
     * @throws LogicException data the format cannot hold, a Reply the controller does not declare
     */
    public function __invoke(ViewEvent $event): void
    {
        $reply = $event->getControllerResult();

        if (!$reply instanceof Reply) {
            return;
        }

        $controller = $event->controllerArgumentsEvent;

        if ($this->check && $controller !== null) {
            $name = $event->getRequest()->attributes->get('_controller');
            self::declared($reply, $controller->getAttributes(Responds::class), \is_string($name) ? $name : 'The controller');
        }

        $event->setResponse($this->writer->write(Output::of($reply->data), $reply->status));
    }

    /**
     * @param list<Responds> $responds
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
