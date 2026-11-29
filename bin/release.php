<?php

declare(strict_types=1);

// Argument arrays keep version and path values out of shell command parsing.
$run = static function (array $command, bool $capture = false): string {
    $pipes = [];
    $process = proc_open($command, [STDIN, $capture ? ['pipe', 'w'] : STDOUT, STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Could not start ' . $command[0]);
    }

    $output = '';
    if ($capture) {
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
    }

    if (proc_close($process) !== 0) {
        throw new RuntimeException('Command failed: ' . implode(' ', $command));
    }

    return trim($output);
};

$readFile = static function (string $path): ?string {
    clearstatcache(true, $path);
    if (is_link($path) || (file_exists($path) && !is_file($path))) {
        throw new RuntimeException('Expected a regular file at ' . $path . '.');
    }
    if (!is_file($path)) {
        return null;
    }
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Could not read ' . $path . '.');
    }
    return $contents;
};

$writeFile = static function (string $path, string $contents): void {
    $temporary = dirname($path) . '/.jield-release-' . bin2hex(random_bytes(8));
    $mode = is_file($path) ? fileperms($path) & 0777 : 0666 & ~umask();
    try {
        if (
            file_put_contents($temporary, $contents) !== strlen($contents)
            || !chmod($temporary, $mode)
            || !rename($temporary, $path)
        ) {
            throw new RuntimeException('Could not write ' . $path . '.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
};

$onCleanMain = static fn (string $commit): bool =>
    $run(['git', 'branch', '--show-current'], true) === 'main'
    && $run(['git', 'rev-parse', 'HEAD'], true) === $commit
    && $run(['git', 'status', '--porcelain'], true) === '';

try {
    chdir(dirname(__DIR__));
    $arguments = array_slice($argv, 1);
    $dryRun = in_array('--dry-run', $arguments, true);
    $verifyTag = in_array('--verify-tag', $arguments, true);
    $arguments = array_values(array_filter(
        $arguments,
        static fn (string $value): bool => !in_array($value, ['--dry-run', '--verify-tag'], true),
    ));
    if (count($arguments) !== 1) {
        throw new RuntimeException('Usage: composer release -- VERSION [--dry-run | --verify-tag]');
    }

    $version = preg_replace('/^v/', '', $arguments[0]);
    $number = '(?:0|[1-9][0-9]*)';
    $pattern = '/^(?:0\.' . $number . '\.' . $number . '-(alpha|beta|RC)\.[1-9][0-9]*'
        . '|[1-9][0-9]*\.' . $number . '\.' . $number . ')$/D';
    if (!preg_match($pattern, $version, $match)) {
        throw new RuntimeException(
            'Use 0.x.y-alpha.N, 0.x.y-beta.N, 0.x.y-RC.N, then 1.0.0 or a later stable version.',
        );
    }

    $tag = 'v' . $version;
    $phase = $match[1] ?? 'stable';
    if ($phase === '') {
        $phase = 'stable';
    }
    if (!$verifyTag && $run(['git', 'branch', '--show-current'], true) !== 'main') {
        throw new RuntimeException('Releases must be made from main.');
    }
    if (!$dryRun && !$verifyTag) {
        $lockPath = $run(['git', 'rev-parse', '--git-common-dir'], true) . '/jield-release.lock';
        $releaseLock = fopen($lockPath, 'ce');
        if ($releaseLock === false || !flock($releaseLock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Could not acquire the release lock. Check for another release in progress.');
        }
    }
    if ($run(['git', 'status', '--porcelain'], true) !== '') {
        throw new RuntimeException('Commit all release changes first; the working tree must be clean.');
    }
    $commit = $run(['git', 'rev-parse', 'HEAD'], true);
    if ($verifyTag) {
        if ($run(['git', 'cat-file', '-t', 'refs/tags/' . $tag], true) !== 'tag') {
            throw new RuntimeException('Releases require an annotated tag.');
        }
        if ($run(['git', 'rev-parse', 'refs/tags/' . $tag . '^{}'], true) !== $commit) {
            throw new RuntimeException('The release tag must point to the checked commit.');
        }
    }

    $tags = array_filter(explode("\n", $run(['git', 'tag', '--list'], true)));
    $phases = [];
    $hasStable = false;
    foreach ($tags as $existingTag) {
        if ($verifyTag && $existingTag === $tag) {
            continue;
        }
        $existingVersion = preg_replace('/^v/', '', $existingTag);
        $existingPattern = '/^' . $number . '\.' . $number . '\.' . $number
            . '(?:-(alpha|beta|RC)\.[1-9][0-9]*)?$/D';
        if (!preg_match($existingPattern, $existingVersion, $existingMatch)) {
            continue;
        }
        if (version_compare($version, $existingVersion, '<=')) {
            throw new RuntimeException(
                'The release must be newer than ' . $existingTag . '; published tags are immutable.',
            );
        }
        if (isset($existingMatch[1])) {
            $phases[] = $existingMatch[1];
        } else {
            $hasStable = true;
        }
    }

    $requiredPhases = match ($phase) {
        'beta' => ['alpha'],
        'RC' => ['alpha', 'beta'],
        'stable' => ['alpha', 'beta', 'RC'],
        default => [],
    };
    foreach ($requiredPhases as $requiredPhase) {
        if (!in_array($requiredPhase, $phases, true)) {
            throw new RuntimeException('Publish a ' . $requiredPhase . ' before releasing a ' . $phase . '.');
        }
    }
    if ($phase === 'stable' && !$hasStable && $version !== '1.0.0') {
        throw new RuntimeException('The first stable release must be 1.0.0.');
    }
    $changelog = $readFile('CHANGELOG.md') ?? '';
    $nextChangelog = $changelog;
    $heading = '## [' . $version . ']';
    if (!preg_match('/^' . preg_quote($heading, '/') . '(?:[ \t]+[^\r\n]*)?\r?$/m', $changelog)) {
        if (
            $verifyTag
            || !preg_match(
                '/^## \[Unreleased\][ \t]*(\r?\n)(.*?)(?=^##[ \t]+|\z)/ms',
                $changelog,
                $unreleased,
                PREG_OFFSET_CAPTURE,
            )
            || trim($unreleased[2][0]) === ''
        ) {
            $message = 'Add a CHANGELOG.md entry for ' . $version;
            throw new RuntimeException($message . ($verifyTag ? '.' : ' or add notes under Unreleased.'));
        }
        $newline = $unreleased[1][0];
        $nextChangelog = substr_replace($changelog, $newline . $heading . $newline, $unreleased[2][1], 0);
    }

    $readme = $readFile('README.md') ?? '';
    $nextReadme = $readme;
    foreach ([
        '/^(The migration and installation examples target \*\*)[^*\r\n]+(\*\*\.)/m',
        '/^([ \t]+"jield\/framework":[ \t]*")[^"\r\n]+(")/m',
    ] as $field) {
        $nextReadme = preg_replace($field, '${1}' . $version . '${2}', $nextReadme, -1, $matches);
        if ($matches !== 1) {
            throw new RuntimeException('Expected one version summary and one Composer installation pin in README.md.');
        }
    }

    $buildMap = [PHP_BINARY, 'tools/jield-migration/build-map.php', '.', $version];
    if ($verifyTag) {
        $run([...$buildMap, '--check']);
        if ($readme !== $nextReadme) {
            throw new RuntimeException('Update the README.md installation version to ' . $version . '.');
        }
        fwrite(STDOUT, 'Verified ' . $tag . ' at ' . $commit . ".\n");
        exit(0);
    }

    $mapPath = 'tools/jield-migration/mapping.json';
    $map = $readFile($mapPath);
    $nextMap = $run([...$buildMap, '--stdout'], true) . "\n";
    if ($map !== null && str_contains($map, "\r\n")) {
        $nextMap = str_replace("\n", "\r\n", $nextMap);
    }
    $changes = array_filter([
        'CHANGELOG.md' => ['before' => $changelog, 'after' => $nextChangelog],
        'README.md' => ['before' => $readme, 'after' => $nextReadme],
        $mapPath => ['before' => $map, 'after' => $nextMap],
    ], static fn (array $file): bool => $file['before'] !== $file['after']);

    $composer = getenv('COMPOSER_BINARY');
    $command = $composer ? [PHP_BINARY, $composer] : ['composer'];
    $run([...$command, 'release:check', '--no-interaction']);
    if (!$onCleanMain($commit)) {
        throw new RuntimeException(
            'Release checks changed the working tree, branch or HEAD; review the changes before retrying.',
        );
    }

    if ($dryRun) {
        if ($changes !== []) {
            fwrite(STDOUT, 'Would update and commit ' . implode(', ', array_keys($changes)) . ".\n");
        }
        fwrite(STDOUT, 'Ready to tag ' . $tag . ' from ' . $commit . ". No tag created.\n");
        exit(0);
    }

    if ($changes !== []) {
        $written = [];
        $added = [];
        try {
            foreach ($changes as $path => $change) {
                if ($readFile($path) !== $change['before']) {
                    throw new RuntimeException('File changed during release preparation: ' . $path);
                }
                $writeFile($path, $change['after']);
                $written[$path] = $change;
            }
            $newFiles = array_keys(array_filter($changes, static fn (array $file): bool => $file['before'] === null));
            if ($newFiles !== []) {
                $run(['git', 'add', '--intent-to-add', '--', ...$newFiles]);
                $added = $newFiles;
            }
            if ($run(['git', 'branch', '--show-current'], true) !== 'main' || $run(['git', 'rev-parse', 'HEAD'], true) !== $commit) {
                throw new RuntimeException('The branch or HEAD changed during release preparation.');
            }
            $run(['git', 'commit', '--only', '--message', 'Prepare release ' . $tag, '--', ...array_keys($changes)]);
        } catch (Throwable $failure) {
            // A failed commit leaves tracked files unstaged. Restore only the files still holding our changes.
            if ($run(['git', 'rev-parse', 'HEAD'], true) === $commit) {
                foreach ($written as $path => $change) {
                    if ($readFile($path) !== $change['after']) {
                        continue;
                    }
                    if ($change['before'] !== null) {
                        $writeFile($path, $change['before']);
                        continue;
                    }
                    if (in_array($path, $added, true)) {
                        if ($run(['git', 'diff', '--cached', '--ita-invisible-in-index', '--name-only', '--', $path], true) !== '') {
                            continue;
                        }
                        $run(['git', 'restore', '--staged', '--', $path]);
                    }
                    if (!unlink($path)) {
                        throw new RuntimeException('Could not remove ' . $path . '.', previous: $failure);
                    }
                }
            }
            throw $failure;
        }
        $releaseCommit = $run(['git', 'rev-parse', 'HEAD'], true);
        $committedPaths = explode("\n", $run(['git', 'diff', '--name-only', $commit, $releaseCommit, '--'], true));
        sort($committedPaths);
        if ($run(['git', 'rev-parse', $releaseCommit . '^'], true) !== $commit || $committedPaths !== array_keys($changes)) {
            throw new RuntimeException('The release commit contains unexpected changes. Review it before retrying.');
        }
        foreach ($changes as $path => $change) {
            if ($readFile($path) !== $change['after']) {
                throw new RuntimeException('Release preparation changed ' . $path . '. Review the commit before retrying.');
            }
        }
        if (!$onCleanMain($releaseCommit)) {
            throw new RuntimeException('Review the working tree and release commit before tagging.');
        }
        $commit = $releaseCommit;
    }

    $run(['git', 'tag', '--annotate', $tag, $commit, '--message', 'Release ' . $version]);
    fwrite(STDOUT, 'Created ' . $tag . ' at ' . $commit . ".\n");
    fwrite(STDOUT, "Push main and wait for CI before publishing the tag.\n");
    fwrite(STDOUT, 'git push origin refs/tags/' . $tag . "\n");
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
