<?php

declare(strict_types=1);

use Jield\Migration\Rector\InjectInputFilterFactoryRector;
use Jield\Migration\Rector\MigrateInputFilterFactoryConfigRector;
use Jield\Migration\Rector\MigrateViewAssetHelpersRector;
use Jield\Migration\Rector\NarrowInputBeforeSetRequiredRector;
use Jield\Migration\Rector\RemoveFlushArgumentsRector;
use Jield\Migration\Rector\RemoveQueryBuilderDistinctStringArgumentRector;
use Jield\Migration\Rector\RemoveSelectAndAddGroupByArgumentNamesRector;
use Jield\Migration\Rector\RenameNamedArgumentsRector;
use Jield\Migration\Rector\RenameServiceLocatorGetArgumentRector;
use Jield\Migration\Rector\RenameTcpdfNamedArgumentsRector;
use Jield\Migration\Rector\ReplaceEntityManagerPropertyFetchRector;
use Jield\Migration\Rector\UseSortDirectionRector;
use Jield\Migration\Rector\UpgradePaginatorRector;
use Rector\Config\RectorConfig;

return static function (RectorConfig $config): void {
    (require __DIR__ . '/mail-rector.php')($config);
    require_once __DIR__ . '/rector/RenameNamedArgumentsRector.php';
    require_once __DIR__ . '/rector/RenameServiceLocatorGetArgumentRector.php';
    require_once __DIR__ . '/rector/RenameTcpdfNamedArgumentsRector.php';
    require_once __DIR__ . '/rector/UpgradePaginatorRector.php';
    require_once __DIR__ . '/rector/ReplaceEntityManagerPropertyFetchRector.php';
    require_once __DIR__ . '/rector/InjectInputFilterFactoryRector.php';
    require_once __DIR__ . '/rector/MigrateInputFilterFactoryConfigRector.php';
    require_once __DIR__ . '/rector/MigrateViewAssetHelpersRector.php';
    require_once __DIR__ . '/rector/NarrowInputBeforeSetRequiredRector.php';
    require_once __DIR__ . '/rector/RemoveFlushArgumentsRector.php';
    require_once __DIR__ . '/rector/RemoveQueryBuilderDistinctStringArgumentRector.php';
    require_once __DIR__ . '/rector/RemoveSelectAndAddGroupByArgumentNamesRector.php';
    require_once __DIR__ . '/rector/UseSortDirectionRector.php';
    require_once __DIR__ . '/rector/ReadJsonFormMessagesRector.php';
    require_once __DIR__ . '/rector/ReadValidatedFormValueRector.php';

    $config->ruleWithConfiguration(RenameNamedArgumentsRector::class, require __DIR__ . '/rector/named-arguments.php');
    $config->rule(RenameServiceLocatorGetArgumentRector::class);
    $config->rule(RenameTcpdfNamedArgumentsRector::class);
    $config->rule(UpgradePaginatorRector::class);
    $config->rule(ReplaceEntityManagerPropertyFetchRector::class);
    $config->rule(InjectInputFilterFactoryRector::class);
    $config->rule(MigrateInputFilterFactoryConfigRector::class);
    $config->rule(MigrateViewAssetHelpersRector::class);
    $config->rule(NarrowInputBeforeSetRequiredRector::class);
    $config->rule(RemoveFlushArgumentsRector::class);
    $config->rule(RemoveQueryBuilderDistinctStringArgumentRector::class);
    $config->rule(RemoveSelectAndAddGroupByArgumentNamesRector::class);
    $config->rule(UseSortDirectionRector::class);
    $config->rule(\Jield\Migration\Rector\ReadJsonFormMessagesRector::class);
    $config->rule(\Jield\Migration\Rector\ReadValidatedFormValueRector::class);


};
