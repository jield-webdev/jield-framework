<?php

declare(strict_types=1);

namespace JieldTest\Integration;

use Jield\Bootstrap5\Event\InjectJavascriptAndCss;
use Jield\Mvc\Application;
use Jield\Mvc\View\Renderer\PhpRenderer;
use Laminas\Authentication\AuthenticationService;
use Laminas\Cli\ApplicationProvisioner;
use Laminas\Permissions\Acl\Role\GenericRole;
use Laminas\ServiceManager\Factory\InvokableFactory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application as Console;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

final class AssetMapperTest extends TestCase
{
    public function testMvcAndLaminasCliUseTheCompiledAssets(): void
    {
        $root = sys_get_temp_dir() . '/jield-assets-' . bin2hex(random_bytes(8));
        $files = new Filesystem();
        $files->dumpFile($root . '/assets/app.js', "import './feature.js';");
        $files->dumpFile($root . '/assets/feature.js', 'export const value = true;');
        $files->dumpFile($root . '/assets/theme.css', 'div { background-image: url(icon.svg); }');
        $files->dumpFile($root . '/assets/icon.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>');
        $files->dumpFile($root . '/importmap.php', '<?php return ["app" => [
            "path" => "./assets/app.js",
            "entrypoint" => true,
        ]];');
        $files->dumpFile($root . '/config/assets.php', '<?php return ' . var_export([
            'asset_mapper' => [
                'project_dir' => $root,
                'public_prefix' => '/site/assets/',
            ],
            'jield_authorize' => [
                'role_entity_class' => GenericRole::class,
                'cache_enabled' => false,
                'default_role' => 'guest',
                'authenticated_role' => 'user',
            ],
            'bjyauthorize' => ['guards' => [\Jield\Authorize\Guard\Route::class => []]],
            'service_manager' => ['factories' => [AuthenticationService::class => InvokableFactory::class]],
        ], true) . ';');

        try {
            $services = Application::init([
                'modules' => [
                    'Laminas\\Router',
                    'Laminas\\Cache',
                    'Jield\\Authorize',
                    'Jield\\AssetMapper',
                    'Jield\\Bootstrap5',
                    'Jield\\Twig',
                ],
                'module_listener_options' => ['config_glob_paths' => [$root . '/config/*.php']],
            ])->getServiceManager();
            $cli = new ApplicationProvisioner()(new Console(), $services);
            $cli->setAutoExit(false);
            $cli->setCatchExceptions(false);
            $tester = new ApplicationTester($cli);
            self::assertSame(0, $tester->run(['command' => 'debug:asset-map', 'name' => 'feature.js']));
            self::assertStringContainsString('assets/feature.js', $tester->getDisplay());
            self::assertSame(0, $tester->run(['command' => 'asset-map:compile']));
            self::assertFileExists($root . '/var/cache/asset-mapper/manifest.json');

            $renderer = $services->get(PhpRenderer::class);
            self::assertInstanceOf(PhpRenderer::class, $renderer);
            $asset = $renderer->plugin('asset');
            $style = $asset('theme.css');
            $icon = $asset('icon.svg');
            $app = $asset('app.js');
            $feature = $asset('feature.js');
            self::assertMatchesRegularExpression('~^/site/assets/theme-[A-Za-z0-9_-]+\.css$~', $style);
            self::assertStringContainsString(basename($icon), $files->readFile($root . '/public' . $style));
            self::assertFileExists($root . '/public' . $app);
            self::assertFileExists($root . '/public' . $feature);

            $twig = $services->get(Environment::class);
            self::assertInstanceOf(Environment::class, $twig);
            $html = $twig->createTemplate('<link href="{{ asset("theme.css") }}">{{ importmap("app") }}')->render([]);
            self::assertStringContainsString('href="' . $style . '"', $html);
            self::assertStringContainsString('"app": "' . $app . '"', $html);
            self::assertStringContainsString('"/site/assets/feature.js": "' . $feature . '"', $html);

            $services->get(InjectJavascriptAndCss::class)->setHeadScript();
            $renderer->plugin('initHighlightJs')();
            $scripts = html_entity_decode((string) $renderer->headScript());
            $main = $asset('jield-bootstrap5/main/form-submit.js');
            $slider = $asset('jield-bootstrap5/bootstrap-slider/bootstrap-slider.min.js');
            self::assertFileExists($root . '/public' . $slider);
            self::assertStringContainsString($main, $scripts);
            self::assertStringContainsString($slider, $scripts);
            self::assertLessThan(strpos($scripts, $slider), strpos($scripts, $main));
            self::assertStringContainsString($asset('jield-bootstrap5/highlight.js/highlight.min.js'), $scripts);
        } finally {
            $files->remove($root);
        }
    }
}
