<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Attributes;

use Attribute;
use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Attributes\Constraint;
use EugeneErg\Assert\Attributes\Field;
use EugeneErg\Assert\Expressions\Expression;
use EugeneErg\Assert\Lookup\Search;
use EugeneErg\Assert\Rule;
use EugeneErg\AssertSymfony\Database\Entities;
use Override;

/**
 * No entity has the value, as the database compares: it is asked once about all the values of the data, and only when
 * the rest holds. Of two requests at a time both may find it free: keep the unique index of the table too.
 *
 *     #[Unique(User::class, 'email')]
 *     #[Unique(User::class, 'email', except: new A\Field('id'))]                // but the user of $id, being changed
 *     #[Unique(Page::class, 'slug', with: ['site' => new A\Field('siteId')])]
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER | Attribute::IS_REPEATABLE)]
final readonly class Unique extends Constraint
{
    private Search $search;

    /**
     * @param class-string                              $entity
     * @param string                                    $field  of the entity; an association stands for its identifier
     * @param null|Field                                $except the property with the identifier of the entity being changed; null in it leaves out none
     * @param array<string, null|bool|Field|int|string> $with   other fields the value is unique with, and what they hold
     */
    public function __construct(string $entity, string $field, ?Field $except = null, array $with = [])
    {
        $this->search = new Search(new Entities($entity), $field, $with, $except);
    }

    #[Override]
    public function rule(Expression $subject): Rule
    {
        return Assert::not($this->search->rule($subject, 'be taken'));
    }
}
