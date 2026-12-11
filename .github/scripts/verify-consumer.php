<?php

declare(strict_types=1);

require __DIR__ . '/vendor/jield/framework/autoload.php';

if (\Composer\InstalledVersions::getPrettyVersion('jield/framework') !== $argv[1]) {
    throw new RuntimeException('Composer installed an unexpected framework version.');
}

if (
    !is_a(\Laminas\Stdlib\SplPriorityQueue::class, \Jield\Stdlib\SplPriorityQueue::class, true)
    || !is_a(\Laminas\Router\RouteMatch::class, \Jield\Mvc\Router\RouteMatch::class, true)
) {
    throw new RuntimeException('The application bootstrap did not register the compatibility adapters.');
}

$form = new \Jield\Form\Form('consumer');
$form->add(['name' => 'title', 'type' => \Jield\Form\Element\Text::class]);
$form->setData(['title' => 'Composer alpha']);
if (!$form->isValid() || $form->getData()['title'] !== 'Composer alpha') {
    throw new RuntimeException('The installed form integration failed.');
}

mkdir(__DIR__ . '/config');
file_put_contents(__DIR__ . '/config/application.config.php', <<<'PHP'
<?php
return [
    'modules' => ['DoctrineModule', 'DoctrineORMModule'],
    'module_listener_options' => [],
    'service_manager' => [
        'factories' => [
            'doctrine.entitymanager.orm_default' => static function (): \Doctrine\ORM\EntityManager {
                $configuration = \Doctrine\ORM\ORMSetup::createAttributeMetadataConfiguration([], true);
                $configuration->enableNativeLazyObjects(true);
                $configuration->setMetadataDriverImpl(new \Doctrine\Persistence\Mapping\Driver\MappingDriverChain());

                return new \Doctrine\ORM\EntityManager(
                    \Doctrine\DBAL\DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]),
                    $configuration,
                );
            },
        ],
    ],
];
PHP);

$process = proc_open(
    [PHP_BINARY, __DIR__ . '/vendor/bin/doctrine-module', 'list', '--raw'],
    [STDIN, ['pipe', 'w'], STDERR],
    $pipes,
    __DIR__,
);
if (!is_resource($process)) {
    throw new RuntimeException('Could not launch the Composer-installed doctrine-module executable.');
}
$commands = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($process) !== 0 || $commands === false) {
    throw new RuntimeException('The Composer-installed doctrine-module executable failed.');
}
foreach (['dbal:reserved-words', 'dbal:run-sql', 'orm:validate-schema', 'migrations:migrate'] as $name) {
    if (!preg_match('/^' . preg_quote($name, '/') . '\s/m', $commands)) {
        throw new RuntimeException('The Doctrine CLI is missing ' . $name . '.');
    }
}
