<?php

declare(strict_types=1);

use Jield\Migration\Rector\IsolateSolrQueryRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withSets([dirname(__DIR__, 4) . '/tools/jield-migration/search-rector.php'])
    ->withConfiguredRule(IsolateSolrQueryRector::class, [
        'Fixture\ProjectSearch' => [
            'prepare' => ['prepare'],
            'execute' => ['find'],
            'extend' => ['publicSearch' => 'prepare'],
        ],
    ]);
