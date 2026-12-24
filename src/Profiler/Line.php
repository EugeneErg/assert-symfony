<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

/**
 * A line of the application.
 *
 * @internal
 */
final readonly class Line
{
    public function __construct(public string $file, public int $line) {}
}
