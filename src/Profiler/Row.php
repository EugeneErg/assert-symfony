<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

use EugeneErg\Assert\Check;

/**
 * The checks of one rule made at one line of the application.
 *
 * @internal
 */
final class Row
{
    /** how many failed checks are kept with their data: the first ones tell what is wrong */
    public const int KEPT = 10;

    public int $checks = 0;

    public int $failed = 0;

    public float $milliseconds = 0;

    /** @var list<Check> */
    public array $failures = [];

    public function __construct(public readonly string $name, public readonly ?Line $caller) {}

    public function add(Check $check): void
    {
        ++$this->checks;
        $this->milliseconds += $check->milliseconds;

        if ($check->violations === []) {
            return;
        }

        ++$this->failed;

        if ($this->failed <= self::KEPT) {
            $this->failures[] = $check;
        }
    }
}
