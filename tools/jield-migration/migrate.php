#!/usr/bin/env php
<?php

declare(strict_types=1);

/** A dependency-free first pass. Never loads the application or its vendor autoloader. */
final class JieldMigration
{
    private array $changes = [];
    private array $warnings = [];
    private array $dependencyChanges = [];
    private array $symbols;
    private string $vendorDirectory = 'vendor';

    public function __construct(private readonly string $root, private readonly array $map)
    {
        $this->symbols = array_fill_keys($map['symbols'], true);
    }

    public function plan(): array
    {
        if (PHP_VERSION_ID < 80500) {
            throw new RuntimeException('Run the migration with PHP 8.5 or newer.');
        }
        $this->migrateComposer();
        $files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS),
            function (SplFileInfo $file): bool {
                // Never follow symlinks, including individual files pointing outside the project.
                if ($file->isLink()) {
                    return false;
                }
                if ($file->isDir()) {
                    return !in_array($file->getBasename(), [
                        'vendor', 'node_modules', 'data', 'cache', 'coverage', 'build', 'dist',
                    ], true)
                        && !str_starts_with($file->getBasename(), '.')
                        && $file->getPathname() !== __DIR__
                        && $file->getPathname() !== $this->root . '/' . $this->vendorDirectory;
                }
                return true;
            },
        ));

        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($this->root) + 1);
            $basename = $file->getBasename();
            if (in_array($basename, ['composer.json', 'composer.lock', 'mapping.json'], true)) {
                continue;
            }
            $extension = pathinfo(preg_replace('/\.dist$/', '', $basename), PATHINFO_EXTENSION);
            if (!in_array($extension, ['php', 'phtml', 'twig', 'inc', 'neon', 'xml', 'json', 'yaml', 'yml', ''], true)) {
                continue;
            }
            $source = $this->read($relative);
            if (str_contains($source, "\0") || ($extension === '' && !str_contains($source, '<?php'))) {
                continue;
            }
            $php = str_contains($source, '<?php');
            $updated = $php ? $this->expandGroupImports($source, $relative) : $source;
            if ($extension === 'json') {
                $decoded = json_decode($source, flags: JSON_THROW_ON_ERROR);
                $rewritten = $this->rewriteJson($decoded, $relative);
                $updated = serialize($decoded) === serialize($rewritten) ? $source : $this->encodeJson($rewritten, $source);
            } else {
                $updated = $php ? $this->rewritePhp($updated, $relative) : $this->rewrite($updated, $relative, false);
            }
            if ($php) {
                // Only direct __DIR__-relative bootstrap includes; do not change variables used to find the root.
                $updated = preg_replace_callback(
                    '~\b(require_once|require|include_once|include)(\s*\(?\s*__DIR__\s*\.\s*[\'\"])([^\'\"]*)([\'\"])~',
                    function (array $match): string {
                        $path = $match[3];
                        $old = $this->vendorDirectory . '/autoload.php';
                        if (str_ends_with($path, '/' . $old)) {
                            $path = substr($path, 0, -strlen($old)) . $this->vendorDirectory . '/jield/framework/autoload.php';
                        }
                        return $match[1] . $match[2] . $path . $match[4];
                    },
                    $updated,
                );
                $updated = $this->deduplicateModules($updated);
                // Parse before any writes. This catches syntax errors without executing project code.
                try {
                    token_get_all($updated, TOKEN_PARSE);
                } catch (ParseError $exception) {
                    throw new RuntimeException($relative . ': ' . $exception->getMessage());
                }
            }
            if (str_contains($updated, 'vendor/doctrine/doctrine-module/bin/')) {
                $this->warn($relative, 'Doctrine module executable was removed; adapt this wrapper to the application CLI.');
            }
            $this->stage($relative, $source, $updated);
        }

        if (is_file($this->root . '/config/application.config.php') && !file_exists($this->root . '/config/container.php')) {
            if (is_link($this->root . '/config/container.php') || is_link($this->root . '/config')) {
                throw new RuntimeException('Refusing to create config/container.php through a symlink.');
            }
            $this->stage('config/container.php', null, $this->containerSource());
        }
        if (is_file($this->root . '/composer.lock')) {
            $this->warn('composer.lock', 'Regenerate with Composer after migration; the existing lock and vendor are unchanged.');
        }
        $this->warn('next steps', 'Resolve dependencies, clear generated application caches, then smoke-test the web and CLI entry points.');
        $this->warn('scope', 'API signatures, service IDs, config shapes, mail/logging, templates and third-party packages still need review.');
        ksort($this->changes);
        ksort($this->warnings);

        return [
            'framework' => $this->map['framework']['version'],
            'project' => $this->root,
            'files' => array_keys($this->changes),
            'dependencies' => $this->dependencyChanges,
            'warnings' => $this->warnings,
            'checks' => ['composer.json decoded', 'all scanned PHP files parsed without executing application code'],
        ];
    }

    public function apply(): void
    {
        // Check every original before writing anything, so a concurrently edited file aborts the plan.
        foreach ($this->changes as $relative => $change) {
            $filename = $this->root . '/' . $relative;
            if (is_link($filename) || ($change['before'] === null ? file_exists($filename) : $this->read($relative) !== $change['before'])) {
                throw new RuntimeException('File changed since planning: ' . $relative);
            }
            if (!is_writable(dirname($filename)) || (file_exists($filename) && !is_writable($filename))) {
                throw new RuntimeException('File is not writable: ' . $relative);
            }
        }
        foreach ($this->changes as $relative => $change) {
            $filename = $this->root . '/' . $relative;
            if (file_put_contents($filename, $change['after'], LOCK_EX) !== strlen($change['after'])) {
                throw new RuntimeException('Could not write ' . $relative . '; inspect the diff before retrying.');
            }
        }
    }

    private function migrateComposer(): void
    {
        if (is_link($this->root . '/composer.json')) {
            throw new RuntimeException('Refusing to edit a symlinked composer.json.');
        }
        $source = $this->read('composer.json');
        $composer = json_decode($source, flags: JSON_THROW_ON_ERROR);
        if (!$composer instanceof stdClass || ($composer->name ?? '') === 'jield/framework') {
            throw new RuntimeException('Target must be a consuming project with a Composer JSON object.');
        }
        $before = serialize($composer);
        $this->vendorDirectory = rtrim($composer->config->{'vendor-dir'} ?? 'vendor', '/');
        if (str_starts_with($this->vendorDirectory, '/') || in_array('..', explode('/', $this->vendorDirectory), true)) {
            throw new RuntimeException('Use a project-relative config.vendor-dir without parent traversal.');
        }
        $framework = $this->map['framework'];
        $composer->require ??= new stdClass();
        foreach (['require', 'require-dev'] as $section) {
            if (!isset($composer->{$section})) {
                continue;
            }
            if (!$composer->{$section} instanceof stdClass) {
                throw new RuntimeException('Composer ' . $section . ' must be an object.');
            }
            foreach ($composer->{$section} as $package => $constraint) {
                $isRuntimeDependency = isset($framework['require'][$package]) && str_contains($package, '/');
                $isBundled = in_array($package, $this->map['bundled-packages'], true);
                $installer = $package === 'laminas/laminas-component-installer';
                $rootAlias = $section === 'require' && $isRuntimeDependency
                    && preg_match('/\s+as\s+/i', $framework['require'][$package]);
                if (($isRuntimeDependency && !$rootAlias) || $isBundled || $installer) {
                    unset($composer->{$section}->{$package});
                    $this->dependencyChanges[] = "Remove $section $package ($constraint)";
                }
            }
        }
        $package = $framework['package'];
        $existing = $composer->require->{$package} ?? $composer->{'require-dev'}->{$package} ?? null;
        if ($existing !== null && $existing !== $framework['version']) {
            throw new RuntimeException('Existing jield/framework constraint differs from this release map: ' . $existing);
        }
        if (isset($composer->{'require-dev'}->{$package})) {
            unset($composer->{'require-dev'}->{$package});
        }
        $composer->require->{$package} = $framework['version'];
        foreach ($framework['require'] as $dependency => $constraint) {
            if (preg_match('/\s+as\s+/i', $constraint)) {
                // Composer only honors inline aliases in the root application.
                $composer->require->{$dependency} = $constraint;
            }
        }
        $composer->{'minimum-stability'} = 'dev';
        $composer->{'prefer-stable'} = true;
        if (isset($composer->config->{'allow-plugins'}->{'laminas/laminas-component-installer'})) {
            unset($composer->config->{'allow-plugins'}->{'laminas/laminas-component-installer'});
        }
        foreach (['require', 'require-dev'] as $section) {
            foreach ($composer->{$section} ?? [] as $dependency => $constraint) {
                if (in_array($dependency, ['iteaoffice/testing', 'laminas/laminas-developer-tools'], true)) {
                    $this->warn('composer.json', "$dependency is not bundled by Jield and may pull the old Laminas stack back in; migrate it separately.");
                }
            }
        }
        // Preserve JSON objects (including {}), indentation, line endings and unrelated metadata.
        $composer = $this->rewriteJson($composer, 'composer.json');
        if ($before !== serialize($composer)) {
            $this->stage('composer.json', $source, $this->encodeJson($composer, $source));
        }
    }

    private function rewriteJson(mixed $value, string $relative): mixed
    {
        if (is_string($value)) {
            return $this->rewrite($value, $relative);
        }
        if ($value instanceof stdClass) {
            $result = new stdClass();
            foreach ($value as $key => $item) {
                $mappedKey = $this->rewrite((string) $key, $relative);
                if (property_exists($result, $mappedKey)) {
                    throw new RuntimeException($relative . ': namespace conversion produces a duplicate JSON key: ' . $mappedKey);
                }
                $result->{$mappedKey} = $this->rewriteJson($item, $relative);
            }
            return $result;
        }
        if (is_array($value)) {
            return array_map(fn(mixed $item): mixed => $this->rewriteJson($item, $relative), $value);
        }
        return $value;
    }

    private function encodeJson(mixed $value, string $original): string
    {
        $encoded = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        preg_match('/\R([\t ]+)"/', $original, $indentMatch);
        $indent = $indentMatch[1] ?? '    ';
        $encoded = preg_replace_callback('/^( +)/m', static fn(array $match): string => str_repeat($indent, intdiv(strlen($match[1]), 4)), $encoded);
        $eol = str_contains($original, "\r\n") ? "\r\n" : "\n";
        return str_replace("\n", $eol, $encoded) . $eol;
    }

    private function rewrite(string $source, string $relative, bool $bareNames = true): string
    {
        $roots = 'Laminas|AssetManager|BjyAuthorize|LaminasBootstrap5|ZfcTwig|CirclicalRecaptcha|LaminasGoogleAnalytics|ErrorHeroModule|LmcCors|Jield';
        return preg_replace_callback(
            '~(?<![a-zA-Z0-9_$\\\\])(?<leading>\\\\*)(?<name>(?:' . $roots . ')(?:\\\\+[a-zA-Z_][a-zA-Z0-9_]*)*)(?![a-zA-Z0-9_])~',
            function (array $match) use ($relative, $bareNames): string {
                $name = preg_replace('~\\\\+~', '\\', $match['name']);
                $target = $this->map['renames'][$name] ?? null;
                if ($target === null) {
                    foreach ($this->map['prefixes'] as $from => $to) {
                        if ($name !== $from && !str_starts_with($name, $from . '\\')) {
                            continue;
                        }
                        $candidate = $to . substr($name, strlen($from));
                        if ($this->knownSymbolOrNamespace($candidate)) {
                            $target = $candidate;
                        } else {
                            $this->warn($relative, 'No verified equivalent for ' . $name);
                        }
                        break;
                    }
                }
                if ($target === null) {
                    if (preg_match('~^Laminas\\\\(?:Mail|Mime|Json|Config)(?:\\\\|$)~', $name)) {
                        $this->warn($relative, 'Review legacy reference ' . $name . '; not supplied by the framework.');
                    }
                    return $match[0];
                }
                if (!$bareNames && !str_contains($match['name'], '\\') && str_contains($target, '\\')) {
                    // Introducing a backslash into a quoted YAML/NEON/Twig value needs format-specific escaping.
                    $this->warn($relative, 'Review unqualified module name ' . $name . '; destination is ' . $target);
                    return $match[0];
                }
                preg_match('~\\\\+~', $match['name'], $separator);
                // Preserve escaping in PHP strings, JSON, Twig and PHPStan regular expressions.
                return $match['leading'] . str_replace('\\', $separator[0] ?? '\\', $target);
            },
            $source,
        );
    }

    private function rewritePhp(string $source, string $relative): string
    {
        // Keep short names and aliases intact (e.g. "as BjyAuthorize" and "new BjyAuthorize()").
        // Namespace aliases spanning a partially moved component need individual qualified references.
        $tokens = token_get_all($source);
        [$imports, $aliases] = $this->imports($tokens);
        $output = '';
        $previous = null;
        foreach ($tokens as $index => $token) {
            if (!is_array($token)) {
                $output .= $token;
                $previous = $token;
                continue;
            }
            [$kind, $text] = $token;
            if (isset($imports[$index])) {
                $text = $this->rewrite($text, $relative);
                $parts = explode('\\', $text);
                if (!$imports[$index]['explicit'] && end($parts) !== $imports[$index]['local']) {
                    // The imported short name is part of the file's API, including ::class and type hints.
                    $text .= ' as ' . $imports[$index]['local'];
                }
            } elseif ($kind === T_NAME_QUALIFIED || $kind === T_NAME_FULLY_QUALIFIED) {
                $parts = explode('\\', $text, 2);
                $alias = $aliases[strtolower($parts[0])] ?? null;
                if ($kind === T_NAME_QUALIFIED && $alias !== null && !in_array($previous, [T_USE, T_NAMESPACE], true)) {
                    $resolved = $alias . '\\' . $parts[1];
                    $mapped = $this->rewrite($resolved, $relative);
                    $base = $this->rewrite($alias, $relative);
                    $text = $mapped === $base . '\\' . $parts[1] ? $text : '\\' . $mapped;
                } else {
                    $text = $this->rewrite($text, $relative);
                }
            } elseif (in_array($kind, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE, T_DOC_COMMENT, T_COMMENT, T_INLINE_HTML], true)) {
                $text = $this->rewrite($text, $relative);
            } elseif ($kind === T_STRING && in_array($previous, [T_USE, T_NAMESPACE], true)) {
                $text = $this->rewrite($text, $relative);
            }
            $output .= $text;
            if (!in_array($kind, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $previous = $kind;
            }
        }
        return $output;
    }

    private function imports(array $tokens): array
    {
        $imports = [];
        $aliases = [];
        $depth = 0;
        $classDepths = [];
        $pendingClass = false;
        $previous = null;
        foreach ($tokens as $index => $token) {
            if ($token === '{') {
                $depth++;
                if ($pendingClass) {
                    $classDepths[] = $depth;
                    $pendingClass = false;
                }
            } elseif ($token === '}') {
                if (end($classDepths) === $depth) {
                    array_pop($classDepths);
                }
                $depth--;
            }
            $kind = is_array($token) ? $token[0] : $token;
            if (in_array($kind, [T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM], true) && $previous !== T_DOUBLE_COLON) {
                $pendingClass = true;
            }
            if ($kind === T_USE && $classDepths === []) {
                $end = $index + 1;
                while (isset($tokens[$end]) && !in_array($tokens[$end], [';', '{', '('], true)) {
                    $end++;
                }
                if (($tokens[$end] ?? null) === ';') {
                    for ($cursor = $index + 1; $cursor < $end; $cursor++) {
                        $part = $tokens[$cursor];
                        if (!is_array($part) || !in_array($part[0], [T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_STRING], true)) {
                            continue;
                        }
                        $name = ltrim($part[1], '\\');
                        $parts = explode('\\', $name);
                        $local = end($parts);
                        $next = $cursor + 1;
                        while ($next < $end && is_array($tokens[$next]) && in_array($tokens[$next][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                            $next++;
                        }
                        $explicit = is_array($tokens[$next] ?? null) && $tokens[$next][0] === T_AS;
                        $aliasPosition = $next + 1;
                        if ($explicit) {
                            while ($aliasPosition < $end && is_array($tokens[$aliasPosition]) && in_array($tokens[$aliasPosition][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                                $aliasPosition++;
                            }
                            $local = $tokens[$aliasPosition][1];
                        }
                        $imports[$cursor] = ['local' => $local, 'explicit' => $explicit];
                        $aliases[strtolower($local)] = $name;
                        if ($explicit) {
                            $cursor = $aliasPosition;
                        }
                    }
                }
            }
            if (!in_array($kind, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $previous = $kind;
            }
        }
        return [$imports, $aliases];
    }

    private function knownSymbolOrNamespace(string $name): bool
    {
        if (isset($this->symbols[$name])) {
            return true;
        }
        foreach ($this->symbols as $symbol => $_) {
            if (str_starts_with($symbol, $name . '\\')) {
                return true;
            }
        }
        return false;
    }

    private function expandGroupImports(string $source, string $relative): string
    {
        return preg_replace_callback(
            '~^(\h*)use\h+(?:(function|const)\h+)?([a-zA-Z_\\\\][a-zA-Z0-9_\\\\]*\\\\)\{([^{}]+)\}\h*;~m',
            function (array $match) use ($relative): string {
                if (!preg_match('~^(?:Laminas|BjyAuthorize|AssetManager|ZfcTwig|ErrorHeroModule|Jield)\\\\~', ltrim($match[3], '\\'))) {
                    return $match[0];
                }
                if (str_contains($match[4], '/*') || str_contains($match[4], '//') || str_contains($match[4], '#')) {
                    $this->warn($relative, 'Review grouped import containing comments: ' . trim($match[0]));
                    return $match[0];
                }
                $lines = [];
                foreach (explode(',', $match[4]) as $item) {
                    $item = trim($item);
                    if ($item !== '') {
                        $kind = $match[2] === '' ? '' : $match[2] . ' ';
                        if (preg_match('/^(function|const)\s+(.+)$/s', $item, $itemMatch)) {
                            $kind = $itemMatch[1] . ' ';
                            $item = $itemMatch[2];
                        }
                        $lines[] = $match[1] . 'use ' . $kind . $match[3] . $item . ';';
                    }
                }
                return implode(str_contains($match[0], "\r\n") ? "\r\n" : "\n", $lines);
            },
            $source,
        );
    }

    private function deduplicateModules(string $source): string
    {
        // Only literal elements of a literal 'modules' array. Do not evaluate configuration files.
        $tokens = token_get_all($source);
        $offset = 0;
        $positions = [];
        foreach ($tokens as $index => $token) {
            $positions[$index] = $offset;
            $offset += strlen(is_array($token) ? $token[1] : $token);
        }
        $edits = [];
        foreach ($tokens as $index => $token) {
            if (!is_array($token) || $token[0] !== T_CONSTANT_ENCAPSED_STRING || !in_array($token[1], ["'modules'", '"modules"'], true)) {
                continue;
            }
            $cursor = $index + 1;
            while (isset($tokens[$cursor]) && is_array($tokens[$cursor]) && $tokens[$cursor][0] === T_WHITESPACE) {
                $cursor++;
            }
            if (!isset($tokens[$cursor]) || !is_array($tokens[$cursor]) || $tokens[$cursor][0] !== T_DOUBLE_ARROW) {
                continue;
            }
            $cursor++;
            while (isset($tokens[$cursor]) && is_array($tokens[$cursor]) && $tokens[$cursor][0] === T_WHITESPACE) {
                $cursor++;
            }
            if (($tokens[$cursor] ?? null) !== '[') {
                continue;
            }
            $seen = [];
            $depth = 1;
            $start = ++$cursor;
            for (; isset($tokens[$cursor]) && $depth > 0; $cursor++) {
                $current = $tokens[$cursor];
                if ($current === '[' || $current === '(' || $current === '{') {
                    $depth++;
                } elseif ($current === ']' || $current === ')' || $current === '}') {
                    $depth--;
                }
                if (($current !== ',' || $depth !== 1) && $depth !== 0) {
                    continue;
                }
                $elements = array_filter(array_slice($tokens, $start, $cursor - $start), static fn($part): bool => !is_array($part) || !in_array($part[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true));
                $elements = array_values($elements);
                if (count($elements) === 1 && is_array($elements[0]) && $elements[0][0] === T_CONSTANT_ENCAPSED_STRING) {
                    $literal = $elements[0][1];
                    $name = str_replace('\\\\', '\\', substr($literal, 1, -1));
                    if (isset($seen[$name])) {
                        $literalIndex = array_key_first(array_filter(
                            array_slice($tokens, $start, $cursor - $start, true),
                            static fn($part): bool => is_array($part) && $part[0] === T_CONSTANT_ENCAPSED_STRING,
                        ));
                        $valueStart = $positions[$literalIndex];
                        $valueEnd = $current === ',' ? $positions[$cursor] + 1 : $valueStart + strlen($literal);
                        $lineStart = strrpos(substr($source, 0, $valueStart), "\n");
                        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
                        $lineEnd = strpos($source, "\n", $valueEnd);
                        $lineEnd = $lineEnd === false ? strlen($source) : $lineEnd + 1;
                        if (trim(substr($source, $lineStart, $valueStart - $lineStart)) === ''
                            && trim(substr($source, $valueEnd, $lineEnd - $valueEnd)) === '') {
                            $edits[] = [$lineStart, $lineEnd - $lineStart];
                            $start = $cursor + 1;
                            continue;
                        }
                        // Keep surrounding whitespace/comments; remove just the duplicate value and its comma.
                        for ($item = $start; $item < $cursor; $item++) {
                            if (is_array($tokens[$item]) && $tokens[$item][0] === T_CONSTANT_ENCAPSED_STRING) {
                                $edits[] = [$positions[$item], strlen($tokens[$item][1])];
                            }
                        }
                        if ($current === ',') {
                            $edits[] = [$positions[$cursor], 1];
                        }
                    }
                    $seen[$name] = true;
                }
                $start = $cursor + 1;
            }
        }
        rsort($edits);
        foreach ($edits as [$offset, $length]) {
            $source = substr_replace($source, '', $offset, $length);
        }
        return $source;
    }

    private function containerSource(): string
    {
        $vendor = var_export('/../' . $this->vendorDirectory . '/jield/framework/autoload.php', true);
        return "<?php\n\ndeclare(strict_types=1);\n\nrequire_once __DIR__ . $vendor;\n\n" . <<<'PHP'
// Laminas CLI discovers this PSR-11 container before attempting its legacy MVC resolver.
$config = require __DIR__ . '/application.config.php';
if (is_file(__DIR__ . '/development.config.php')) {
    $config = \Laminas\Stdlib\ArrayUtils::merge($config, require __DIR__ . '/development.config.php');
}
$services = new \Laminas\ServiceManager\ServiceManager();
$servicesConfig = new \Jield\Mvc\Service\ServiceManagerConfig($config['service_manager'] ?? []);
$servicesConfig->configureServiceManager($services);
$services->setService('ApplicationConfig', $config);
$services->get('ModuleManager')->loadModules();

return $services;

PHP;
    }

    private function stage(string $relative, ?string $before, string $after): void
    {
        if ($before !== $after) {
            $this->changes[$relative] = ['before' => $before, 'after' => $after];
        }
    }

    private function warn(string $relative, string $message): void
    {
        $this->warnings[$relative] ??= [];
        if (!in_array($message, $this->warnings[$relative], true)) {
            $this->warnings[$relative][] = $message;
        }
    }

    private function read(string $relative): string
    {
        $contents = file_get_contents($this->root . '/' . $relative);
        if ($contents === false) {
            throw new RuntimeException('Could not read ' . $relative);
        }
        return $contents;
    }
}

// Executable through both PHP and Composer's vendor/bin proxy; tests opt into library mode.
if (defined('JIELD_MIGRATION_LIBRARY')) {
    return;
}

try {
    $root = getcwd();
    $mapFile = __DIR__ . '/mapping.json';
    $reportFile = null;
    $apply = false;
    foreach (array_slice($argv, 1) as $argument) {
        if ($argument === '--apply') {
            $apply = true;
        } elseif ($argument === '--dry-run') {
            $apply = false;
        } elseif (str_starts_with($argument, '--path=')) {
            $root = substr($argument, 7);
        } elseif (str_starts_with($argument, '--map=')) {
            $mapFile = substr($argument, 6);
        } elseif (str_starts_with($argument, '--report=')) {
            $reportFile = substr($argument, 9);
        } elseif ($argument === '--help' || $argument === '-h') {
            fwrite(STDOUT, "Usage: php migrate.php [--path=/project] [--dry-run|--apply] [--report=/tmp/report.json] [--map=/path/mapping.json]\n\nDefaults to a dry run. PHP 8.5+, no Composer dependencies. Does not run Composer or application commands.\n");
            exit(0);
        } else {
            throw new RuntimeException('Unknown argument: ' . $argument);
        }
    }
    $root = realpath($root);
    if ($root === false || !is_file($root . '/composer.json')) {
        throw new RuntimeException('Project must contain composer.json.');
    }
    $map = json_decode(file_get_contents($mapFile), true, flags: JSON_THROW_ON_ERROR);
    foreach (['framework', 'bundled-packages', 'prefixes', 'renames', 'symbols'] as $key) {
        if (!isset($map[$key]) || !is_array($map[$key])) {
            throw new RuntimeException('Invalid migration map: ' . $key);
        }
    }
    $migration = new JieldMigration($root, $map);
    $report = $migration->plan();
    if ($reportFile !== null) {
        // A report must never overwrite project code, Composer metadata or the migration itself.
        $parent = realpath(dirname($reportFile));
        if ($parent === false || is_link($reportFile) || file_exists($reportFile)) {
            throw new RuntimeException('Report must be a new file in an existing directory.');
        }
        $resolved = $parent . '/' . basename($reportFile);
        if (str_starts_with($resolved, $root . '/') || str_starts_with($resolved, __DIR__ . '/')) {
            throw new RuntimeException('Write reports outside the project and migration directories, for example /tmp/jield-report.json.');
        }
    }
    if ($apply) {
        $migration->apply();
    }
    $report['mode'] = $apply ? 'applied' : 'dry-run';
    if ($reportFile !== null && file_put_contents($reportFile, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n") === false) {
        throw new RuntimeException('Could not write report.');
    }
    fwrite(STDOUT, sprintf("%s: %d files for jield/framework %s\n", $apply ? 'Applied' : 'Would change', count($report['files']), $report['framework']));
    foreach ($report['dependencies'] as $change) {
        fwrite(STDOUT, '  ' . $change . "\n");
    }
    foreach ($report['files'] as $file) {
        fwrite(STDOUT, '  ' . $file . "\n");
    }
    $warningCount = array_sum(array_map('count', $report['warnings']));
    fwrite(STDOUT, sprintf("Checks passed: JSON and PHP syntax. %d review items.\n", $warningCount));
    if ($reportFile !== null) {
        fwrite(STDOUT, 'Review report: ' . $reportFile . "\n");
    } else {
        foreach (array_slice($report['warnings'], 0, 10, true) as $file => $messages) {
            fwrite(STDOUT, '  ' . $file . ': ' . implode(' ', $messages) . "\n");
        }
        if (count($report['warnings']) > 10) {
            fwrite(STDOUT, "  Use --report=/tmp/jield-report.json for all review items.\n");
        }
    }
    fwrite(STDOUT, "Stop here for manual/AI review. Composer resolution and application boot have not been checked.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, 'Migration failed: ' . $exception->getMessage() . "\n");
    exit(1);
}
