<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures;

use EugeneErg\Assert\Assert;
use EugeneErg\Assert\Rule;

final class Rules
{
    public static function email(): Rule
    {
        return Assert::that(Assert::value())->email();
    }

    public static function named(): Rule
    {
        return Assert::key('name')->isString();
    }

    public static function nothing(): string
    {
        return 'not a rule';
    }
}
