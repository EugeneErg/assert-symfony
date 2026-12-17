<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsRequests;
use Override;
use Symfony\Component\HttpFoundation\Request;

/**
 * A request of Symfony as an Input of eugene-erg/assert-http: the parameters of its route ("_route_params") are
 * the segments of the path, a form is as Symfony parsed it with its files, any other body is read by its decoder.
 *
 * @implements ReadsRequests<Request>
 */
final readonly class RequestReader implements ReadsRequests
{
    public function __construct(private Decoders $decoders = new Decoders()) {}

    /**
     * @param Request                  $request
     * @param array<array-key, string> $path    the segments of the path; the parameters of the route when none are given
     */
    #[Override]
    public function read(object $request, array $path = []): Input
    {
        $type = $request->headers->get('Content-Type') ?? '';
        $files = $request->files->all();
        $content = Decoders::parsed($type) ? null : $this->decoders->read($request->getContent(), $type);
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = array_filter($values, \is_string(...));
        }

        return new Input(
            $path === [] ? array_filter((array) $request->attributes->get('_route_params', []), \is_string(...)) : $path,
            $request->server->getString('QUERY_STRING'),
            $headers,
            array_filter($request->cookies->all(), \is_string(...)),
            $content === null ? array_replace_recursive($request->request->all(), $files) : $content->data,
            $content === null || $content->textual,
            $files,
        );
    }

    #[Override]
    public function consumes(): array
    {
        return $this->decoders->consumed();
    }
}
