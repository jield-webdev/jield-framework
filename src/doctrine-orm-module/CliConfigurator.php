<?php

declare(strict_types=1);

namespace DoctrineORMModule;

use Doctrine\ORM\Tools\Console\ConsoleRunner;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\ConnectionFromManagerProvider;
use Doctrine\ORM\Tools\Console\EntityManagerProvider\SingleManagerProvider;
use DoctrineORMModule\Command\ReservedWordsCommand;
use Jield\Stdlib\Service;
use Jield\Stdlib\Value;
use Psr\Container\ContainerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputOption;

/** Registers the ORM, DBAL and Migrations commands for the selected entity manager. */
class CliConfigurator
{
    public function __construct(
        private readonly ContainerInterface $container,
    ) {
    }

    /**
     * @throws \Psr\Container\ContainerExceptionInterface
     */
    public function configure(Application $cli): void
    {
        $arguments = new ArgvInput();
        /** @mago-var mixed $managerName */
        $managerName = $arguments->getParameterOption('--object-manager', 'doctrine.entitymanager.orm_default');
        $provider = new SingleManagerProvider(
            \Webmozart\Assert\Assert::isInstanceOf(
                $this->container->get(\Webmozart\Assert\Assert::string($managerName)),
                \Doctrine\ORM\EntityManagerInterface::class,
            ),
            \Webmozart\Assert\Assert::string($managerName),
        );
        ConsoleRunner::addCommands($cli, $provider);
        if (!$cli->has('dbal:reserved-words')) {
            $cli->addCommand(new ReservedWordsCommand(new ConnectionFromManagerProvider($provider)));
        }

        /** @mago-var mixed $config */
        $config = $this->container->get('config');
        $migrationCommands = Value::stringKeyedArray($config['doctrine']['migrations_cmd'] ?? []);
        foreach (array_keys($migrationCommands) as $name) {
            $cli->addCommand(Service::get($this->container, Command::class, 'doctrine.migrations_cmd.' . $name));
        }

        foreach ($cli->all() as $command) {
            $command
                ->getDefinition()
                ->addOption(
                    new InputOption(
                        'object-manager',
                        null,
                        InputOption::VALUE_OPTIONAL,
                        'The container service name of the entity manager.',
                        $managerName,
                    ),
                );
        }
    }
}
