<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Encoder;
use EugeneErg\AssertHttp\Formats\Json;
use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\WritesRequests;
use Override;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * An Output of eugene-erg/assert-http sent by Symfony HttpClient to an API you call: the request is its response,
 * which waits for the API only when read.
 *
 * @implements WritesRequests<ResponseInterface>
 */
final readonly class ClientRequestWriter implements WritesRequests
{
    public function __construct(
        private HttpClientInterface $client,
        private Encoder $encoder = new Json(),
    ) {}

    /**
     * @throws TransportExceptionInterface the request could not be sent
     */
    #[Override]
    public function write(Output $output, string $method, string $template): ResponseInterface
    {
        $content = $output->content($this->encoder);

        return $this->client->request($method, $output->uri($template), ['headers' => $output->requestHeaders($this->encoder)] + ($content === null ? [] : ['body' => $content]));
    }
}
