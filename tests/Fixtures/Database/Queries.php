<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Counts the queries Doctrine makes.
 */
final class Queries extends AbstractLogger
{
    public int $count = 0;

    /**
     * @param mixed                   $level
     * @param array<array-key, mixed> $context
     */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->count += str_starts_with((string) $message, 'Executing') ? 1 : 0;
    }
}
