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
 * rule that tells the requests asked apart is an error: the document cannot say which of them a caller makes. A rule
 * of the addresses of a network inside is no part of the security of the document, which has no way to say who calls
 * from where: inside() puts it in words for its description.
 *
 * @internal
 */
final readonly class AccessRules
{
    /** the address a caller of the document calls from: a public one (of TEST-NET-3, kept for documentation) */
    private const string OUTSIDE = '203.0.113.9';

    /** addresses of networks inside: of the machine itself, and the private ones of IPv4 and IPv6 */
    private const array INSIDE = ['127.0.0.1', '10.0.0.1', '172.16.0.1', '192.168.0.1', '::1', 'fd00::1'];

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

        $rules = $this->probe($this->map, $route, $name, $paths, self::OUTSIDE);

        if (\count($rules) > 1) {
            throw new LogicException(\sprintf('The access_control of the route %s depends on the host, the scheme, the path or the method it is called by: the document cannot say who is let in. Give it one rule, or #[IsGranted] on its controller and a rule of PUBLIC_ACCESS.', $name));
        }

        return array_values($rules)[0] ?? null;
    }

    /**
     * What access_control lets in from the addresses of a network inside, where it is not what a caller from outside
     * meets: a sentence each, for the description of the operation. OpenAPI has no way to say who calls from where.
     *
     * @param list<string> $paths
     *
     * @return list<string>
     *
     * @throws LogicException a path no request can be made of
     */
    public function inside(Route $route, string $name, array $paths): array
    {
        if ($this->map === null) {
            return [];
        }

        $outside = $this->probe($this->map, $route, $name, $paths, self::OUTSIDE);
        $found = [];

        foreach (self::INSIDE as $ip) {
            $rules = $this->probe($this->map, $route, $name, $paths, $ip);

            if ($rules !== $outside) {
                $found[\count($rules) === 1 ? self::who(array_values($rules)[0]) : 'access_control lets in as the host, the scheme, the path or the method is'][] = $ip;
            }
        }

        $sentences = [];

        foreach ($found as $who => $ips) {
            $sentences[] = \sprintf('Called from an address inside (%s): %s.', implode(', ', $ips), $who);
        }

        return $sentences;
    }

    /**
     * The attributes of the first rule that takes each request of the route from an address, each different once.
     *
     * @param list<string> $paths
     *
     * @return array<string, null|list<mixed>>
     *
     * @throws LogicException a path no request can be made of
     */
    private function probe(AccessMapInterface $map, Route $route, string $name, array $paths, string $ip): array
    {
        $rules = [];
        $hosts = $route->getHost() !== '' ? [self::concrete($route, $route->getHost(), $name)] : ($this->hosts === [] ? ['localhost'] : $this->hosts);

        foreach ($paths as $path) {
            $uri = self::concrete($route, $path, $name);

            foreach ($route->getMethods() as $method) {
                foreach ($hosts as $host) {
                    foreach (['http', 'https'] as $scheme) {
                        $request = Request::create($scheme . '://' . $host . $uri, $method, server: ['REMOTE_ADDR' => $ip]);
                        $request->attributes->set('_route', $name);

                        /** @var null|list<mixed> $attributes as the access map gives them */
                        [$attributes] = $map->getPatterns($request);
                        // by what they are: an expression of the rule is an object of its text
                        $rules[serialize($attributes)] = $attributes;
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * Who a rule lets in, in words.
     *
     * @param null|list<mixed> $attributes
     */
    private static function who(?array $attributes): string
    {
        if ($attributes === null) {
            return 'no rule of access_control takes it';
        }

        $attributes = array_filter($attributes, static fn(mixed $attribute): bool => $attribute !== 'PUBLIC_ACCESS');

        if ($attributes === []) {
            return 'access_control lets in anyone';
        }

        $words = array_map(static fn(mixed $attribute): string => \is_string($attribute) ? $attribute : 'an expression', $attributes);

        return 'access_control lets in a caller of ' . implode(' or ', $words);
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
