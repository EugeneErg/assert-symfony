<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use Closure;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;

/**
 * What a route calls, as its _controller says it or as the kernel resolved it: "Class::method", an invokable class
 * or object, [Class, method], [object, method], a closure.
 *
 * @internal
 */
final class Action
{
    /** what Symfony answers with by itself, and the Reply: their answers are declared by #[Responds] */
    public const array REPLIES = [Response::class, Reply::class];

    public static function of(mixed $controller): ?ReflectionFunctionAbstract
    {
        if ($controller instanceof Closure) {
            return new ReflectionFunction($controller); // @phpstan-ignore missingType.checkedException (a closure)
        }

        if (\is_string($controller)) {
            $controller = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
        } elseif (\is_object($controller)) {
            $controller = [$controller, '__invoke'];
        }

        $class = \is_array($controller) ? ($controller[0] ?? null) : null;
        $method = \is_array($controller) ? ($controller[1] ?? null) : null;
        $class = \is_object($class) ? $class::class : $class;

        return \is_string($class) && \is_string($method) && method_exists($class, $method)
            ? new ReflectionMethod($class, $method) // @phpstan-ignore missingType.checkedException (a method that exists)
            : null;
    }
}
