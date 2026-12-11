<?php

declare(strict_types=1);

namespace Jield\Migration;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

final class TwigViewHelperMigration
{
    // Match balanced expressions without reading delimiters inside strings, maps or comments.
    private const string EXPRESSIONS = <<<'REGEX'
        (?(DEFINE)
            (?<string> '(?: \\. | [^'\\] )*+' | "(?: \\. | \#(?&map) | (?!\#\{)[^"\\] )*+" )
            (?<comment> \#[^\r\n]* )
            (?<atom> (?&string) | (?&comment) | (?&group) )
            (?<group>
                \( (?&items) \) | \[ (?&items) \] | (?&map)
            )
            (?<map> \{ (?&items) \} )
            (?<items> (?: (?&atom) | [^()[\]{}'"\#]++ )* )
        )
        REGEX;

    private const string TEMPLATE = '@' . self::EXPRESSIONS . <<<'REGEX'
        (?<skip>
            \{\# .*? \#\}
            | \{%[-~]? \s* verbatim \s* [-~]?%\} .*? \{%[-~]? \s* endverbatim \s* [-~]?%\}
        )
        | (?<open> \{ (?:(?<output>\{)|%) [-~]? )
            (?<code> (?: (?&atom) | (?:(?![-~]? (?(output) \}\} | %\})) [^()[\]{}'"\#])++ )*+ )
            (?<close> [-~]? (?(output) \}\} | %\}) )
        @xs
        REGEX;

    private const string TOKEN = '~' . self::EXPRESSIONS
        . '\G(?:(?&atom)|\s+|[a-zA-Z_\x80-\xff][a-zA-Z_0-9\x80-\xff]*|\?\.|[^()[\]{}\'"\#])~xs';

    /** @return array{string, list<int>} */
    public function migrate(string $source): array
    {
        $review = [];
        $result = preg_replace_callback(
            self::TEMPLATE,
            function (array $match) use ($source, &$review): string {
                if ($match['skip'][0] !== '') {
                    return $match[0][0];
                }

                [$code, $offset] = $match['code'];
                $needsReview = false;
                $updated = $this->rewrite($code, $needsReview);
                if ($needsReview) {
                    $review[] = substr_count(substr($source, 0, $offset), "\n") + 1;
                }

                return $match['open'][0] . $updated . $match['close'][0];
            },
            $source,
            flags: PREG_OFFSET_CAPTURE,
        );
        if ($result === null) {
            throw new RuntimeException('Could not scan Twig source (' . preg_last_error_msg() . ')');
        }

        return [$result, $review];
    }

    private function rewrite(string $code, bool &$needsReview): string
    {
        if (preg_match('/\b(?:headLink|headScript|inlineScript)\b/', $code) !== 1) {
            return $code;
        }

        $tokens = $this->tokens($code);
        foreach ($tokens as &$token) {
            if (str_contains('([{', $token[0])) {
                $token = $token[0] . $this->rewrite(substr($token, 1, -1), $needsReview) . $token[-1];
            }
        }
        unset($token);

        $indices = array_keys(array_filter($tokens, static fn (string $token): bool => trim($token) !== ''));
        for ($index = count($indices) - 2; $index >= 0; --$index) {
            $start = $indices[$index];
            $helper = $tokens[$start];
            if (!in_array($helper, ['headLink', 'headScript', 'inlineScript'], true)
                || ($index > 0 && in_array($tokens[$indices[$index - 1]], ['.', '?.', '|', 'macro'], true))
            ) {
                continue;
            }

            $end = $indices[$index + 1];
            $invocation = $tokens[$end];
            if ($invocation[0] !== '(') {
                continue;
            }

            $arguments = $this->arguments($invocation);
            if ($arguments === null) {
                $needsReview = true;
                continue;
            }

            if ($arguments !== []) {
                $replacement = $this->invocation($helper, $arguments);
                if ($replacement === false) {
                    $needsReview = true;
                    continue;
                }
                if ($replacement !== null) {
                    $this->replace($tokens, $start, $end, $replacement);
                }
            }

            for ($chain = $index + 2; isset($indices[$chain + 2]); $chain += 3) {
                $methodIndex = $indices[$chain + 1];
                $end = $indices[$chain + 2];
                if (!in_array($tokens[$indices[$chain]], ['.', '?.'], true) || !str_starts_with($tokens[$end], '(')) {
                    break;
                }

                $method = $tokens[$methodIndex];
                $arguments = $this->arguments($tokens[$end]);
                $replacement = $arguments === null ? false : $this->method($helper, $method, $arguments);
                if ($replacement === false) {
                    $needsReview = true;
                    break;
                }
                if ($replacement !== null) {
                    $this->replace($tokens, $methodIndex, $end, $replacement);
                }

                if (preg_match('/^(append|prepend|set)(Stylesheet|Alternate|Prev|Next|File|Script|Indent|Separator)?$/', $method) !== 1) {
                    break;
                }
            }
        }

        return implode('', $tokens);
    }

    /** @param list<string> $tokens */
    private function replace(array &$tokens, int $start, int $end, string $value): void
    {
        $tokens[$start] = $value;
        for ($index = $start + 1; $index <= $end; ++$index) {
            $tokens[$index] = '';
        }
    }

    /** @return list<string> */
    private function tokens(string $source): array
    {
        $matched = preg_match_all(self::TOKEN, $source, $matches);
        if ($matched === false || implode('', $matches[0]) !== $source) {
            throw new RuntimeException('Could not tokenize Twig expression');
        }

        return $matches[0];
    }

    /** @return list<string>|null */
    private function arguments(string $group): ?array
    {
        $arguments = [];
        $current = '';
        foreach ($this->tokens(substr($group, 1, -1)) as $token) {
            if ($token[0] === '#') {
                return null;
            }

            if ($token === ',') {
                $arguments[] = trim($current);
                $current = '';
            } else {
                $current .= $token;
            }
        }
        if (trim($current) !== '') {
            $arguments[] = trim($current);
        }

        return $arguments;
    }

    /** @param list<string> $args */
    private function invocation(string $helper, array $args): string|false|null
    {
        if ($helper === 'headLink') {
            if (count($args) === 1) {
                return null;
            }
            $position = $this->position($args[1]);
            if (count($args) !== 2 || $position === null) {
                return false;
            }

            if ($args[0] === 'null') {
                return 'headLink()';
            }

            return $this->isGroup($args[0], '{') ? 'headLink().' . strtolower($position) . '(' . $args[0] . ')' : false;
        }

        $mode = $this->literal($args[0]);
        $position = isset($args[2]) ? $this->position($args[2], ignoreCase: true) : 'Append';
        if (count($args) < 2 || count($args) > 5 || $position === null
            || !in_array(strtoupper($mode ?? ''), ['FILE', 'SCRIPT'], true)
            || $this->isNamed($args)
        ) {
            return false;
        }

        $method = strtolower($position) . ucfirst(strtolower($mode));
        $attributes = $this->scriptAttributes($args[4] ?? null, $args[3] ?? null);
        return $attributes === false ? false : $helper . '().' . $this->call($method, $args[1], $attributes);
    }

    /** @param list<string> $args */
    private function method(string $helper, string $method, array $args): string|false|null
    {
        if (str_starts_with($method, 'offsetSet') || in_array($method, [
            'setAllowArbitraryAttributes', 'getContainer', 'setContainer', 'arbitraryAttributesAllowed',
        ], true)) {
            return false;
        }

        if ($helper === 'headLink') {
            return $this->link($method, $args);
        }

        if ($method === 'captureStart') {
            // Twig can yield template output without writing it to the PHP output buffer.
            return false;
        }

        if (preg_match('/^(append|prepend|set)(File|Script)$/', $method) !== 1 || count($args) < 2) {
            return null;
        }
        if (count($args) === 2 && $this->isAttributes($args[1])) {
            return null;
        }
        if (count($args) > 3 || $this->isNamed($args)
            || (count($args) === 2 && $this->literal($args[1]) === null && $args[1] !== 'null')
        ) {
            return false;
        }

        $attributes = $this->scriptAttributes($args[1], $args[2] ?? null);
        return $attributes === false ? false : $this->call($method, $args[0], $attributes);
    }

    /** @param list<string> $args */
    private function link(string $method, array $args): string|false|null
    {
        if (preg_match('/^(append|prepend|set)(Stylesheet|Alternate|Prev|Next)$/', $method, $match) !== 1) {
            return null;
        }

        [, $action, $kind] = $match;
        if ($kind === 'Stylesheet') {
            if (count($args) === 1 || (count($args) === 2 && $this->isAttributes($args[1]))) {
                return null;
            }
            if (count($args) < 2 || count($args) > 4 || $this->isNamed($args)
                || !$this->isDisabledCondition($args[2] ?? null)
            ) {
                return false;
            }

            $media = $args[1];
            if ($this->isGroup($media, '[')) {
                $media .= "|join(',')";
            } elseif ($media === 'null') {
                $media = "''";
            } elseif ($this->literal($media) === null) {
                return false;
            }

            $attributes = $this->map(["'media': " . $media], $args[3] ?? null, ['media']);
            return $attributes === false ? false : $this->call($method, $args[0], $attributes);
        }

        $alternate = $kind === 'Alternate';
        if (($alternate ? count($args) < 3 || count($args) > 4 : count($args) !== 1) || $this->isNamed($args)) {
            return false;
        }

        $entries = ["'rel': '" . strtolower($kind) . "'", "'href': " . $args[0]];
        if ($alternate) {
            $entries[] = "'type': " . $args[1];
            $entries[] = "'title': " . $args[2];
        }

        $attributes = $this->map($entries, $args[3] ?? null, ['rel', 'href', 'type', 'title']);
        return $attributes === false ? false : $action . '(' . $attributes . ')';
    }

    private function call(string $method, string $value, ?string $attributes): string
    {
        return $method . '(' . $value . ($attributes === null ? '' : ', ' . $attributes) . ')';
    }

    private function scriptAttributes(?string $type, ?string $extras): string|false|null
    {
        $entries = $type === null || $type === 'null' ? [] : ["'type': " . $type];
        return $this->map($entries, $extras, ['type', 'conditional', 'noescape']);
    }

    /**
     * @param list<string> $entries
     * @param list<string> $reserved
     */
    private function map(array $entries, ?string $extras, array $reserved): string|false|null
    {
        $prefix = implode(', ', $entries);
        if ($extras === null || in_array($extras, ['null', '[]'], true)) {
            return $prefix === '' ? null : '{' . $prefix . '}';
        }

        if (!$this->isGroup($extras, '{')) {
            return false;
        }

        $existing = $this->arguments($extras);
        if ($existing === null) {
            return false;
        }

        foreach ($existing as $entry) {
            // Computed keys and spread expressions can hide legacy control attributes.
            if (preg_match('/^([\'"]?)([a-zA-Z0-9_-]+)\1\s*:/', $entry, $key) !== 1
                || in_array(strtolower($key[2]), $reserved, true)
            ) {
                return false;
            }
        }

        if ($existing === []) {
            return $prefix === '' ? null : '{' . $prefix . '}';
        }

        $body = substr($extras, 1, -1);
        $separator = $body === ltrim($body) ? ', ' : ',';
        return $prefix === '' ? $extras : '{' . $prefix . $separator . $body . '}';
    }

    private function isDisabledCondition(?string $value): bool
    {
        return $value === null || in_array($value, ['null', 'false'], true)
            || in_array($this->literal($value), ['', '0'], true);
    }

    private function position(string $value, bool $ignoreCase = false): ?string
    {
        $literal = $this->literal($value);
        if ($literal === null && preg_match('/^constant\(\s*([\'"])([^\'"]+::(?:APPEND|PREPEND|SET))\1\s*\)$/', $value, $match) === 1) {
            $classConstant = str_replace('\\\\', '\\', ltrim($match[2], '\\'));
            $legacyClass = 'Laminas\\View\\Helper\\Placeholder\\Container\\AbstractContainer::';
            $literal = str_starts_with($classConstant, $legacyClass) ? substr($classConstant, strlen($legacyClass)) : null;
        }

        return match ($ignoreCase ? strtoupper($literal ?? '') : $literal) {
            'APPEND' => 'Append',
            'PREPEND' => 'Prepend',
            'SET' => 'Set',
            default => null,
        };
    }

    private function isAttributes(string $value): bool
    {
        return $this->isGroup($value, '{') || preg_match('/^(?:attributes\s*[:=]|\[\s*\]$)/', $value) === 1;
    }

    private function isGroup(string $value, string $open): bool
    {
        return str_starts_with($value, $open) && $this->tokens($value) === [$value];
    }

    private function literal(string $value): ?string
    {
        if (preg_match('/^([\'"])[^\r\n]*\1$/D', $value) !== 1 || $this->tokens($value) !== [$value]) {
            return null;
        }

        return substr($value, 1, -1);
    }

    /** @param list<string> $args */
    private function isNamed(array $args): bool
    {
        foreach ($args as $argument) {
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\s*(?::|=(?!=))/', $argument) === 1) {
                return true;
            }
        }

        return false;
    }
}

try {
    $paths = [];
    $apply = false;
    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--help') {
            fwrite(STDOUT, "Usage: php migrate-view-helpers-twig.php [--dry-run|--apply] path [path ...]\n");
            exit(0);
        }
        if ($argument === '--apply' || $argument === '--dry-run') {
            $apply = $argument === '--apply';
        } elseif (str_starts_with($argument, '--')) {
            throw new RuntimeException('Unknown option ' . $argument);
        } else {
            $paths[] = $argument;
        }
    }

    if ($paths === []) {
        throw new RuntimeException('Pass one or more Twig files or directories. Use --help for usage.');
    }

    $files = [];
    foreach ($paths as $path) {
        if (is_file($path) && !is_link($path) && str_ends_with($path, '.twig')) {
            $files[realpath($path)] = true;
            continue;
        }
        if (!is_dir($path)) {
            throw new RuntimeException('Expected a Twig file or directory at ' . $path);
        }

        $entries = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            static fn ($entry): bool => !$entry->isLink() && (!$entry->isDir()
                || (!str_starts_with($entry->getFilename(), '.') && !in_array($entry->getFilename(), [
                    'vendor', 'node_modules', 'cache',
                ], true))),
        );
        foreach (new RecursiveIteratorIterator($entries) as $entry) {
            if ($entry->isFile() && $entry->getExtension() === 'twig') {
                $files[$entry->getRealPath()] = true;
            }
        }
    }

    ksort($files);
    $migration = new TwigViewHelperMigration();
    $changes = [];
    foreach (array_keys($files) as $file) {
        $source = file_get_contents($file);
        if ($source === false) {
            throw new RuntimeException('Could not read ' . $file);
        }

        try {
            [$updated, $review] = $migration->migrate($source);
        } catch (RuntimeException $error) {
            throw new RuntimeException($file . ' — ' . $error->getMessage(), previous: $error);
        }

        foreach ($review as $line) {
            fwrite(STDERR, "$file:$line requires manual review of a view helper call\n");
        }
        if ($source !== $updated) {
            $changes[$file] = [$source, $updated];
        }
    }

    if ($apply) {
        foreach ($changes as $file => [$source]) {
            if (is_link($file) || file_get_contents($file) !== $source) {
                throw new RuntimeException('File changed during migration at ' . $file);
            }
            if (!is_writable($file)) {
                throw new RuntimeException('File is not writable at ' . $file);
            }
        }
    }

    foreach ($changes as $file => [$source, $updated]) {
        if ($apply) {
            if (file_put_contents($file, $updated, LOCK_EX) !== strlen($updated)) {
                throw new RuntimeException('Could not write ' . $file);
            }
        }
        fwrite(STDOUT, ($apply ? 'Updated ' : 'Would update ') . $file . "\n");
    }

    fwrite(STDOUT, count($changes) . ($apply ? ' Twig files updated' : ' Twig files would change') . "\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
