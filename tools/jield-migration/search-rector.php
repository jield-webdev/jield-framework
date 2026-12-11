<?php

declare(strict_types=1);

use Jield\Migration\Rector\MigrateSolrQueryBuilderRector;
use Rector\Config\RectorConfig;

require_once __DIR__ . '/rector/MigrateSolrQueryBuilderRector.php';
require_once __DIR__ . '/rector/IsolateSolrQueryRector.php';

return static function (RectorConfig $config): void {
    $config->rule(MigrateSolrQueryBuilderRector::class);
};
