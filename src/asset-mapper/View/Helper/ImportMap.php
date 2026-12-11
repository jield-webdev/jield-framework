<?php

declare(strict_types=1);

namespace Jield\AssetMapper\View\Helper;

use RuntimeException;
use Symfony\Component\AssetMapper\CompiledAssetMapperConfigReader;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\AssetMapper\ImportMap\ImportMapRenderer;

final readonly class ImportMap
{
    public function __construct(
        private ImportMapRenderer $renderer,
        private CompiledAssetMapperConfigReader $metadata,
    ) {
    }

    /**
     * @param string|list<string> $entryPoint
     * @param array<string, string|bool> $attributes
     */
    public function __invoke(string|array $entryPoint, array $attributes = []): string
    {
        if (!$this->metadata->configExists(ImportMapGenerator::IMPORT_MAP_CACHE_FILENAME)) {
            throw new RuntimeException('Compiled import map is missing. Run vendor/bin/laminas asset-map:compile.');
        }

        return $this->renderer->render($entryPoint, $attributes);
    }
}
