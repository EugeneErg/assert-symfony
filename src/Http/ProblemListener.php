<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Problems\Failure;
use LogicException;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;

/**
 * A ProblemException as its response (kernel.exception): the Problem in application/problem+json. Any other
 * exception is left to Symfony, written as the application writes it.
 */
final readonly class ProblemListener
{
    public function __construct(private ResponseWriter $writer = new ResponseWriter()) {}

    /**
     * @throws LogicException a Problem the format cannot hold
     */
    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $problem = match (true) {
            $exception instanceof ProblemException => $exception->problem,
            $exception instanceof Failure => $exception->problem(),
            default => null,
        };

        if ($problem === null) {
            return;
        }

        $response = $this->writer->write(Output::of($problem), $problem->status);
        $response->headers->set('Content-Type', 'application/problem+json');
        $event->setResponse($response);
    }
}
