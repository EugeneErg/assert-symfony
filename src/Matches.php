<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use Attribute;
use EugeneErg\Assert\Rule;
use Override;
use Symfony\Component\Validator\Constraint;

/**
 * A rule of eugene-erg/assert as a constraint of Symfony. On a class, with no rule: the attributes of Assert on
 * its properties. On a property, a rule an attribute can name: the static method that makes it. In code and in
 * the options of a form field, the rule itself.
 *
 *     #[Matches]                                       // the class by the attributes of Assert
 *     final class Order { ... }
 *
 *     #[Matches([OrderRules::class, 'email'])]         // OrderRules::email(): Rule
 *     public string $email;
 *
 *     $builder->add('email', EmailType::class, ['constraints' => [new Matches(Assert::that(Assert::value())->email())]]);
 */
#[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_PROPERTY | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
final class Matches extends Constraint
{
    /**
     * @param null|array{class-string, string}|Rule $rule   the rule; the static method that makes it; null: the
     *                                                      attributes of the class of the value
     * @param null|list<string>                     $groups
     */
    public function __construct(
        public array|Rule|null $rule = null,
        ?array $groups = null,
        mixed $payload = null,
    ) {
        parent::__construct(null, $groups, $payload);
    }

    #[Override]
    public function getTargets(): array
    {
        return [self::CLASS_CONSTRAINT, self::PROPERTY_CONSTRAINT];
    }
}
