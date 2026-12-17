<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Answers;
use EugeneErg\AssertHttp\Attributes\Responds;
use LogicException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ControllerArgumentsEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;

/**
 * A Reply a controller returned, as its response (kernel.view). Checking, it refuses a Reply the #[Responds] of the
 * controller do not declare, so that the document of the route says what it answers: on in debug, the bundle sets.
 */
final readonly class ReplyListener
{
    private const string RESPONDS = '_assert_responds';

    private const string ANSWERS = '_assert_answers';

    public function __construct(
        private ResponseWriter $writer = new ResponseWriter(),
        private bool $check = false,
    ) {}

    /**
     * What the controller answers, kept on the request (kernel.controller_arguments): the answers of its return type
     * when it declares no #[Responds], to write what it returns; its #[Responds], when told to check its replies.
     *
     * @throws LogicException a controller of a class of data that may return null
     */
    public function remember(ControllerArgumentsEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $action = Action::of($event->getController());

        if ($action !== null && Responds::of($action) === []) {
            $attributes->set(self::ANSWERS, Answers::of($action, Action::REPLIES));
        }

        if ($this->check) {
            $attributes->set(self::RESPONDS, $event->getAttributes(Responds::class));
        }
    }

    /**
     * @throws LogicException data the format cannot hold, a Reply the controller does not declare
     */
    public function __invoke(ViewEvent $event): void
    {
        $reply = $event->getControllerResult();

        if (!$reply instanceof Reply) {
            $this->answer($event, $reply);

            return;
        }

        $attributes = $event->getRequest()->attributes;
        $responds = $attributes->get(self::RESPONDS);

        if ($this->check && \is_array($responds)) {
            [$name, $route] = [$attributes->get('_controller'), $attributes->get('_route')];
            Responds::check(array_filter($responds, static fn(mixed $item): bool => $item instanceof Responds), $reply->data, $reply->status, match (true) {
                \is_string($name) => $name,
                \is_string($route) => 'The controller of the route ' . $route,
                default => 'The controller',
            });
        }

        $event->setResponse($this->writer->write(Output::of($reply->data), $reply->status));
    }

    /**
     * What a controller of a return type returned: its class gives its status, void its status of no body.
     *
     * @throws LogicException data the format cannot hold
     */
    private function answer(ViewEvent $event, mixed $result): void
    {
        $answers = $event->getRequest()->attributes->get(self::ANSWERS);

        foreach (\is_array($answers) ? $answers : [] as $answer) {
            if ($answer instanceof Responds && ($answer->class === null ? $result === null : $result instanceof $answer->class)) {
                $event->setResponse(\is_object($result) ? $this->writer->write(Output::of($result), $answer->status) : new Response('', $answer->status));

                return;
            }
        }
    }
}
