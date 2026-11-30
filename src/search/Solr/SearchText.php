<?php

declare(strict_types=1);

namespace Jield\Search\Solr;

use InvalidArgumentException;
use Solarium\Core\Query\Helper;

/** @internal */
final class SearchText
{
    // Each token has an optional sign and either a phrase or a word.
    private const string TOKEN = <<<'REGEX'
        ~([+-])?(?:"((?:[^"\\]|\\["\\+-]?+)*+)"?|((?:[^"\\ ]|\\["\\+-]?+)++))~u
        REGEX;

    public static function parse(?string $text): string
    {
        $normalized = preg_replace('/[\s\p{Z}\p{Cc}]+/u', ' ', $text ?? '');
        if ($normalized === null) {
            throw new InvalidArgumentException('Search text must be valid UTF-8.');
        }

        $text = trim($normalized);
        if (in_array($text, ['', '*', '*:*'], true)) {
            return '*:*';
        }

        $tokens = [];
        if (preg_match_all(self::TOKEN, $text, $tokens, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL) === false) {
            throw new InvalidArgumentException('Search text could not be parsed.');
        }

        return self::compile($tokens);
    }

    /** @param list<array<array-key, string|null>> $tokens */
    private static function compile(array $tokens): string
    {
        $helper = new Helper();
        $clauses = [];
        $hasPositiveClause = false;

        foreach ($tokens as [$clause, $sign, $phrase, $word]) {
            $value = trim($phrase ?? $word ?? '');
            if ($value === '' || $clause === '+' || $clause === '-') {
                continue;
            }

            $value = strtr($value, ['\\"' => '"', '\\\\' => '\\', '\\+' => '+', '\\-' => '-']);
            $literal = $phrase !== null || in_array($value, ['AND', 'OR', 'NOT', 'TO'], true)
                ? $helper->escapePhrase($value)
                : addcslashes($value, '\\+-&|!(){}[]^"~*?:/');

            $clauses[] = ($sign ?? '') . $literal;
            $hasPositiveClause = $hasPositiveClause || $sign !== '-';
        }

        if (!$hasPositiveClause) {
            array_unshift($clauses, '*:*');
        }

        return implode(' ', $clauses);
    }
}
