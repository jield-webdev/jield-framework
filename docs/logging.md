# Jield Log

Jield Log configures Monolog 3 for applications using Laminas ServiceManager.
Add `Jield\Log\Module::class` to the `modules` list in `config/application.config.php`.
If you assemble the container with Laminas ConfigAggregator, register
`Jield\Log\ConfigProvider::class`, pass the merged `dependencies` to the service
manager, and register the full merged configuration as `config`.

Use `Psr\Log\LoggerInterface` in your services and resolve it from the container in
their factories. The `logger` and `Monolog\Logger::class` service IDs resolve to
the same default logger on the `app` channel.

```php
use Psr\Log\LoggerInterface;

$logger = $container->get(LoggerInterface::class);
$logger->info('Imported order {orderId}', ['orderId' => 42]);
```

Monolog substitutes `{orderId}` in the message and keeps the value in the
record's context.

## Where records go

Set `APP_ENV` in the PHP process environment to select the default destination.
Jield follows Symfony's development-file and production-stderr convention.
[Symfony's Monolog documentation](https://symfony.com/doc/current/logging.html#where-logs-are-stored)

| `APP_ENV` | Destination | Minimum level |
| --- | --- | --- |
| `dev` | `var/log/dev.log` | `debug` |
| `prod` | PHP standard error (`php://stderr`) | `warning` |
| Unset or any other value | `data/log/app.log` | `debug` |

The default stream writes a text line for each accepted record, including its
timestamp, channel, level, message, and context. Monolog resolves relative paths
from PHP's working directory when the logger is created. Start PHP in the
application root or configure an absolute path. Monolog creates missing log
directories on the first write if the PHP process can write to the parent
directory, then appends records to the file. Manage file rotation with a tool such
as `logrotate`. On stderr, the process supervisor or container runtime controls
collection and retention.

## Configure a destination

To write production records to a file, set `APP_ENV=prod` and add the following to
`config/autoload/logging.local.php`. Clear any merged configuration cache after
changing logging configuration or upgrading from a version with the old defaults.

```php
<?php

return [
    'monolog' => [
        'handlers' => [
            'default' => [
                'options' => [
                    'stream' => dirname(__DIR__, 2) . '/var/log/prod.log',
                    'level' => 'warning',
                ],
            ],
        ],
    ],
];
```

`stream` accepts a file path or a PHP stream such as `php://stderr`. When you
explicitly set `stream`, the minimum level defaults to `debug` unless you also
set `level`.

## Named channels

Add a channel under `monolog.loggers` and list the handlers it should use. This
example adds a `billing` channel that shares the default destination.

```php
<?php

return [
    'monolog' => [
        'loggers' => [
            'billing' => ['handlers' => ['default']],
        ],
    ],
];
```

Fetch it with `$container->get(\Monolog\Logger::class . '.billing')`. To give a
channel its own file, add a named handler under `monolog.handlers` with
`type` set to `stream` and your desired `options`, then use that handler name
in the channel's `handlers` list. Set `monolog.default_logger` to use a different
channel for the `LoggerInterface` service.

## Database logging with Doctrine

Fetch `\Monolog\Logger::class . '.db'` from the container to use the built-in
database channel. It uses the `doctrine.connection.orm_default` DBAL connection
to insert records at `error` level and higher into `application_log`. The
handler writes directly to that table, whose schema differs from the legacy
ErrorHero ORM entity.

Create the table in your application's Doctrine migration. In `up(Schema $schema)`,
where `Schema` is `Doctrine\DBAL\Schema\Schema`, add the following.

```php
$table = $schema->createTable('application_log');
$table->addColumn('id', 'integer', ['autoincrement' => true]);
$table->setPrimaryKey(['id']);
$table->addColumn('channel', 'string', ['length' => 191]);
$table->addColumn('level', 'integer');
$table->addColumn('level_name', 'string', ['length' => 16]);
$table->addColumn('message', 'text');
$table->addColumn('context', 'text');
$table->addColumn('extra', 'text');
$table->addColumn('created_at', 'datetime');
```

`context` and `extra` store JSON text. Override `connection`, `table`, or `level`
under `monolog.handlers.doctrine.options` to use a different connection, table,
or threshold.

## Laminas Messenger

Use `\Psr\Log\LoggerInterface::class` as the logger service ID to use Jield's
default destination, or `\Monolog\Logger::class . '.db'` to use the database
channel. Set `symfony.messenger.logger` for the worker and its retry and failure
listeners, and `symfony.messenger.buses.<bus-id>.logger` for each bus's middleware.

If those settings still use `ErrorHeroModuleLogger`, add the following to the
application's `config/autoload/logging.local.php` to keep that ID and write to
both the default destination and Doctrine.

```php
<?php

return [
    'service_manager' => [
        'aliases' => [
            'ErrorHeroModuleLogger' => \Monolog\Logger::class . '.messenger',
        ],
    ],
    'monolog' => [
        'loggers' => [
            'messenger' => ['handlers' => ['doctrine', 'default']],
        ],
    ],
];
```

Messenger logs routine sends and successful handling at `info`, and retry
warnings at `warning`. Set `monolog.handlers.doctrine.options.level` to `info`
to store those records too. After applying the table migration and changing the
configuration, clear the merged configuration cache if enabled and restart any
running Messenger workers.

## Migrate from Laminas Log

Replace the `Laminas\Log` module entry with `Jield\Log\Module::class`. Use
`Psr\Log\LoggerInterface` for logger type hints and PSR-3 methods such as
`error()` in place of `err()`. For `log()`, pass a PSR-3 level such as
`Psr\Log\LogLevel::ERROR` in place of a Laminas numeric priority. Convert
Laminas writers to `monolog.handlers` and assign those handlers to the relevant
channels. Once the application uses Jield Log, remove its direct dependency on
`laminas/laminas-log` or the installed fork.
