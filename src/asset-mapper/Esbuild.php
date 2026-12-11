<?php

declare(strict_types=1);

namespace Jield\AssetMapper;

use RuntimeException;

/** @internal */
final readonly class Esbuild
{
    /** @param non-empty-string $projectDir */
    public function __construct(
        private string $projectDir,
    ) {
    }

    /** @param array{sources: list<string>, minify: bool}|array{script: string} $options */
    public function compile(string $target, array $options): string
    {
        $input = tmpfile();
        $output = tmpfile();
        $errors = tmpfile();
        if ($input === false || $output === false || $errors === false) {
            throw new RuntimeException('Unable to create temporary files for esbuild.');
        }

        try {
            $payload = json_encode($options, JSON_THROW_ON_ERROR);
            if (fwrite($input, $payload) !== strlen($payload) || !rewind($input)) {
                throw new RuntimeException('Unable to write esbuild input.');
            }

            $pipes = [];
            $process = proc_open(
                ['node', __DIR__ . '/build.mjs', $target],
                [$input, $output, $errors],
                $pipes,
                $this->projectDir,
            );
            if ($process === false) {
                throw new RuntimeException('Unable to start Node.js for esbuild.');
            }

            if (proc_close($process) !== 0) {
                rewind($errors);
                $message = trim((string) stream_get_contents($errors));
                throw new RuntimeException(sprintf('esbuild failed for "%s". %s', $target, $message));
            }

            rewind($output);
            $result = stream_get_contents($output);
            if ($result === false) {
                throw new RuntimeException(sprintf('Unable to read esbuild output for "%s".', $target));
            }

            return $result;
        } finally {
            fclose($input);
            fclose($output);
            fclose($errors);
        }
    }
}
