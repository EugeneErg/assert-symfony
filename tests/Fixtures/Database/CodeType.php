<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony\Tests\Fixtures\Database;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\Exception\ValueNotConvertible;
use Doctrine\DBAL\Types\StringType;
use Override;

/**
 * A type that does not take every string, as that of a UUID.
 */
final class CodeType extends StringType
{
    #[Override]
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): mixed
    {
        return \is_string($value) && ctype_alpha($value) ? $value : throw ValueNotConvertible::new($value, 'code');
    }
}
