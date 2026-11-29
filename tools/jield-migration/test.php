#!/usr/bin/env php
<?php

declare(strict_types=1);

define('JIELD_MIGRATION_LIBRARY', true);
require __DIR__ . '/migrate.php';

$map = json_decode(file_get_contents(__DIR__ . '/mapping.json'), true, flags: JSON_THROW_ON_ERROR);
$temporary = sys_get_temp_dir() . '/jield-migration-tests-' . bin2hex(random_bytes(6));
mkdir($temporary, 0700);
$checks = 0;
$check = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$write = static function (string $relative, string $source) use ($temporary): void {
    $filename = $temporary . '/' . $relative;
    if (!is_dir(dirname($filename))) {
        mkdir(dirname($filename), 0700, true);
    }
    file_put_contents($filename, $source);
};
$read = static fn(string $relative): string => file_get_contents($temporary . '/' . $relative);

try {
    $composer = [
        'name' => 'example/application',
        'license' => 'MIT',
        'require' => [
            'php' => '^8.5',
            'ext-json' => '*',
            'ext-fileinfo' => '*',
            'laminas/laminas-stdlib' => '^3',
            'laminas/laminas-form' => '^3',
            'laminas/laminas-servicemanager' => '^3',
            'doctrine/doctrine-orm-module' => '^6',
            'symfony/doctrine-messenger' => '^7',
            'jield-webdev/jield-api-tools' => '^1',
            'laminas/laminas-component-installer' => '^3',
            'example/independent' => '^2',
        ],
        'require-dev' => [
            'laminas/laminas-test' => '^4',
            'phpunit/phpunit' => '^13',
            'iteaoffice/testing' => '^5',
        ],
        'config' => [
            'allow-plugins' => ['laminas/laminas-component-installer' => true, 'php-http/discovery' => true],
        ],
        'extra' => ['empty' => (object) [], 'laminas' => ['module' => 'LaminasBootstrap5']],
        'autoload' => ['psr-4' => ['Example\\' => 'src/']],
    ];
    $json = json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    // Match the two-space style used by this application.
    $json = preg_replace_callback('/^( +)/m', static fn(array $match): string => str_repeat(' ', intdiv(strlen($match[1]), 2)), $json);
    $write('composer.json', $json);
    $write('composer.lock', '{"untouched":true}');
    $write('src/Example.php', <<<'PHP'
<?php

use Laminas\Form\{Form as BaseForm, Element\Text};
use Laminas\View\{Model\JsonModel, Model\ModelInterface};
use Laminas\View as View;
use Laminas\Mvc as MvcNamespace;
use BjyAuthorize\Service\Authorize as BjyAuthorize;
use Laminas\Navigation\Page\Mvc;
use Laminas\Log\LoggerAbstractServiceFactory, BjyAuthorize\Service\Authorize;
use Laminas\ServiceManager\ServiceManager;
use Laminas\Form\Element\Captcha;
use Other\Laminas\Form\Form as OtherForm;
use function ErrorHeroModule\detectMessageContentType;

// No application code is executed during planning or syntax checking.
file_put_contents(__DIR__ . '/../executed', 'bad');
$a = new BaseForm();
$b = new BjyAuthorize();
$c = new View\Model\JsonModel();
$d = new View\Helper\EscapeHtml();
$factory = MvcNamespace\Service\ApplicationFactory::class;
$page = Mvc::class;
$logger = LoggerAbstractServiceFactory::class;
$authorize = Authorize::class;
$name = 'Laminas\Form\Form';
$escaped = 'Laminas\\Form\\Form';
$fullyQualified = \Laminas\Mvc\Application::class;
$untouched = 'Other\Laminas\Form\Form';
$boundary = 'Laminas\Formidable\Form';

PHP);
    $write('config/application.config.php', <<<'PHP'
<?php
return ['modules' => [
    'BjyAuthorize',
    'Jield\\Authorize',
    'Laminas\\Form',
    // Preserve this comment while removing the duplicate module.
    'Laminas\Form',
]];

PHP);
    $write('public/index.php', "<?php\nrequire __DIR__ . '/../vendor/autoload.php';\n");
    $write('bin/run', "#!/usr/bin/env php\n<?php\nuse Laminas\\Mvc\\Application;\n");
    $write('config/classes.json', json_encode(['class' => 'Laminas\\Form\\Form', 'module' => 'AssetManager']));
    $write('phpstan.neon', "parameters:\n    ignoreErrors:\n        - '#Laminas\\\\Form\\\\Form#'\n");
    $write('view/example.twig', "{{ class('Laminas\\\\Form\\\\Form') }}\n");
    $write('config/quoted.yaml', "module: \"AssetManager\"\n");
    $write('vendor/vendor.php', '<?php use Laminas\\Form\\Form;');
    $write('module/example/vendor/nested.php', '<?php use Laminas\\Form\\Form;');
    $write('data/cache/cached.php', '<?php use Laminas\\Form\\Form;');
    $write('node_modules/ignored.php', '<?php use Laminas\\Form\\Form;');
    $outside = $temporary . '-outside.php';
    file_put_contents($outside, '<?php use Laminas\\Form\\Form;');
    symlink($outside, $temporary . '/src/link.php');
    symlink(dirname(__DIR__), $temporary . '/linked-tools');

    $migration = new JieldMigration($temporary, $map);
    $report = $migration->plan();
    $check($read('composer.json') === $json, 'Dry-run modified Composer.');
    $check(!file_exists($temporary . '/config/container.php'), 'Dry-run created a container.');
    $check(!file_exists($temporary . '/executed'), 'Planning executed application code.');
    $check(isset($report['warnings']['src/Example.php']), 'Unknown removed class was not reported.');
    $check(in_array('bin/run', $report['files'], true), 'Extensionless PHP entry point was skipped.');
    $migration->apply();

    $result = json_decode($read('composer.json'));
    $check($result->require->{'jield/framework'} === $map['framework']['version'], 'Missing framework requirement.');
    $check(!isset($result->require->{'laminas/laminas-form'}), 'Bundled Form dependency was retained.');
    $check(!isset($result->require->{'laminas/laminas-servicemanager'}), 'Old SM constraint was retained.');
    $check(!isset($result->require->{'doctrine/doctrine-orm-module'}), 'Bundled Doctrine module was retained.');
    $check(!isset($result->require->{'symfony/doctrine-messenger'}), 'Framework runtime dependency was retained.');
    $check(!isset($result->{'require-dev'}->{'laminas/laminas-test'}), 'Bundled dev dependency was retained.');
    $check($result->{'require-dev'}->{'phpunit/phpunit'} === '^13', 'Framework dev requirements leaked into the consumer.');
    $check($result->{'require-dev'}->{'iteaoffice/testing'} === '^5', 'Unbundled testing package was silently removed.');
    $check($result->require->{'example/independent'} === '^2', 'Unrelated dependency was removed.');
    $check($result->require->{'ext-json'} === '*', 'Platform requirement was removed.');
    $check($result->require->{'ext-fileinfo'} === '*', 'Shared extension requirement was removed.');
    $check(
        $result->require->{'laminas/laminas-stdlib'} === $map['framework']['require']['laminas/laminas-stdlib'],
        'Root-only alias was lost.',
    );
    $check($result->{'minimum-stability'} === 'dev' && $result->{'prefer-stable'}, 'Alpha stability settings missing.');
    $check($result->extra->empty instanceof stdClass, 'Empty JSON object changed to an array.');
    $check($result->extra->laminas->module === 'Jield\\Bootstrap5', 'Composer module metadata not converted.');
    $check(str_contains($read('composer.json'), "\n  \"require\""), 'JSON indentation changed.');
    $check(!isset($result->config->{'allow-plugins'}->{'laminas/laminas-component-installer'}), 'Old installer plugin permission remains.');
    $check($result->config->{'allow-plugins'}->{'php-http/discovery'}, 'Unrelated plugin permission changed.');

    $php = $read('src/Example.php');
    foreach ([
        'use Jield\\Form\\Form as BaseForm;',
        'use Jield\\Form\\Element\\Text;',
        'use Jield\\Mvc\\View\\Model\\JsonModel;',
        'use Laminas\\View\\Model\\ModelInterface;',
        'use Jield\\Authorize\\Service\\AuthorizeService as BjyAuthorize;',
        'use Jield\\Mvc\\Navigation\\MvcPage as Mvc;',
        'use Jield\\Log\\Factory\\LoggerAbstractFactory as LoggerAbstractServiceFactory, Jield\\Authorize\\Service\\AuthorizeService as Authorize;',
        'LoggerAbstractServiceFactory::class',
        'new BjyAuthorize()',
        'new \\Jield\\Mvc\\View\\Model\\JsonModel()',
        'new View\\Helper\\EscapeHtml()',
        '\\Jield\\Mvc\\Factory\\ApplicationFactory::class',
        'use Laminas\\ServiceManager\\ServiceManager;',
        'use Laminas\\Form\\Element\\Captcha;',
        'use Other\\Laminas\\Form\\Form as OtherForm;',
        'use function Jield\\ErrorHandler\\detectMessageContentType;',
        "'Jield\\Form\\Form'",
        "'Jield\\\\Form\\\\Form'",
        '\\Jield\\Mvc\\Application::class',
        "'Other\\Laminas\\Form\\Form'",
        "'Laminas\\Formidable\\Form'",
    ] as $expected) {
        $check(str_contains($php, $expected), 'Missing expected PHP output: ' . $expected);
    }
    $modules = require $temporary . '/config/application.config.php';
    $check($modules['modules'] === ['Jield\\Authorize', 'Jield\\Form'], 'Module list was not deduplicated correctly.');
    $check(str_contains($read('config/application.config.php'), 'Preserve this comment'), 'Comment was deleted.');
    $check(str_contains($read('public/index.php'), '../vendor/jield/framework/autoload.php'), 'Web bootstrap missing.');
    $check(str_contains($read('config/container.php'), 'Jield\\Mvc\\Service\\ServiceManagerConfig'), 'CLI container missing.');
    token_get_all($read('config/container.php'), TOKEN_PARSE);
    $check(json_decode($read('config/classes.json'))->class === 'Jield\\Form\\Form', 'JSON escaping broke.');
    $check(json_decode($read('config/classes.json'))->module === 'Jield\\AssetManager', 'Plain module in JSON was not escaped correctly.');
    $check(str_contains($read('phpstan.neon'), 'Jield\\\\Form\\\\Form'), 'Regex escaping broke.');
    $check(str_contains($read('view/example.twig'), 'Jield\\\\Form\\\\Form'), 'Twig escaping broke.');
    $check($read('config/quoted.yaml') === "module: \"AssetManager\"\n", 'Introduced an unescaped namespace into YAML.');
    $check(isset($report['warnings']['config/quoted.yaml']), 'Unqualified YAML module was not reported.');
    foreach (['vendor/vendor.php', 'module/example/vendor/nested.php', 'data/cache/cached.php', 'node_modules/ignored.php', 'src/link.php'] as $ignored) {
        $check(str_contains($read($ignored), 'Laminas\\Form\\Form'), 'Excluded file changed: ' . $ignored);
    }
    $check($read('composer.lock') === '{"untouched":true}', 'Lock file was modified.');
    $second = new JieldMigration($temporary, $map);
    $check($second->plan()['files'] === [], 'Second run was not idempotent.');

    // Concurrent edits must abort before any write, including composer.json.
    $write('src/Concurrent.php', '<?php use Laminas\\Mvc\\Application;');
    $concurrent = new JieldMigration($temporary, $map);
    $concurrent->plan();
    $write('src/Concurrent.php', '<?php // changed by the user');
    try {
        $concurrent->apply();
        $check(false, 'Concurrent edit was overwritten.');
    } catch (RuntimeException $exception) {
        $check(str_contains($exception->getMessage(), 'File changed'), 'Unexpected concurrent edit failure.');
    }

    // Syntax failure during preflight leaves the whole project untouched.
    $write('src/Broken.php', '<?php function broken(');
    $beforeFailure = $read('composer.json');
    try {
        (new JieldMigration($temporary, $map))->plan();
        $check(false, 'Invalid PHP passed preflight.');
    } catch (RuntimeException $exception) {
        $check(str_contains($exception->getMessage(), 'src/Broken.php'), 'Syntax error did not identify the file.');
    }
    $check($read('composer.json') === $beforeFailure, 'Failed preflight changed Composer.');
    unlink($temporary . '/src/Broken.php');

    // Existing containers, CRLF Composer files, custom vendor dirs and empty objects survive reruns.
    $write('config/container.php', "<?php return 'existing container';\n");
    $composer['config']['vendor-dir'] = 'dependencies';
    $composer['extra'] = (object) [];
    $write('composer.json', str_replace("\n", "\r\n", json_encode($composer, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n"));
    $write('dependencies/skipped.php', '<?php use Laminas\\Form\\Form;');
    $write('public/index.php', "<?php require __DIR__ . '/../dependencies/autoload.php';\n");
    $custom = new JieldMigration($temporary, $map);
    $custom->plan();
    $custom->apply();
    $check(str_contains($read('composer.json'), "\r\n"), 'Composer line endings changed.');
    $check($read('config/container.php') === "<?php return 'existing container';\n", 'Existing container replaced.');
    $check(str_contains($read('dependencies/skipped.php'), 'Laminas\\Form\\Form'), 'Custom vendor directory was scanned.');
    $check(str_contains($read('public/index.php'), '../dependencies/jield/framework/autoload.php'), 'Custom bootstrap path missing.');
    $check((new JieldMigration($temporary, $map))->plan()['files'] === [], 'Custom vendor rerun was not idempotent.');

    $write('proxy.php', '<?php require ' . var_export(__DIR__ . '/migrate.php', true) . ';');
    $process = proc_open([PHP_BINARY, $temporary . '/proxy.php', '--path=' . $temporary], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    fclose($pipes[0]);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $check(proc_close($process) === 0 && str_contains($output, 'Would change: 0 files'), 'Composer bin proxy failed: ' . $error);

    fwrite(STDOUT, sprintf("Passed %d migration checks.\n", $checks));
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        if ($file->isDir() && !$file->isLink()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($temporary);
    if (isset($outside) && is_file($outside)) {
        unlink($outside);
    }
}
