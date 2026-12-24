<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

/**
 * The line of the application a check comes from: the nearest one in its directory that is neither a library nor
 * made by Symfony in the cache.
 *
 * @internal
 */
final readonly class Caller
{
    /**
     * @param string       $project the directory of the application
     * @param list<string> $others  directories within it with code that is not its own
     */
    public function __construct(private string $project, private array $others) {}

    /**
     * @param list<array{file?: string, line?: int, ...}> $trace
     *
     * @return null|Line null when Symfony itself asks: for an argument of a controller, there is no line that calls
     */
    public function find(array $trace): ?Line
    {
        // the last is public/index.php or bin/console: every check comes from there
        foreach (\array_slice($trace, 0, -1) as $frame) {
            if (isset($frame['file'], $frame['line']) && $this->isOwn($frame['file'])) {
                return new Line($frame['file'], $frame['line']);
            }
        }

        return null;
    }

    private function isOwn(string $file): bool
    {
        return self::isIn($file, $this->project) && array_filter($this->others, static fn(string $other): bool => self::isIn($file, $other)) === [];
    }

    private static function isIn(string $file, string $directory): bool
    {
        return str_starts_with($file, rtrim($directory, '/\\') . \DIRECTORY_SEPARATOR);
    }
}
