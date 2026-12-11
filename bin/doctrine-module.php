<?php

declare(strict_types=1);

use Jield\Mvc\Service\ServiceManagerConfig;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Stdlib\ArrayUtils;

$findApplicationRoot = static function (string $directory): ?string {
    while (!is_file($directory . '/config/application.config.php')) {
        $parent = dirname($directory);
        if ($parent === $directory) {
            return null;
        }
        $directory = $parent;
    }

    return $directory;
};

$jieldComposerAutoloadPath = $GLOBALS['_composer_autoload_path'] ?? null;
$vendorDirectory = $jieldComposerAutoloadPath === null ? __DIR__ : dirname($jieldComposerAutoloadPath);
$applicationRoot = $findApplicationRoot($vendorDirectory)
    ?? $findApplicationRoot(getcwd() ?: __DIR__);

if ($applicationRoot === null || !chdir($applicationRoot)) {
    fwrite(STDERR, "Unable to locate config/application.config.php. Run doctrine-module from your Jield application.\n");
    exit(1);
}

if (is_readable('./init_autoloader.php')) {
    require_once './init_autoloader.php';
}
require_once __DIR__ . '/../autoload.php';

$configuration = require './config/application.config.php';
if (is_file('config/development.config.php')) {
    $configuration = ArrayUtils::merge($configuration, require './config/development.config.php');
}

$services = new ServiceManager();
new ServiceManagerConfig($configuration['service_manager'] ?? [])->configureServiceManager($services);
$services->setService('ApplicationConfig', $configuration);
$services->get('ModuleManager')->loadModules();
$cli = $services->get('doctrine.cli');
exit($cli->run());
