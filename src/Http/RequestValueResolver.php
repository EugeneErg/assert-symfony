<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\Assert\Violation;
use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\AssertSymfony\Violations;
use Override;
use ReflectionClass;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Controller\ValueResolverInterface;
use Symfony\Component\HttpKernel\ControllerMetadata\ArgumentMetadata;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * An argument of a controller whose class is marked #[FromRequest]: read from the request and checked by the
 * attributes of the class. A violation is a 422 whose previous is the ValidationFailedException of the validator,
 * as #[MapRequestPayload] of Symfony throws; a body not in its format is a 400.
 */
final readonly class RequestValueResolver implements ValueResolverInterface
{
    public function __construct(private RequestReader $reader = new RequestReader()) {}

    /**
     * @return list<object>
     *
     * @throws HttpException the request is not valid, or not readable
     */
    #[Override]
    public function resolve(Request $request, ArgumentMetadata $argument): array
    {
        $class = $argument->getType();

        if ($class === null || !class_exists($class) || (new ReflectionClass($class))->getAttributes(FromRequest::class) === []) {
            return [];
        }

        try {
            // the violations come as the HttpException of the closure, never as the ValidationException its type tells
            return [$this->reader->read($request)->hydrate($class, static fn(array $violations): HttpException => new HttpException( // @phpstan-ignore missingType.checkedException
                422,
                implode("\n", array_map(static fn(Violation $violation): string => $violation->message, $violations)),
                Violations::exception()($violations),
            ))];
        } catch (UnreadableInput $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }
    }
}
