<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\AssertHttp\Attributes\Status;
use Symfony\Component\HttpFoundation\Response;

/**
 * A controller of return types: its answers are what it returns.
 */
final class TypedController
{
    /**
     * @throws Missing|Taken
     * @throws Unknown
     */
    public function show(): Line
    {
        return new Line('A', 1);
    }

    #[Status(201)]
    public function create(): Line
    {
        return new Line('A', 1);
    }

    public function delete(): void {}

    public function legacy(bool $found = false): ?Response
    {
        return $found ? new Response() : null;
    }

    public function __invoke(): Line
    {
        return new Line('A', 1);
    }
}
