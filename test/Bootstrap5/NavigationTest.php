<?php

declare(strict_types=1);

namespace JieldTest\Bootstrap5;

use Dom\HTMLDocument;
use Jield\Bootstrap5\View\Helper\Navigation;
use Jield\Bootstrap5\View\Helper\Navigation\Menu;
use Laminas\Escaper\Escaper;
use Laminas\Navigation\Navigation as NavigationContainer;
use Laminas\Navigation\Page\Uri;
use Laminas\Permissions\Acl\Acl;
use Laminas\ServiceManager\ServiceManager;
use Laminas\View\Helper\EscapeHtml;
use Laminas\View\Helper\EscapeHtmlAttr;
use Laminas\View\Helper\HtmlAttributes;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;
use Twig\TwigFunction;

final class NavigationTest extends TestCase
{
    public function testTwigCanRenderTheFluentBootstrapMenu(): void
    {
        $container = new NavigationContainer([
            [
                'label' => 'Projects & funding',
                'uri' => '/projects',
                'id' => 'projects',
                'pages' => [
                    [
                        'label' => 'Current call',
                        'uri' => '/calls',
                        'pages' => [
                            ['label' => 'Call details', 'uri' => '/call-details'],
                        ],
                    ],
                ],
            ],
            ['label' => 'Contact', 'uri' => '/contact'],
        ]);
        $helper = $this->navigationHelper($container);
        $twig = new Environment(new ArrayLoader([
            'menu' => "{{ lbs5navigation('cms_navigation').lbs5menu().setUlClass('navbar-nav me-auto')"
                . ".setMaxDepth(1)|raw }}",
        ]));
        $twig->addFunction(new TwigFunction('lbs5navigation', $helper));

        $html = $twig->render('menu');
        $document = $this->parseMenu($html);
        $toggle = $document->querySelector('ul.navbar-nav.me-auto > li.dropdown > a.nav-link.dropdown-toggle');
        self::assertNotNull($toggle);
        self::assertSame('dropdown', $toggle->getAttribute('data-bs-toggle'));
        self::assertSame('false', $toggle->getAttribute('aria-expanded'));
        self::assertSame('Projects & funding', $toggle->textContent);
        self::assertStringContainsString('Projects &amp; funding', $html);
        self::assertNotNull($document->querySelector('ul.dropdown-menu[aria-labelledby="projects"] a.dropdown-item'));
        self::assertNotNull($document->querySelector('a.nav-link[href="/contact"]:not([data-bs-toggle])'));
        self::assertNull($document->querySelector('a[href="/call-details"]'));

        $fullMenu = $this->parseMenu($helper->menu('cms_navigation'));
        self::assertNotNull($fullMenu->querySelector('.dropdown-menu ul.list-unstyled a[href="/call-details"]'));
    }

    public function testFilteredChildrenDoNotCreateDropdownsOrChangeSharedPages(): void
    {
        $page = new Uri([
            'label' => 'Projects',
            'uri' => '/projects',
            'class' => 'projects-link',
            'pages' => [
                [
                    'label' => 'Private project',
                    'uri' => '/private',
                    'resource' => 'private-project',
                    'pages' => [
                        ['label' => 'Private details', 'uri' => '/private-details'],
                    ],
                ],
                ['label' => 'Hidden project', 'uri' => '/hidden', 'visible' => false],
            ],
        ]);
        $helper = $this->navigationHelper(new NavigationContainer([$page]));
        $menu = $helper('cms_navigation')->lbs5menu();
        $acl = new Acl();
        $acl->addResource('private-project');
        $menu->setAcl($acl);

        $html = (string) $menu;
        $document = $this->parseMenu($html);
        self::assertNotNull($document->querySelector('a.nav-link.projects-link[href="/projects"]'));
        self::assertNull($document->querySelector('.dropdown-menu, [data-bs-toggle]'));
        self::assertStringNotContainsString('Private', $html);
        self::assertStringNotContainsString('Hidden', $html);
        self::assertSame('projects-link', $page->getClass());
        self::assertNull($page->getId());
        self::assertNull($page->get('data-bs-toggle'));
        self::assertSame($html, (string) $menu);
    }

    private function parseMenu(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!doctype html>' . $html, overrideEncoding: 'UTF-8');
    }

    private function navigationHelper(NavigationContainer $container): Navigation
    {
        $escaper = new Escaper();
        return new Navigation(
            new Menu(new EscapeHtml($escaper), new EscapeHtmlAttr($escaper), new HtmlAttributes($escaper)),
            new ServiceManager(['services' => ['cms_navigation' => $container]]),
        );
    }
}
