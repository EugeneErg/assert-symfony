<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\OpenApi;

use LogicException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Route;
use Symfony\Component\Security\Http\AccessMapInterface;

/**
 * The access_control of security.yaml for a route: the attributes of the first rule that takes its requests, asked
 * of the access map of Symfony itself, so a rule matches as it does at run time. The document is for a caller of the
 * API from outside: a route is asked by a request from a public address, of each of its paths and methods, by http
 * and by https, on each host it is called by (its own, or those of the servers of the document; any, of none). A
 * rule of an address of the network inside lets in nobody of the document, and one that tells the requests asked
 * apart is an error: the document cannot say which of them a caller makes.
 *
 * @internal
 */
final readonly class AccessRules
{
    /** the address a caller of the document calls from: a public one (of TEST-NET-3, kept for documentation) */
    private const string OUTSIDE = '203.0.113.9';

    /** what a variable of a path may be in a request asked: the first its pattern takes */
    private const array SAMPLES = ['1', 'a', 'a1', '00000000-0000-0000-0000-000000000000', 'A', 'a-1', '2026-01-01'];

    /**
     * @param list<string> $hosts the hosts of the servers of the document
     */
    public function __construct(private ?AccessMapInterface $map = null, private array $hosts = []) {}

    /**
     * The attributes of the rule of the route, null of none (or no security).
     *
     * @param list<string> $paths the paths of the route, its optional variables left out one by one
     *
     * @return null|list<mixed>
     *
     * @throws LogicException a route whose rule depends on who calls it from where, or a path no request can be made of
     */
    public function of(Route $route, string $name, array $paths): ?array
    {
        if ($this->map === null) {
            return null;
        }

        $rules = [];
        $hosts = $route->getHost() !== '' ? [self::concrete($route, $route->getHost(), $name)] : ($this->hosts === [] ? ['localhost'] : $this->hosts);

        foreach ($paths as $path) {
            $uri = self::concrete($route, $path, $name);

            foreach ($route->getMethods() as $method) {
                foreach ($hosts as $host) {
                    foreach (['http', 'https'] as $scheme) {
                        $request = Request::create($scheme . '://' . $host . $uri, $method, server: ['REMOTE_ADDR' => self::OUTSIDE]);
                        $request->attributes->set('_route', $name);

                        /** @var null|list<mixed> $attributes as the access map gives them */
                        [$attributes] = $this->map->getPatterns($request);
                        // by what they are: an expression of the rule is an object of its text
                        $rules[serialize($attributes)] = $attributes;
                    }
                }
            }
        }

        if (\count($rules) > 1) {
            throw new LogicException(\sprintf('The access_control of the route %s depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.', $name));
        }

        return array_values($rules)[0] ?? null;
    }

    /**
     * The path (or host) with a value its pattern takes for each variable.
     *
     * @throws LogicException a variable no sample fits
     */
    private static function concrete(Route $route, string $pattern, string $name): string
    {
        return (string) preg_replace_callback('{\{!?(\w+)\}}', static function (array $match) use ($route, $name): string {
            $requirement = $route->getRequirement($match[1]) ?? '[^/]+';

            foreach (self::SAMPLES as $sample) {
                if (preg_match('{^(?:' . $requirement . ')$}', $sample) === 1) {
                    return $sample;
                }
            }

            throw new LogicException(\sprintf('The route %s has {%s} of %s, which no value of a request asked takes: give it one of %s, or let access_control not tell its paths apart.', $name, $match[1], $requirement, implode(', ', self::SAMPLES)));
        }, $pattern);
    }
}
