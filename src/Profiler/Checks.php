<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

use EugeneErg\Assert\Check;
use EugeneErg\Assert\Observer;
use Override;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The checks of a request, for the panel of the profiler: those of one rule made at one line are one row, however
 * many there are, so the import of a million lines in debug keeps a row and not a million.
 *
 * @internal
 */
final class Checks implements Observer, ResetInterface
{
    /** @var array<string, Row> */
    private array $rows = [];

    /** the observer set before this one: it goes on being told */
    public ?Observer $before = null;

    public function __construct(private readonly Caller $caller) {}

    #[Override]
    public function checked(Check $check): void
    {
        $caller = $this->caller->find(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS));
        $name = Names::of($check->rule);
        $row = $this->rows["{$name} {$caller?->file}:{$caller?->line}"] ??= new Row($name, $caller);
        $row->add($check);
        $this->before?->checked($check);
    }

    /**
     * @return list<Row> in the order they were first made
     */
    public function rows(): array
    {
        return array_values($this->rows);
    }

    #[Override]
    public function reset(): void
    {
        $this->rows = [];
    }
}
