<?php

declare(strict_types=1);

use Jield\Migration\Rector\MigrateLaminasMailRector;
use Rector\Config\RectorConfig;

require_once __DIR__ . '/rector/MailStatementPatterns.php';
require_once __DIR__ . '/rector/MigrateLaminasMailRector.php';

return static function (RectorConfig $config): void {
    $config->rule(MigrateLaminasMailRector::class);
};
