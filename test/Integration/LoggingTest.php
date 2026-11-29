<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Jield\Log\ConfigProvider;
use Jield\Log\Module;
use Jield\Mvc\Service\ServiceManagerConfig;
use Laminas\ConfigAggregator\ConfigAggregator;
use Laminas\ServiceManager\ServiceManager;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithEnvironmentVariable;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class LoggingTest extends TestCase
{
    #[DataProvider('defaultDestinations')]
    public function testMvcModuleResolvesTheDefaultLogger(?string $environment, string $stream, Level $level): void
    {
        $previousEnvironment = getenv('APP_ENV');
        putenv($environment === null ? 'APP_ENV' : 'APP_ENV=' . $environment);

        try {
            $container = new ServiceManager();
            new ServiceManagerConfig()->configureServiceManager($container);
            $container->setService('ApplicationConfig', [
                'modules' => [Module::class],
                'module_listener_options' => [],
            ]);
            $container->get('ModuleManager')->loadModules();

            $logger = $container->get(LoggerInterface::class);
            self::assertInstanceOf(Logger::class, $logger);
            self::assertSame($logger, $container->get('logger'));
            self::assertSame($logger, $container->get(Logger::class));

            [$handler] = $logger->getHandlers();
            self::assertInstanceOf(StreamHandler::class, $handler);
            self::assertSame($stream, $handler->getUrl());
            self::assertSame($level, $handler->getLevel());
        } finally {
            putenv($previousEnvironment === false ? 'APP_ENV' : 'APP_ENV=' . $previousEnvironment);
        }
    }

    public static function defaultDestinations(): iterable
    {
        yield 'development' => ['dev', getcwd() . '/var/log/dev.log', Level::Debug];
        yield 'production' => ['prod', 'php://stderr', Level::Warning];
        yield 'unset' => [null, getcwd() . '/data/log/app.log', Level::Debug];
    }

    #[WithEnvironmentVariable('APP_ENV', 'prod')]
    public function testNamedChannelWritesToTheConfiguredFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'jield-log-');
        self::assertIsString($path);

        try {
            $config = new ConfigAggregator([
                ConfigProvider::class,
                static fn (): array => ['monolog' => [
                    'loggers' => ['billing' => ['handlers' => ['default']]],
                    'handlers' => ['default' => ['options' => ['stream' => $path, 'level' => 'info']]],
                ]],
            ])->getMergedConfig();
            $container = new ServiceManager($config['dependencies']);
            $container->setService('config', $config);

            $logger = $container->get(Logger::class . '.billing');
            $logger->debug('Ignored');
            $logger->info('Imported order {orderId}', ['orderId' => 42]);
            $logger->close();

            $log = file_get_contents($path);
            self::assertIsString($log);
            self::assertStringContainsString('billing.INFO: Imported order 42 {"orderId":42}', $log);
            self::assertStringNotContainsString('Ignored', $log);
        } finally {
            unlink($path);
        }
    }
}
