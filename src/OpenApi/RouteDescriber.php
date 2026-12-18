<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\OpenApi;

use EugeneErg\AssertHttp\Attributes\FromRequest;
use EugeneErg\AssertHttp\Answers;
use EugeneErg\AssertHttp\Attributes\Responds;
use EugeneErg\AssertHttp\Failures;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertSymfony\Http\Action;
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
use ReflectionAttribute;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use EugeneErg\AssertHttp\Problems\Failure;

/**
 * The routes of Symfony described for the document of OpenAPI. A route is described when its controller declares
 * what it answers by #[Responds]; the others (of the profiler, of other bundles) are not this package's.
 *
 * A route of optional variables at its end, those with a default and not marked important, is one path each
 * ("/blog/{page}" and "/blog"), of one name; the patterns
 * of its variables go to the requirements; HEAD beside GET is left out, a route of any method is left out with a
 * warning. Access comes from the rule of access_control that takes the route and #[IsGranted] of the controller and
 * its class, in the security scheme of the first firewall whose pattern takes the path; a route let in by its
 * security no firewall takes is an error, and so is a rule that depends on who calls from where. The summary and the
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
     * @param AccessRules               $rules     the access_control of security.yaml
     */
    public function __construct(
        private array $firewalls = [],
        private ReadsRequests $reader = new RequestReader(),
        private WritesResponses $writer = new ResponseWriter(),
        private AccessRules $rules = new AccessRules(),
    ) {}

    /**
     * @throws LogicException the routes let in by their security whose path no firewall given takes, and those whose
     *                        rule of access_control depends on who calls from where: all of them
     */
    public function describe(RouteCollection $routes): Described
    {
        $described = [];
        $warnings = [];
        $errors = [];

        foreach ($routes->all() as $name => $route) {
            $controller = Action::of($route->getDefault('_controller'));

            $answers = $controller === null ? [] : Answers::of($controller, Action::REPLIES);

            if ($controller === null || $answers === []) {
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
            $inside = $this->inside($route, $name);

            if ($inside !== []) {
                $warnings[] = \sprintf('The route %s lets in otherwise from addresses inside (access_control by ips): its description says so, its security is what a caller from outside meets.', $name);
            }

            foreach (self::paths($route) as $path) {
                $described[] = new RouteDescription(
                    $path,
                    $methods,
                    $name,
                    $request = self::request($controller),
                    $request !== null && Files::taken($request) ? ['multipart/form-data'] : array_values(array_diff($this->reader->consumes(), ['multipart/form-data'])),
                    self::requirements($route, $path),
                    $this->responses($answers, Failures::of($controller)),
                    $access,
                    tags: $controller instanceof ReflectionMethod ? [preg_replace('{Controller$}', '', $controller->getDeclaringClass()->getShortName()) ?? ''] : [],
                    summary: $docblock->summary,
                    description: $docblock->description === null && $inside === [] ? null : implode("\n\n", array_filter([$docblock->description, ...$inside], \is_string(...))),
                );
            }
        }

        if ($errors !== []) {
            throw new LogicException(implode("\n", $errors));
        }

        return new Described($described, $warnings);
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
     * The patterns of the variables of a path, whole, as the router matches them: '{^(?:\d+)$}sD', and "u" of a route
     * of utf8 (RouteCompiler).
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
                $requirements[$variable] = '{^(?:' . $pattern . ')$}sD' . ($route->getOption('utf8') === true ? 'u' : '');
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
     * The answers of a controller, and a Problem for each status its failures have.
     *
     * @param list<Responds>              $answers
     * @param list<class-string<Failure>> $failures
     *
     * @return list<ResponseDescription>
     *
     * @throws LogicException a failure without its status
     */
    private function responses(array $answers, array $failures): array
    {
        $responses = array_map(
            fn(Responds $responds): ResponseDescription => new ResponseDescription($responds->status, $responds->class, $responds->class === null ? null : $this->writer->produces()),
            $answers,
        );

        foreach (array_unique(array_map(Failures::status(...), $failures)) as $status) {
            $responses[] = new ResponseDescription($status, Problem::class, 'application/problem+json');
        }

        return $responses;
    }

    /**
     * Who the route lets in: the rule of access_control that takes it, and #[IsGranted] of the controller and its
     * class. A role of the rule is one way in (a rule of roles lets in who has any of them), a role of #[IsGranted] is
     * needed on each way; any other attribute (IS_AUTHENTICATED, an expression, a permission of a voter) names no role,
     * and anything but IS_AUTHENTICATED may deny. A route let in by its security no firewall takes is an error: the
     * document would call it open.
     *
     * @param list<string> $errors
     */
    private function access(Route $route, ReflectionFunctionAbstract $controller, string $name, array &$errors): ?Access
    {
        try {
            $rule = $this->rules->of($route, $name, self::paths($route));
        } catch (LogicException $exception) {
            $errors[] = $exception->getMessage();

            return null;
        }

        $granted = array_map(
            static fn(ReflectionAttribute $attribute): mixed => $attribute->newInstance()->attribute,
            $controller instanceof ReflectionMethod
                ? [...$controller->getDeclaringClass()->getAttributes(IsGranted::class), ...$controller->getAttributes(IsGranted::class)]
                : $controller->getAttributes(IsGranted::class),
        );
        $granted = array_filter($granted, static fn(mixed $attribute): bool => $attribute !== 'PUBLIC_ACCESS');
        $rule = array_filter($rule ?? [], static fn(mixed $attribute): bool => $attribute !== 'PUBLIC_ACCESS');

        if ($granted === [] && $rule === []) {
            return null;
        }

        $roles = self::roles($granted);
        // a rule of roles only: each is a way in; any other attribute lets in by no role
        $ways = array_filter($rule, static fn(mixed $attribute): bool => self::roles([$attribute]) === []) === [] ? self::roles($rule) : [];
        $mayDeny = false;

        foreach ([...$granted, ...$rule] as $attribute) {
            $mayDeny = $mayDeny || !\is_string($attribute) || !(str_starts_with($attribute, 'ROLE_') || str_starts_with($attribute, 'IS_AUTHENTICATED'));
        }

        foreach ($this->firewalls as $pattern => $scheme) {
            if (preg_match('{' . $pattern . '}', $route->getPath()) === 1) {
                return new Access(
                    $ways === []
                        ? [new Requirement($scheme, $roles)]
                        : array_map(static fn(string $way): Requirement => new Requirement($scheme, array_values(array_unique([$way, ...$roles]))), $ways),
                    $mayDeny,
                );
            }
        }

        $errors[] = \sprintf('The route %s is let in by its security (access_control, #[IsGranted]), and no firewall given takes its path %s: give the firewall its security scheme.', $name, $route->getPath());

        return null;
    }

    /**
     * What access_control lets in from addresses inside, in words: none of a route its rule is an error of.
     *
     * @return list<string>
     */
    private function inside(Route $route, string $name): array
    {
        try {
            return $this->rules->inside($route, $name, self::paths($route));
        } catch (LogicException) {
            return [];
        }
    }

    /**
     * The roles among attributes of security, each once.
     *
     * @param array<mixed> $attributes
     *
     * @return list<string>
     */
    private static function roles(array $attributes): array
    {
        $roles = [];

        foreach ($attributes as $attribute) {
            if (\is_string($attribute) && str_starts_with($attribute, 'ROLE_')) {
                $roles[] = $attribute;
            }
        }

        return array_values(array_unique($roles));
    }
}
