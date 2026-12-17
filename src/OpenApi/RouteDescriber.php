<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\OpenApi;

use Closure;
use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Fields;
use EugeneErg\AssertHttp\Files;
use EugeneErg\AssertHttp\ReadsRequests;
use EugeneErg\AssertHttp\WritesResponses;
use EugeneErg\AssertOpenApi\Http\Access;
use EugeneErg\AssertOpenApi\Http\Docblock;
use EugeneErg\AssertOpenApi\Http\Requirement;
use EugeneErg\AssertOpenApi\Http\ResponseDescription;
use EugeneErg\AssertOpenApi\Http\RouteDescription;
use EugeneErg\AssertSymfony\Http\RequestReader;
use EugeneErg\AssertSymfony\Http\ResponseWriter;
use LogicException;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The routes of Symfony described for the document of OpenAPI. A route is described when its controller declares
 * what it answers by #[Responds]; the others (of the profiler, of other bundles) are not this package's.
 *
 * A route of optional variables at its end, those with a default and not marked important, is one path each
 * ("/blog/{page}" and "/blog"), of one name; the patterns
 * of its variables go to the requirements; HEAD beside GET is left out, a route of any method is left out with a
 * warning. Access comes from #[IsGranted] of the controller and its class, in the security scheme of the first
 * firewall whose pattern takes the path; a granted route no firewall takes is an error. The summary and the
 * description of an operation come from the PHPDoc of its controller.
 *
 *     $described = (new RouteDescriber(firewalls: ['^/api' => 'bearer']))->describe($router->getRouteCollection());
 */
final readonly class RouteDescriber
{
    /**
     * @param array<string, string>     $firewalls the security scheme of a firewall by its pattern, as in
     *                                             security.yaml: "^/api" => "bearer"
     * @param ReadsRequests<Request>    $reader    what reads the requests: the media types it consumes
     * @param WritesResponses<Response> $writer    what writes the responses: the media type it produces
     */
    public function __construct(
        private array $firewalls = [],
        private ReadsRequests $reader = new RequestReader(),
        private WritesResponses $writer = new ResponseWriter(),
    ) {}

    /**
     * @throws LogicException the routes granted by #[IsGranted] whose path no firewall given takes, all of them
     */
    public function describe(RouteCollection $routes): Described
    {
        $described = [];
        $warnings = [];
        $errors = [];

        foreach ($routes->all() as $name => $route) {
            $controller = self::controller($route->getDefault('_controller'));

            if ($controller === null || Responds::of($controller) === []) {
                continue;
            }

            $methods = array_values(array_map(strtolower(...), $route->getMethods()));

            if ($methods === []) {
                $warnings[] = \sprintf('The route %s answers any method: give it the methods it answers to describe it.', $name);

                continue;
            }

            if (\in_array('get', $methods, true)) {
                $methods = array_values(array_diff($methods, ['head']));
            }

            $access = $this->access($route, $controller, $name, $errors);
            $docblock = Docblock::of($controller);

            foreach (self::paths($route) as $path) {
                $described[] = new RouteDescription(
                    $path,
                    $methods,
                    $name,
                    $request = self::request($controller),
                    $request !== null && Files::taken($request) ? ['multipart/form-data'] : array_values(array_diff($this->reader->consumes(), ['multipart/form-data'])),
                    self::requirements($route, $path),
                    $this->responses($controller),
                    $access,
                    tags: $controller instanceof ReflectionMethod ? [preg_replace('{Controller$}', '', $controller->getDeclaringClass()->getShortName()) ?? ''] : [],
                    summary: $docblock->summary,
                    description: $docblock->description,
                );
            }
        }

        if ($errors !== []) {
            throw new LogicException(implode("\n", $errors));
        }

        return new Described($described, $warnings);
    }

    /**
     * The method or closure a route calls: "Class::method", an invokable "Class", [Class, method] or a closure.
     */
    private static function controller(mixed $controller): ?ReflectionFunctionAbstract
    {
        if ($controller instanceof Closure) {
            return new ReflectionFunction($controller); // @phpstan-ignore missingType.checkedException (a closure)
        }

        if (\is_string($controller)) {
            $controller = str_contains($controller, '::') ? explode('::', $controller, 2) : [$controller, '__invoke'];
        }

        $class = \is_array($controller) ? ($controller[0] ?? null) : null;
        $method = \is_array($controller) ? ($controller[1] ?? null) : null;
        $class = \is_object($class) ? $class::class : $class;

        return \is_string($class) && \is_string($method) && method_exists($class, $method)
            ? new ReflectionMethod($class, $method) // @phpstan-ignore missingType.checkedException (a method that exists)
            : null;
    }

    /**
     * The path of the route, then one without each optional variable at its end.
     *
     * @return list<string>
     */
    private static function paths(Route $route): array
    {
        $path = $route->getPath();
        $paths = [$path];

        // an important variable, {!page}, is not optional
        while (preg_match('{[/.]\{(\w+)\}$}', $path, $match) === 1 && $route->hasDefault($match[1])) {
            $path = substr($path, 0, -\strlen($match[0]));
            $paths[] = $path === '' ? '/' : $path;
        }

        return array_map(static fn(string $path): string => str_replace('{!', '{', $path), $paths);
    }

    /**
     * The patterns of the variables of a path.
     *
     * @return array<string, string>
     */
    private static function requirements(Route $route, string $path): array
    {
        $requirements = [];

        /** @var array<string, string> $patterns Route sets them so */
        $patterns = $route->getRequirements();

        foreach ($patterns as $variable => $pattern) {
            if (str_contains($path, '{' . $variable . '}')) {
                $requirements[$variable] = $pattern;
            }
        }

        return $requirements;
    }

    /**
     * The class of #[FromRequest] the controller takes.
     *
     * @return null|class-string
     */
    private static function request(ReflectionFunctionAbstract $controller): ?string
    {
        foreach ($controller->getParameters() as $parameter) {
            foreach (Fields::names($parameter->getType()) as $name) {
                if (class_exists($name) && (new ReflectionClass($name))->getAttributes(FromRequest::class) !== []) {
                    return $name;
                }
            }
        }

        return null;
    }

    /**
     * @return list<ResponseDescription>
     */
    private function responses(ReflectionFunctionAbstract $controller): array
    {
        return array_map(
            fn(Responds $responds): ResponseDescription => new ResponseDescription($responds->status, $responds->class, $responds->class === null ? null : $this->writer->produces()),
            Responds::of($controller),
        );
    }

    /**
     * Who the route lets in, by #[IsGranted] of the controller and its class: a role is a role of the scheme, any
     * other attribute (a permission of a voter, an expression) may deny. A granted route no firewall takes is an
     * error: the document would call it open.
     *
     * @param list<string> $errors
     */
    private function access(Route $route, ReflectionFunctionAbstract $controller, string $name, array &$errors): ?Access
    {
        $granted = $controller->getAttributes(IsGranted::class);

        if ($controller instanceof ReflectionMethod) {
            $granted = [...$controller->getDeclaringClass()->getAttributes(IsGranted::class), ...$granted];
        }

        $roles = [];
        $mayDeny = false;
        $open = true;

        foreach ($granted as $attribute) {
            $attribute = $attribute->newInstance()->attribute;

            if ($attribute === 'PUBLIC_ACCESS') {
                continue;
            }

            $open = false;

            if (\is_string($attribute) && str_starts_with($attribute, 'ROLE_')) {
                $roles[] = $attribute;
            } elseif (!\is_string($attribute) || !str_starts_with($attribute, 'IS_AUTHENTICATED')) {
                $mayDeny = true;
            }
        }

        if ($open) {
            return null;
        }

        foreach ($this->firewalls as $pattern => $scheme) {
            if (preg_match('{' . $pattern . '}', $route->getPath()) === 1) {
                return new Access([new Requirement($scheme, array_values(array_unique($roles)))], $mayDeny);
            }
        }

        $errors[] = \sprintf('The route %s is granted by #[IsGranted], and no firewall given takes its path %s: give the firewall its security scheme.', $name, $route->getPath());

        return null;
    }
}
