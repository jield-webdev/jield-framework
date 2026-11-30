<?php

declare(strict_types=1);

use Jield\Migration\Rector\RenameNamedArgumentsRector;
use Jield\Migration\Rector\UpgradePaginatorRector;
use Rector\Config\RectorConfig;

return static function (RectorConfig $config): void {
    require_once __DIR__ . '/rector/RenameNamedArgumentsRector.php';
    require_once __DIR__ . '/rector/UpgradePaginatorRector.php';

    $config->ruleWithConfiguration(RenameNamedArgumentsRector::class, require __DIR__ . '/rector/named-arguments.php');
    $config->rule(UpgradePaginatorRector::class);
};
