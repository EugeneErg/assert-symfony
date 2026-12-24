<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

use EugeneErg\Assert\Check;
use EugeneErg\Assert\Violation;
use Override;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\DataCollector\DataCollector;
use Symfony\Component\HttpKernel\DataCollector\LateDataCollectorInterface;
use Symfony\Component\VarDumper\Cloner\Data;
use Throwable;

/**
 * What the panel "Assert" of the profiler shows: which checks were made and where, how long they took, what failed.
 *
 * @phpstan-type Failure array{data: Data, violations: list<array{message: string, code: string}>}
 * @phpstan-type Called array{name: string, file: null|string, line: null|int, checks: int, failed: int, milliseconds: float, failures: list<Failure>}
 *
 * @internal
 */
final class ChecksCollector extends DataCollector implements LateDataCollectorInterface
{
    public const string NAME = 'assert';

    public function __construct(private readonly Checks $made)
    {
        $this->data = ['rows' => []];
    }

    #[Override]
    public function collect(Request $request, Response $response, ?Throwable $exception = null): void
    {
        // all at once when the response is sent: what is checked after it counts too
    }

    #[Override]
    public function lateCollect(): void
    {
        $this->data = ['rows' => array_map($this->row(...), $this->made->rows())];
    }

    #[Override]
    public function reset(): void
    {
        $this->data = ['rows' => []];
        $this->made->reset();
    }

    #[Override]
    public function getName(): string
    {
        return self::NAME;
    }

    /**
     * @return list<Called>
     */
    public function getRows(): array
    {
        /** @var array{rows: list<Called>} $data as lateCollect() makes it */
        $data = $this->data;

        return $data['rows'];
    }

    public function getChecks(): int
    {
        return array_sum(array_column($this->getRows(), 'checks'));
    }

    public function getFailed(): int
    {
        return array_sum(array_column($this->getRows(), 'failed'));
    }

    public function getMilliseconds(): float
    {
        return array_sum(array_column($this->getRows(), 'milliseconds'));
    }

    /**
     * @return Called
     */
    private function row(Row $row): array
    {
        return [
            'name' => $row->name,
            'file' => $row->caller?->file,
            'line' => $row->caller?->line,
            'checks' => $row->checks,
            'failed' => $row->failed,
            'milliseconds' => $row->milliseconds,
            'failures' => array_map($this->failure(...), $row->failures),
        ];
    }

    /**
     * @return Failure
     */
    private function failure(Check $check): array
    {
        return [
            'data' => $this->cloneVar($check->data),
            'violations' => array_map(static fn(Violation $violation): array => ['message' => $violation->message, 'code' => $violation->code], $check->violations),
        ];
    }
}
