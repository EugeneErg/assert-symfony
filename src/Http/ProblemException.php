<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Problems\Problem;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * A request this adapter refused, with the Problem it answers with (application/problem+json): ProblemListener
 * writes it, and nothing else of the application is written another way. A 422 keeps the ValidationFailedException
 * of the validator as its previous.
 */
final class ProblemException extends HttpException
{
    public function __construct(public readonly Problem $problem, ?Throwable $previous = null)
    {
        parent::__construct($problem->status, $problem->detail ?? $problem->title, $previous);
    }
}
