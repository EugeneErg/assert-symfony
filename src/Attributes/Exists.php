<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Attributes;

use Attribute;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Expressions\Expression;
use EugeneErg\Assert\Lookup\Search;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertSymfony\Database\Entities;
use Override;

/**
 * An entity has the value: the database is asked once about all the values of the data, and only when the rest holds.
 *
 *     #[Exists(User::class)]                                                   // its id
 *     #[Exists(Product::class, 'sku', with: ['shop' => new A\Field('shopId'), 'archived' => false])]
 *     #[A\Each(new Exists(Tag::class))]                                        // each of a list
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final readonly class Exists extends Constraint
{
    private Search $search;

    /**
     * @param class-string                              $entity
     * @param string                                    $field  of the entity; an association stands for its identifier
     * @param array<string, null|bool|Field|int|string> $with   other fields of the entity, with what they hold
     */
    public function __construct(string $entity, string $field = 'id', array $with = [])
    {
        $this->search = new Search(new Entities($entity), $field, $with);
    }

    #[Override]
    public function rule(Expression $subject): Rule
    {
        return $this->search->rule($subject, 'refer to an existing record');
    }
}
