<?php

declare(strict_types=1);

use Jield\Migration\Rector\InjectInputFilterFactoryRector;
use Jield\Migration\Rector\MigrateInputFilterFactoryConfigRector;
use Jield\Migration\Rector\NarrowInputBeforeSetRequiredRector;
use Jield\Migration\Rector\RenameNamedArgumentsRector;
use Jield\Migration\Rector\RenameServiceLocatorGetArgumentRector;
use Jield\Migration\Rector\RenameTcpdfNamedArgumentsRector;
use Jield\Migration\Rector\ReplaceEntityManagerPropertyFetchRector;
use Jield\Migration\Rector\UpgradePaginatorRector;
use Jield\Migration\Rector\RemoveFlushArgumentsRector;
use Rector\Config\RectorConfig;

return static function (RectorConfig $config): void {
    require_once __DIR__ . '/rector/RenameNamedArgumentsRector.php';
    require_once __DIR__ . '/rector/RenameServiceLocatorGetArgumentRector.php';
    require_once __DIR__ . '/rector/RenameTcpdfNamedArgumentsRector.php';
    require_once __DIR__ . '/rector/UpgradePaginatorRector.php';
    require_once __DIR__ . '/rector/ReplaceEntityManagerPropertyFetchRector.php';
    require_once __DIR__ . '/rector/InjectInputFilterFactoryRector.php';
    require_once __DIR__ . '/rector/MigrateInputFilterFactoryConfigRector.php';
    require_once __DIR__ . '/rector/NarrowInputBeforeSetRequiredRector.php';
    require_once __DIR__ . '/rector/RemoveFlushArgumentsRector.php';

    $config->ruleWithConfiguration(RenameNamedArgumentsRector::class, require __DIR__ . '/rector/named-arguments.php');
    $config->rule(RenameServiceLocatorGetArgumentRector::class);
    $config->rule(RenameTcpdfNamedArgumentsRector::class);
    $config->rule(UpgradePaginatorRector::class);
    $config->rule(ReplaceEntityManagerPropertyFetchRector::class);
    $config->rule(InjectInputFilterFactoryRector::class);
    $config->rule(MigrateInputFilterFactoryConfigRector::class);
    $config->rule(NarrowInputBeforeSetRequiredRector::class);
    $config->rule(RemoveFlushArgumentsRector::class);



};
