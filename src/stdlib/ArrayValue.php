<?php

declare(strict_types=1);

namespace Jield\Stdlib;

/** Normalize input using PHP array cast semantics, preserving keys and object properties. */
final class ArrayValue
{
    /** @return array<array-key, mixed> */
    public static function from(mixed $value): array
    {
        // Preserve native casts, including custom object behavior such as ArrayObject storage.
        // @mago-expect analysis:invalid-type-cast
        return (array) $value;
    }
}
