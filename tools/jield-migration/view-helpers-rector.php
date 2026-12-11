<?php

declare(strict_types=1);

use Jield\Migration\Rector\MigrateViewAssetHelpersRector;
use Rector\Config\RectorConfig;

require_once __DIR__ . '/rector/MigrateViewAssetHelpersRector.php';

return static function (RectorConfig $config): void {
    $config->fileExtensions(['php', 'phtml']);
    $config->rule(MigrateViewAssetHelpersRector::class);
};
