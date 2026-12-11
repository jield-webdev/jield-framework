<?php

declare(strict_types=1);

namespace Jield\AssetMapper;

use Composer\InstalledVersions;
use InvalidArgumentException;
use Jield\AssetMapper\Command\CompileAssetsCommand;
use Jield\AssetMapper\View\Helper\Asset;
use Jield\AssetMapper\View\Helper\ImportMap;
use Jield\Stdlib\Service;
use Laminas\ServiceManager\Factory\FactoryInterface;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\AssetMapper\AssetMapper;
use Symfony\Component\AssetMapper\AssetMapperCompiler;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\AssetMapperRepository;
use Symfony\Component\AssetMapper\Command\AssetMapperCompileCommand;
use Symfony\Component\AssetMapper\Command\DebugAssetMapperCommand;
use Symfony\Component\AssetMapper\Command\ImportMapInstallCommand;
use Symfony\Component\AssetMapper\Command\ImportMapRequireCommand;
use Symfony\Component\AssetMapper\CompiledAssetMapperConfigReader;
use Symfony\Component\AssetMapper\Compiler\CssAssetUrlCompiler;
use Symfony\Component\AssetMapper\Compiler\JavaScriptImportPathCompiler;
use Symfony\Component\AssetMapper\Compiler\SourceMappingUrlsCompiler;
use Symfony\Component\AssetMapper\Factory\MappedAssetFactory;
use Symfony\Component\AssetMapper\ImportMap\ImportMapConfigReader;
use Symfony\Component\AssetMapper\ImportMap\ImportMapGenerator;
use Symfony\Component\AssetMapper\ImportMap\ImportMapManager;
use Symfony\Component\AssetMapper\ImportMap\ImportMapRenderer;
use Symfony\Component\AssetMapper\ImportMap\ImportMapVersionChecker;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageDownloader;
use Symfony\Component\AssetMapper\ImportMap\RemotePackageStorage;
use Symfony\Component\AssetMapper\ImportMap\Resolver\JsDelivrEsmResolver;
use Symfony\Component\AssetMapper\Path\LocalPublicAssetsFilesystem;
use Symfony\Component\AssetMapper\Path\PublicAssetsPathResolver;
use Symfony\Component\Filesystem\Path;
use Webmozart\Assert\Assert;

final class AssetMapperFactory implements FactoryInterface
{
    #[Override]
    public function __invoke(ContainerInterface $container, string $requestedName, ?array $options = null): object
    {
        $config = Assert::isArray(Service::config($container)['asset_mapper'] ?? []);
        $projectDir = Assert::stringNotEmpty(
            $config['project_dir'] ?? InstalledVersions::getRootPackage()['install_path'],
        );

        return match ($requestedName) {
            Asset::class => new Asset(Service::get($container, CompiledAssetMapperConfigReader::class)),
            ImportMap::class => new ImportMap(
                new ImportMapRenderer(Service::get($container, ImportMapGenerator::class)),
                Service::get($container, CompiledAssetMapperConfigReader::class),
            ),
            CompiledAssetMapperConfigReader::class => new CompiledAssetMapperConfigReader(Path::makeAbsolute(
                Assert::stringNotEmpty($config['metadata_dir'] ?? 'var/cache/asset-mapper'),
                $projectDir,
            )),
            AssetMapperInterface::class => $this->createMapper($container, $config),
            AssetMapperRepository::class => $this->createRepository($config, $projectDir),
            ImportMapConfigReader::class => new ImportMapConfigReader($projectDir . '/importmap.php', Service::get(
                $container,
                RemotePackageStorage::class,
            )),
            ImportMapGenerator::class => new ImportMapGenerator(
                Service::get($container, AssetMapperInterface::class),
                Service::get($container, CompiledAssetMapperConfigReader::class),
                Service::get($container, ImportMapConfigReader::class),
            ),
            RemotePackageStorage::class => new RemotePackageStorage($projectDir . '/assets/vendor'),
            JsDelivrEsmResolver::class => new JsDelivrEsmResolver(),
            RemotePackageDownloader::class => new RemotePackageDownloader(
                Service::get($container, RemotePackageStorage::class),
                Service::get($container, ImportMapConfigReader::class),
                Service::get($container, JsDelivrEsmResolver::class),
            ),
            CompileAssetsCommand::class => new CompileAssetsCommand(
                new AssetBuilder($projectDir, Assert::isArray($config['build'] ?? [])),
                static fn(): AssetMapperCompileCommand => Service::get($container, AssetMapperCompileCommand::class),
            ),
            AssetMapperCompileCommand::class => new AssetMapperCompileCommand(
                Service::get($container, CompiledAssetMapperConfigReader::class),
                Service::get($container, AssetMapperInterface::class),
                Service::get($container, ImportMapGenerator::class),
                new LocalPublicAssetsFilesystem(Path::makeAbsolute(
                    Assert::stringNotEmpty($config['public_dir'] ?? 'public'),
                    $projectDir,
                )),
                $projectDir,
                isDebug: false,
            ),
            DebugAssetMapperCommand::class => new DebugAssetMapperCommand(
                Service::get($container, AssetMapperInterface::class),
                Service::get($container, AssetMapperRepository::class),
                $projectDir,
            ),
            ImportMapInstallCommand::class => new ImportMapInstallCommand(
                Service::get($container, RemotePackageDownloader::class),
                $projectDir,
            ),
            ImportMapRequireCommand::class => $this->createRequireCommand($container, $projectDir),
            default => throw new InvalidArgumentException(sprintf('Unknown AssetMapper service "%s".', $requestedName)),
        };
    }

    private function createMapper(ContainerInterface $container, array $config): AssetMapperInterface
    {
        $prefix = Assert::string($config['public_prefix'] ?? '/assets/');
        if (!preg_match('~^/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+/?$~D', $prefix)) {
            throw new InvalidArgumentException(
                'asset_mapper.public_prefix must be an absolute URL path such as /assets/.',
            );
        }

        $importMapConfig = Service::get($container, ImportMapConfigReader::class);
        $logger = $container->has(LoggerInterface::class) ? Service::get($container, LoggerInterface::class) : null;
        $compiler = new AssetMapperCompiler(
            [
                new CssAssetUrlCompiler(logger: $logger),
                new SourceMappingUrlsCompiler(),
                new JavaScriptImportPathCompiler($importMapConfig, logger: $logger),
            ],
            static fn(): AssetMapperInterface => Service::get($container, AssetMapperInterface::class),
        );

        return new AssetMapper(
            Service::get($container, AssetMapperRepository::class),
            new MappedAssetFactory(
                new PublicAssetsPathResolver($prefix),
                $compiler,
                Service::get($container, RemotePackageStorage::class)->getStorageDir(),
            ),
            Service::get($container, CompiledAssetMapperConfigReader::class),
        );
    }

    private function createRepository(array $config, string $projectDir): AssetMapperRepository
    {
        $paths = Assert::isArray($config['paths'] ?? []);
        $directories = [];
        /** @mago-var mixed $namespace */
        foreach ($paths as $directory => $namespace) {
            $directory = Path::makeAbsolute(Assert::stringNotEmpty($directory), $projectDir);
            $namespace = trim(Assert::string($namespace), '/');
            if ($namespace !== '' && !preg_match('~^[A-Za-z0-9_-]+(?:/[A-Za-z0-9_-]+)*$~D', $namespace)) {
                throw new InvalidArgumentException(sprintf('Invalid AssetMapper namespace "%s".', $namespace));
            }

            $resolvedDirectory = realpath($directory);
            $directories[$resolvedDirectory === false ? $directory : $resolvedDirectory] = $namespace;
        }

        $defaultDirectory = $projectDir . '/assets';
        if (is_dir($defaultDirectory)) {
            $directories += [Assert::stringNotEmpty(realpath($defaultDirectory)) => ''];
        }

        return new AssetMapperRepository(
            $directories,
            $projectDir,
            array_map(Assert::string(...), Assert::isArray($config['excluded_patterns'] ?? [])),
        );
    }

    private function createRequireCommand(ContainerInterface $container, string $projectDir): ImportMapRequireCommand
    {
        $configReader = Service::get($container, ImportMapConfigReader::class);
        $downloader = Service::get($container, RemotePackageDownloader::class);

        return new ImportMapRequireCommand(
            new ImportMapManager(
                Service::get($container, AssetMapperInterface::class),
                $configReader,
                $downloader,
                Service::get($container, JsDelivrEsmResolver::class),
            ),
            new ImportMapVersionChecker($configReader, $downloader),
            $projectDir,
        );
    }
}
