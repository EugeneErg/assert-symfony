<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use Closure;
use EugeneErg\Assert\Violation;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Violations of Assert as those of Symfony, at property paths of the data checked.
 *
 *     $order = Assert::hydrate(Order::class, $request->toArray(), Violations::exception($request->toArray()));
 *     // a failure is ValidationFailedException, as the validator of Symfony and its #[MapRequestPayload] throw
 */
final class Violations
{
    private function __construct() {}

    /**
     * @param list<Violation> $violations
     * @param mixed           $root       the data checked, for the paths and the invalid values
     */
    public static function list(array $violations, mixed $root = null): ConstraintViolationList
    {
        $list = new ConstraintViolationList();

        foreach ($violations as $violation) {
            $list->add(new ConstraintViolation(
                $violation->message,
                $violation->template,
                $violation->arguments,
                $root,
                Paths::of($root, $violation->path),
                $violation->parameters['value'] ?? null,
                code: $violation->code,
                cause: $violation,
            ));
        }

        return $list;
    }

    /**
     * What assert() and Assert::hydrate() take to throw ValidationFailedException.
     *
     * @param mixed $root the data checked
     *
     * @return Closure(non-empty-list<Violation>): ValidationFailedException
     */
    public static function exception(mixed $root = null): Closure
    {
        return static fn(array $violations): ValidationFailedException => new ValidationFailedException($root, self::list($violations, $root));
    }
}
