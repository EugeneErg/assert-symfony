<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

use EugeneErg\AssertHttp\Decoders;
use EugeneErg\AssertHttp\Input;
use EugeneErg\AssertHttp\ReadsResponses;
use EugeneErg\AssertHttp\UnreadableInput;
use Override;
use Symfony\Contracts\HttpClient\Exception\HttpExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * A response of Symfony HttpClient as an Input of eugene-erg/assert-http, whatever its status: the rules tell what
 * is wrong with it, not the client.
 *
 * @implements ReadsResponses<ResponseInterface>
 */
final readonly class ClientResponseReader implements ReadsResponses
{
    public function __construct(private Decoders $decoders = new Decoders()) {}

    /**
     * @param ResponseInterface $response
     *
     * @throws UnreadableInput             a body not in the format of its Content-Type
     * @throws TransportExceptionInterface the response did not come
     * @throws HttpExceptionInterface      never, as the status is not checked: the contracts declare it
     */
    #[Override]
    public function read(object $response): Input
    {
        $headers = $response->getHeaders(false);
        $content = $this->decoders->read($response->getContent(false), implode(',', $headers['content-type'] ?? []));

        return new Input(headers: $headers, body: $content->data, textual: $content->textual);
    }
}
