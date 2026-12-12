<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Output;
use LogicException;
use Symfony\Component\HttpKernel\Event\ViewEvent;

/**
 * A Reply a controller returned, as its response (kernel.view).
 */
final readonly class ReplyListener
{
    public function __construct(private ResponseWriter $writer = new ResponseWriter()) {}

    /**
     * @throws LogicException data the format cannot hold
     */
    public function __invoke(ViewEvent $event): void
    {
        $reply = $event->getControllerResult();

        if ($reply instanceof Reply) {
            $event->setResponse($this->writer->write(Output::of($reply->data), $reply->status));
        }
    }
}
