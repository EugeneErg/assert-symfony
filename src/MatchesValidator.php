<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Rule;
use LogicException;
use Override;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Component\Validator\Exception\UnexpectedValueException;

/**
 * Checks a value by the rule of Matches; each violation lies at its own path below the value, with the code of
 * Assert and the violation itself as its cause.
 */
final class MatchesValidator extends ConstraintValidator
{
    #[Override]
    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof Matches) {
            throw new UnexpectedTypeException($constraint, Matches::class);
        }

        $rule = self::rule($constraint, $value);
        // a field of a form is named by the form; a property by itself
        $object = $this->context->getObject();
        $name = $object instanceof FormInterface ? $object->getName() : $this->context->getPropertyName();

        // a property: checked as the element of an array at its name, so the messages name it, "email must be ..."
        $violations = $name === null || $name === ''
            ? $rule->violations($value)
            : Assert::each(Assert::value(), $rule)->violations([$name => $value]);

        foreach ($violations as $violation) {
            $path = $name === null || $name === '' ? $violation->path : \array_slice($violation->path, 1);

            $this->context->buildViolation($violation->message)
                ->atPath(Paths::of($value, $path))
                ->setCode($violation->code)
                ->setCause($violation)
                ->addViolation()
            ;
        }
    }

    private static function rule(Matches $constraint, mixed $value): Rule
    {
        if ($constraint->rule instanceof Rule) {
            return $constraint->rule;
        }

        if ($constraint->rule !== null) {
            $factory = $constraint->rule;
            $rule = \is_callable($factory) ? $factory() : null;

            return $rule instanceof Rule ? $rule : throw new LogicException(\sprintf('%s::%s() makes no rule.', ...$factory));
        }

        return \is_object($value) ? Assert::attributes($value::class) : throw new UnexpectedValueException($value, 'object');
    }
}
