<?php

declare(strict_types=1);

namespace Jield\AssetMapper;

use Composer\InstalledVersions;
use InvalidArgumentException;
use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\OutputStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Filesystem\Path;
use Webmozart\Assert\Assert;

final readonly class AssetBuilder
{
    private Filesystem $files;
    private Esbuild $esbuild;

    /** @param non-empty-string $projectDir */
    public function __construct(
        private string $projectDir,
        private array $entries,
    ) {
        $this->files = new Filesystem();
        $this->esbuild = new Esbuild($projectDir);
    }

    public function build(): void
    {
        $outputs = [];
        /** @mago-var mixed $entry */
        foreach ($this->entries as $logicalPath => $entry) {
            Assert::stringNotEmpty($logicalPath, 'Asset build entries must be keyed by their logical output path.');
            if (!preg_match('~^(?:[\w-][\w.-]*/)*[\w-][\w.-]*\.(?:css|js)$~D', $logicalPath)) {
                throw new InvalidArgumentException(sprintf('Invalid asset build output "%s".', $logicalPath));
            }

            $entry = Assert::isArray($entry);
            $target = Path::join($this->projectDir, 'assets', $logicalPath);
            $sources = $this->resolvePaths(Assert::isNonEmptyList($entry['sources'] ?? []));
            $minify = Assert::boolean($entry['minify'] ?? false);
            if (in_array($target, $sources, true)) {
                throw new InvalidArgumentException(sprintf(
                    'Asset build output "%s" cannot also be its source.',
                    $target,
                ));
            }

            $extension = pathinfo($logicalPath, PATHINFO_EXTENSION);
            if ($extension === 'css' && count($sources) === 1 && str_ends_with($sources[0], '.scss')) {
                $importPaths = $this->resolvePaths(Assert::isList($entry['import_paths'] ?? []));
                $style = $minify ? OutputStyle::COMPRESSED : OutputStyle::EXPANDED;
                $outputs[$target] = $this->compileScss($sources[0], $importPaths, $style);
                continue;
            }

            foreach ($sources as $source) {
                Assert::endsWith(
                    $source,
                    '.' . $extension,
                    'Bundle sources must use the output file extension. Got %s.',
                );
                Assert::file($source);
            }

            if ($extension === 'css') {
                $outputs[$target] = $this->esbuild->compile($target, ['sources' => $sources, 'minify' => $minify]);
                continue;
            }

            $script = implode("\n;\n", array_map($this->files->readFile(...), $sources));
            $outputs[$target] = $minify ? $this->esbuild->compile($target, ['script' => $script]) : $script;
        }

        foreach ($outputs as $target => $content) {
            $this->files->dumpFile($target, $content);
        }
    }

    /**
     * @param list<mixed> $paths
     * @return list<string>
     */
    private function resolvePaths(array $paths): array
    {
        return array_map(fn(mixed $path): string => Path::makeAbsolute(
            Assert::stringNotEmpty($path),
            $this->projectDir,
        ), $paths);
    }

    /** @param list<string> $importPaths */
    private function compileScss(string $source, array $importPaths, OutputStyle $style): string
    {
        $compiler = new Compiler();
        $bootstrap = Assert::stringNotEmpty(InstalledVersions::getInstallPath('twbs/bootstrap'));
        $compiler->setImportPaths([...$importPaths, $bootstrap . '/scss']);
        $compiler->setQuietDeps(true);
        $compiler->setOutputStyle($style);

        return $compiler->compileFile(Assert::file($source))->getCss();
    }
}
