<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

use InvalidArgumentException;

/** @internal */
final class FieldName
{
    public static function validate(string $field): string
    {
        if (preg_match('/\A[A-Za-z_][A-Za-z0-9_.-]*\z/', $field) !== 1) {
            throw new InvalidArgumentException('Expected a Solr schema field name.');
        }

        return $field;
    }
}
