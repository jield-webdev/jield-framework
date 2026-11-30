<?php

declare(strict_types=1);

use Jield\Migration\Rector\RenameNamedArgumentsRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSets([dirname(__DIR__, 2) . '/tools/jield-migration/rector.php'])
    ->withConfiguredRule(RenameNamedArgumentsRector::class, [
        [
            'types'   => ['Application\ReportRenderer'],
            'methods' => ['format' => ['values' => 'variables']],
        ],
    ]);
