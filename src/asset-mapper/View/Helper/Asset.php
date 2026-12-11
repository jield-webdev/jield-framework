<?php

declare(strict_types=1);

namespace Jield\AssetMapper\View\Helper;

use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\AssetMapper\AssetMapper;
use Symfony\Component\AssetMapper\CompiledAssetMapperConfigReader;
use Webmozart\Assert\Assert;

final readonly class Asset
{
    public function __construct(
        private CompiledAssetMapperConfigReader $metadata,
    ) {
    }

    /** @return non-empty-string */
    public function __invoke(string $logicalPath): string
    {
        if (!$this->metadata->configExists(AssetMapper::MANIFEST_FILE_NAME)) {
            throw new RuntimeException('Asset manifest is missing. Run vendor/bin/laminas asset-map:compile.');
        }

        $manifest = $this->metadata->loadConfig(AssetMapper::MANIFEST_FILE_NAME);
        /** @mago-var mixed $publicPath */
        $publicPath = $manifest[$logicalPath] ?? null;
        if ($publicPath === null) {
            throw new InvalidArgumentException(sprintf(
                'Asset "%s" is missing from the compiled asset map.',
                $logicalPath,
            ));
        }

        $parts = explode('/', Assert::string($publicPath));

        return Assert::stringNotEmpty(implode('/', array_map(rawurlencode(...), $parts)));
    }
}
