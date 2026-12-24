<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Profiler;

use EugeneErg\Assert\Compiled;
use EugeneErg\Assert\Rule;
use EugeneErg\Assert\Rules\AllOf;
use EugeneErg\Assert\Rules\AnyOf;
use EugeneErg\Assert\Rules\Each;
use EugeneErg\Assert\Rules\Nested;
use EugeneErg\Assert\Rules\Not;
use EugeneErg\Assert\Rules\Predicate;
use ReflectionClass;

/**
 * A rule in a few words: "App\Order", "all(type, email)", "each(uuid)".
 *
 * @internal
 */
final class Names
{
    private function __construct() {}

    public static function of(Rule $rule): string
    {
        return match (true) {
            $rule instanceof Nested => $rule->class,
            $rule instanceof Predicate => $rule->code,
            $rule instanceof Compiled => self::of($rule->rule),
            $rule instanceof Not => 'not(' . self::of($rule->rule) . ')',
            $rule instanceof Each => ($rule->some ? 'some(' : 'each(') . self::of($rule->rule) . ')',
            $rule instanceof AllOf => 'all(' . self::list($rule->rules) . ')',
            $rule instanceof AnyOf => 'any(' . self::list($rule->rules) . ')',
            default => lcfirst((new ReflectionClass($rule))->getShortName()),
        };
    }

    /**
     * @param list<Rule> $rules
     */
    private static function list(array $rules): string
    {
        return implode(', ', array_map(self::of(...), $rules));
    }
}
