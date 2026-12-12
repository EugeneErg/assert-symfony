<?php

declare(strict_types=1);

namespace EugeneErg\AssertSymfony;

use ArrayAccess;

/**
 * A path of Assert as a property path of Symfony: a key of an array in brackets, a property of an object after
 * a dot, as the property accessor reads them: "[lines][1][qty]", "lines[1].qty".
 *
 * @internal
 */
final class Paths
{
    private function __construct() {}

    /**
     * @param list<int|string> $path
     */
    public static function of(mixed $value, array $path): string
    {
        $property = '';

        foreach ($path as $key) {
            if (\is_object($value) && !$value instanceof ArrayAccess) {
                $property .= ($property === '' ? '' : '.') . $key;
                $value = get_object_vars($value)[$key] ?? null;
            } else {
                $property .= '[' . $key . ']';
                $value = \is_array($value) ? $value[$key] ?? null : null;
            }
        }

        return $property;
    }
}
