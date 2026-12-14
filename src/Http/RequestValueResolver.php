<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertSymfony\Violations;
use Override;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;

/**
 * An argument of a controller whose class is marked #[FromRequest]: read from the request and checked by the
 * attributes of the class. A violation is a ProblemException of 422, whose previous is the ValidationFailedException
 * of the validator; a body not in its format, one of 400. ProblemListener writes them as Problems.
 */
final readonly class RequestValueResolver implements ValueResolverInterface
{
    public function __construct(private RequestReader $reader = new RequestReader()) {}

    /**
     * @return list<object>
     *
     * @throws ProblemException the request is not valid (422), or not readable (400)
     */
    #[Override]
    public function resolve(Request $request, ArgumentMetadata $argument): array
    {
        $class = $argument->getType();

        if ($class === null || !class_exists($class) || (new ReflectionClass($class))->getAttributes(FromRequest::class) === []) {
            return [];
        }

        try {
            // the violations come as the ProblemException of the closure, never as the ValidationException its type tells
            return [$this->reader->read($request)->hydrate($class, static fn(array $violations, Problem $problem): ProblemException => new ProblemException( // @phpstan-ignore missingType.checkedException
                $problem,
                Violations::exception()($violations),
            ))];
        } catch (UnreadableInput $exception) {
            throw new ProblemException(Problem::unreadable($exception->getMessage()), $exception);
        }
    }
}
