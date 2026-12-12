<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Http;

/**
 * What a controller returns to answer with an object: written by the attributes of its class into the response,
 * with the status given.
 *
 *     return new Reply($order, 201);
 */
final readonly class Reply
{
    public function __construct(
        public object $data,
        public int $status = 200,
    ) {}
}
