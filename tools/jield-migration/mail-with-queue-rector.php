<?php

declare(strict_types=1);

use Jield\Migration\Rector\MigrateQueuedAttachmentsRector;
use Rector\Config\RectorConfig;

require_once __DIR__ . '/rector/MailStatementPatterns.php';
require_once __DIR__ . '/rector/MigrateQueuedAttachmentsRector.php';

return static function (RectorConfig $config): void {
    (require __DIR__ . '/mail-rector.php')($config);
    $config->rule(MigrateQueuedAttachmentsRector::class);
};
