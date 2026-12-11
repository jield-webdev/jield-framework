#!/usr/bin/env php
<?php

declare(strict_types=1);

// Run against a checkout of the release being targeted. No Composer autoloader is needed.
if ($argc !== 3 && ($argc !== 4 || !in_array($argv[3], ['--check', '--stdout'], true))) {
    fwrite(STDERR, "Usage: php build-map.php /path/to/jield-framework VERSION [--check | --stdout]\n");
    exit(1);
}

$root = realpath($argv[1]);
if ($root === false || !is_file($root . '/composer.json')) {
    throw new RuntimeException('Framework directory does not contain composer.json.');
}
$composer = json_decode(file_get_contents($root . '/composer.json'), true, flags: JSON_THROW_ON_ERROR);
if ($composer['name'] !== 'jield/framework') {
    throw new RuntimeException('Expected jield/framework.');
}

$symbols = [];
foreach ($composer['autoload']['psr-4'] as $namespace => $directory) {
    if (!is_dir($root . '/' . $directory)) {
        continue;
    }
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory));
    foreach ($files as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }
        $source = file_get_contents($file->getPathname());
        if (!preg_match('/^namespace\s+([^;]+);/m', $source, $match)) {
            continue;
        }
        $declaredNamespace = $match[1];
        preg_match_all(
            '/^(?:(?:abstract|final|readonly)\s+)*(?:class|interface|trait|enum|function|const)\s+([a-zA-Z_][a-zA-Z0-9_]*)/m',
            $source,
            $matches,
        );
        foreach ($matches[1] as $name) {
            $symbols[] = $declaredNamespace . '\\' . $name;
        }
    }
}
$symbols = array_values(array_unique($symbols));
sort($symbols);

$prefixes = [
    'Laminas\\Mvc' => 'Jield\\Mvc',
    'Laminas\\ModuleManager' => 'Jield\\ModuleManager',
    'Laminas\\Form' => 'Jield\\Form',
    'Laminas\\Log' => 'Jield\\Log',
    'Laminas\\Test' => 'Jield\\Test',
    // Keep retired asset module references visible in migration warnings.
    'AssetManager' => 'Jield\\AssetManager',
    'Jield\\AssetManager' => 'Jield\\AssetManager',
    'BjyAuthorize' => 'Jield\\Authorize',
    'LaminasBootstrap5' => 'Jield\\Bootstrap5',
    'ZfcTwig' => 'Jield\\Twig',
    'CirclicalRecaptcha' => 'Jield\\Recaptcha',
    'LaminasGoogleAnalytics' => 'Jield\\GoogleAnalytics',
    'ErrorHeroModule' => 'Jield\\ErrorHandler',
    'LmcCors' => 'Jield\\Cors',
    'Jield\\Authorize' => 'Jield\\Authorize',
    'Jield\\ApiTools' => 'Jield\\ApiTools',
    'Jield\\Export' => 'Jield\\Export',
    'Jield\\Search' => 'Jield\\Search',
];

$renames = [
    'Laminas\\Json\\Json' => 'Jield\\Stdlib\\Json',
    'Laminas\\Stdlib\\SplPriorityQueue' => 'Jield\\Stdlib\\SplPriorityQueue',
    'Laminas\\Router\\RouteMatch' => 'Jield\\Mvc\\Router\\RouteMatch',
    'Laminas\\Router\\Http\\RouteMatch' => 'Jield\\Mvc\\Router\\RouteMatch',
    'Laminas\\Navigation\\Page\\Mvc' => 'Jield\\Mvc\\Navigation\\MvcPage',
    'Laminas\\View\\Helper\\Navigation' => 'Jield\\Mvc\\Navigation\\View\\Navigation',
    'Laminas\\View\\Strategy\\JsonStrategy' => 'Jield\\Mvc\\View\\Http\\JsonStrategy',
    'Laminas\\I18n\\Validator\\IsFloat' => 'Jield\\Validator\\IsFloat',
    'Laminas\\Log\\LoggerAbstractServiceFactory' => 'Jield\\Log\\Factory\\LoggerAbstractFactory',
    'Laminas\\Log\\LoggerServiceFactory' => 'Jield\\Log\\Factory\\LoggerFactory',
    'BjyAuthorize\\Acl\\Role' => 'Jield\\Authorize\\Role\\Role',
    'BjyAuthorize\\Acl\\HierarchicalRoleInterface' => 'Jield\\Authorize\\Role\\HierarchicalRoleInterface',
    'BjyAuthorize\\Service\\Authorize' => 'Jield\\Authorize\\Service\\AuthorizeService',
    'BjyAuthorize\\Service\\AuthenticationIdentityProviderServiceFactory' => 'Jield\\Authorize\\Factory\\AuthenticationIdentityProviderFactory',
    'BjyAuthorize\\Service\\AuthorizeFactory' => 'Jield\\Authorize\\Factory\\AuthorizeServiceFactory',
    'Jield\\Authorize\\Service\\RouteGuardServiceFactory' => 'Jield\\Authorize\\Factory\\RouteGuardServiceFactory',
];

// These are moved subsets of packages whose other classes retain their Laminas namespaces.
foreach ($symbols as $symbol) {
    foreach ([
        'Jield\\Mvc\\View' => 'Laminas\\View',
        'Jield\\Mvc\\Navigation' => 'Laminas\\Navigation',
        'Jield\\Mvc\\Navigation\\View\\Navigation' => 'Laminas\\View\\Helper\\Navigation',
        'Jield\\Validator' => 'Laminas\\Validator',
        'Jield\\ModuleManager\\Loader' => 'Laminas\\Loader',
        'Jield\\Mvc\\Factory' => 'Laminas\\Mvc\\Service',
        'Jield\\Authorize\\Factory' => 'BjyAuthorize\\Service',
    ] as $from => $to) {
        if (str_starts_with($symbol, $from . '\\')) {
            $renames[$to . substr($symbol, strlen($from))] = $symbol;
        }
    }
}
// Only emit rules with an actual exported destination in this release.
$renames = array_filter($renames, static fn(string $target): bool => in_array($target, $symbols, true));
ksort($renames);

$map = [
    'framework' => [
        'package' => $composer['name'],
        'version' => $argv[2],
        'source' => $composer['homepage'] . '/tree/v' . $argv[2],
        'require' => $composer['require'],
    ],
    'bundled-packages' => [
        'laminas/laminas-mvc',
        'laminas/laminas-modulemanager',
        'laminas/laminas-form',
        'laminas/laminas-mvc-plugin-flashmessenger',
        'laminas/laminas-mvc-plugin-identity',
        'laminas/laminas-test',
        'laminas/laminas-log',
        'laminas/laminas-json',
        'laminas/laminas-loader',
        'jield-webdev/laminas-log',
        'jield-webdev/laminas-assetmanager',
        'rwoverdijk/assetmanager',
        'jield-webdev/bjy-authorize',
        'bjyoungblood/bjy-authorize',
        'kokspflanze/bjy-authorize',
        'jield-webdev/jield-authorize',
        'jield-webdev/jield-api-tools',
        'jield-webdev/laminas-bootstrap5',
        'jield-webdev/jield-export',
        'jield-webdev/jield-search',
        'jield-webdev/laminas-recaptcha',
        'jield-webdev/laminas-google-analytics',
        'jield-webdev/laminas-psr-doctrine-error-hero-module',
        'jield-webdev/laminas-mvc-messenger',
        'kokspflanze/zfc-twig',
        'doctrine/doctrine-module',
        'doctrine/doctrine-orm-module',
        'lm-commons/lmc-cors',
    ],
    'prefixes' => $prefixes,
    'renames' => $renames,
    'symbols' => $symbols,
];
$mapFile = __DIR__ . '/mapping.json';
$contents = json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
if (($argv[3] ?? null) === '--stdout') {
    fwrite(STDOUT, $contents);
    exit(0);
}
if (($argv[3] ?? null) === '--check') {
    $existing = is_file($mapFile) ? file_get_contents($mapFile) : false;
    if ($existing === false || str_replace("\r\n", "\n", $existing) !== $contents) {
        fwrite(
            STDERR,
            "mapping.json is out of date for {$argv[2]}. Rerun build-map.php without --check and commit the result.\n",
        );
        exit(1);
    }
    fwrite(STDOUT, "Migration map matches {$argv[2]}.\n");
    exit(0);
}

if (file_put_contents($mapFile, $contents) === false) {
    throw new RuntimeException('Could not write ' . $mapFile);
}
fwrite(STDOUT, sprintf("Mapped %d symbols for %s.\n", count($symbols), $argv[2]));
