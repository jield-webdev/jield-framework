<?php

declare(strict_types=1);

namespace Jield\AssetMapper;

use Jield\AssetMapper\Command\CompileAssetsCommand;
use Jield\AssetMapper\View\Helper\Asset;
use Jield\AssetMapper\View\Helper\ImportMap;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\AssetMapperRepository;
use Symfony\Component\AssetMapper\Command\AssetMapperCompileCommand;
use Symfony\Component\AssetMapper\Command\DebugAssetMapperCommand;
use Symfony\Component\AssetMapper\Command\ImportMapInstallCommand;
use Symfony\Component\AssetMapper\Command\ImportMapRequireCommand;
use Symfony\Component\AssetMapper\CompiledAssetMapperConfigReader;
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageDownloader;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageStorage;
use Symfony\Component\AssetMapper\ImportMap\Resolver\JsDelivrEsmResolver;

final class ConfigProvider
{
    public function __invoke(): array
    {
        $commands = [
            'asset-map:compile' => CompileAssetsCommand::class,
            'debug:asset-map' => DebugAssetMapperCommand::class,
            'importmap:install' => ImportMapInstallCommand::class,
            'importmap:require' => ImportMapRequireCommand::class,
        ];
        $services = [
            'factories' => array_fill_keys([
                Asset::class,
                AssetMapperCompileCommand::class,
                AssetMapperInterface::class,
                AssetMapperRepository::class,
                CompiledAssetMapperConfigReader::class,
                ImportMapConfigReader::class,
                ImportMapGenerator::class,
                JsDelivrEsmResolver::class,
                RemotePackageDownloader::class,
                RemotePackageStorage::class,
                ...array_values($commands),
            ], AssetMapperFactory::class),
        ];

        return [
            'service_manager' => $services,
            'dependencies' => $services,
            'view_helpers' => [
                'aliases' => [
                    'asset' => Asset::class,
                    'importmap' => ImportMap::class,
                ],
                'factories' => [
                    Asset::class => AssetMapperFactory::class,
                    ImportMap::class => AssetMapperFactory::class,
                ],
            ],
            'laminas-cli' => ['commands' => $commands],
        ];
    }
}
