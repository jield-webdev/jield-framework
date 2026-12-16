<?php

declare(strict_types=1);

namespace Jield\Bootstrap5\View\Helper\Navigation;

use Closure;
use Laminas\Navigation\AbstractContainer;
use Laminas\Navigation\Page\AbstractPage;
use Laminas\Translator\TranslatorInterface;
use Laminas\View\Helper\EscapeHtml;
use Laminas\View\Helper\EscapeHtmlAttr;
use Laminas\View\Helper\HtmlAttributes;
use RecursiveIteratorIterator;
use Webmozart\Assert\Assert;

use function array_filter;
use function array_values;
use function boolval;
use function implode;
use function max;
use function rtrim;
use function str_repeat;

// Preserve the existing public API and the state and operations that implement it.
// @mago-expect lint:cyclomatic-complexity(1)
// @mago-expect lint:kan-defect(1)
final class Menu
{
    public function __construct(
        private readonly EscapeHtml $escapeHtml,
        private readonly EscapeHtmlAttr $escapeHtmlAttr,
        private readonly HtmlAttributes $htmlAttributes,
        private readonly ?TranslatorInterface $translator = null,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     * @param (Closure(AbstractPage): bool)|null $accept
     * @throws \Exception
     */
    public function __invoke(AbstractContainer $container, array $options = [], ?Closure $accept = null): string
    {
        /** @mago-var mixed $ulClass */
        $ulClass = $options['ulClass'] ?? 'nav';
        /** @mago-var mixed $indent */
        $indent = $options['indent'] ?? '';
        /** @mago-var mixed $minDepth */
        $minDepth = $options['minDepth'] ?? 0;
        /** @mago-var mixed $maxDepth */
        $maxDepth = $options['maxDepth'] ?? null;
        /** @mago-var mixed $onlyActive */
        $onlyActive = $options['onlyActive'] ?? false;
        /** @mago-var mixed $escapeLabels */
        $escapeLabels = $options['escapeLabels'] ?? true;
        /** @mago-var mixed $addClassToListItem */
        $addClassToListItem = $options['addClassToListItem'] ?? false;
        /** @mago-var mixed $liActiveClass */
        $liActiveClass = $options['liActiveClass'] ?? 'active';
        $minDepth = max(0, Assert::integer($minDepth));
        $maxDepth = Assert::nullOrInteger($maxDepth);
        $renderInvisible = boolval($options['renderInvisible'] ?? false);
        $accept ??= static fn(AbstractPage $page): bool => $renderInvisible || $page->isVisible(true);
        $pages = $this->getRenderablePages($container, $minDepth, $maxDepth, $accept);

        if (Assert::boolean($onlyActive)) {
            $active = $this->findActive($pages);
            $relativeMaxDepth = $maxDepth === null ? null : $maxDepth - $minDepth;
            $pages = array_values(array_filter(
                $pages,
                fn(array $item): bool => (
                    $item['page']->isActive(true)
                    || $this->isInActiveBranch($item['page'], $active, $relativeMaxDepth, $renderInvisible)
                ),
            ));
        }

        return $this->renderNormalMenu(
            pages: $pages,
            ulClass: Assert::string($ulClass),
            indent: Assert::string($indent),
            itemOptions: [
                'escapeLabels' => Assert::boolean($escapeLabels),
                'addClassToListItem' => Assert::boolean($addClassToListItem),
                'liActiveClass' => Assert::string($liActiveClass),
            ],
        );
    }

    /**
     * @param list<array{page: AbstractPage, depth: int}> $pages
     * @param array{escapeLabels: bool, addClassToListItem: bool, liActiveClass: string} $itemOptions
     */
    // Keep opening and closing tags together so they follow the rendered page depths.
    // @mago-expect lint:halstead(1)
    private function renderNormalMenu(array $pages, string $ulClass, string $indent, array $itemOptions): string
    {
        if ($pages === []) {
            return '';
        }

        $html = '';
        $prevDepth = -1;
        $dropdownId = null;

        foreach ($pages as $index => $item) {
            ['page' => $page, 'depth' => $depth] = $item;
            $myIndent = $indent . str_repeat('        ', Assert::notNegativeInteger($depth));

            // Open a child list or close the lists for the preceding branch.
            // @mago-expect lint:no-else-clause(1)
            if ($depth > $prevDepth) {
                $ulAttributes = $this->listAttributes($depth, $ulClass, $dropdownId);
                $html .= $myIndent . '<ul' . $ulAttributes . '>' . PHP_EOL;
            } else {
                for ($i = $prevDepth; $i > $depth; $i--) {
                    $ind = $indent . str_repeat('        ', Assert::notNegativeInteger($i));
                    $html .= $ind . '    </li>' . PHP_EOL . $ind . '</ul>' . PHP_EOL;
                }
                $html .= $myIndent . '    </li>' . PHP_EOL;
            }

            $dropdownId = null;
            if ($depth === 0 && ($pages[$index + 1]['depth'] ?? 0) === 1) {
                $id = (string) $page->getId();
                $dropdownId = $id === '' ? 'navigation-' . $page->hashCode() : $id;
            }

            $html .= $this->renderItem($item, $myIndent, $dropdownId, $itemOptions);
            $prevDepth = $depth;
        }

        for ($i = $prevDepth; $i >= 0; $i--) {
            $myIndent = $indent . str_repeat('        ', $i);
            $html .= $myIndent . '    </li>' . PHP_EOL . $myIndent . '</ul>' . PHP_EOL;
        }

        return rtrim($html, PHP_EOL);
    }

    private function listAttributes(int $depth, string $ulClass, ?string $dropdownId): string
    {
        return match ($depth) {
            0 => $ulClass === '' ? '' : ' class="' . (string) ($this->escapeHtmlAttr)($ulClass) . '"',
            1 => (string) ($this->htmlAttributes)(['class' => 'dropdown-menu', 'aria-labelledby' => $dropdownId]),
            default => ' class="list-unstyled ms-3"',
        };
    }

    /**
     * @param array{page: AbstractPage, depth: int} $item
     * @param array{escapeLabels: bool, addClassToListItem: bool, liActiveClass: string} $options
     */
    private function renderItem(array $item, string $indent, ?string $dropdownId, array $options): string
    {
        $page = $item['page'];
        $isDropdown = $dropdownId !== null;
        $isActive = $page->isActive(true);
        $pageClass = (string) $page->getClass();
        $hasClass = static fn(string $class): bool => $class !== '';
        $liClass = implode(' ', array_filter([
            'nav-item',
            $isDropdown ? 'dropdown' : '',
            $isActive ? $options['liActiveClass'] : '',
            $options['addClassToListItem'] ? $pageClass : '',
        ], $hasClass));
        $linkClass = implode(' ', array_filter([
            $item['depth'] === 0 ? 'nav-link' : 'dropdown-item',
            $isDropdown ? 'dropdown-toggle' : '',
            $isActive ? 'active' : '',
            $options['addClassToListItem'] ? '' : $pageClass,
        ], $hasClass));
        $attributes = ['id' => $dropdownId ?? $page->getId(), 'class' => $linkClass];
        if ($isDropdown) {
            $attributes += ['role' => 'button', 'data-bs-toggle' => 'dropdown', 'aria-expanded' => 'false'];
        }

        $label = $this->translate($page->getLabel(), $page->getTextDomain());
        if ($options['escapeLabels']) {
            $label = (string) ($this->escapeHtml)($label);
        }

        return (
            $indent
            . '    <li'
            . (string) ($this->htmlAttributes)(['class' => $liClass])
            . '>'
            . PHP_EOL
            . $indent
            . '        '
            . $this->htmlify($page, $attributes, $label)
            . PHP_EOL
        );
    }

    /** @param array<string, scalar|null> $attribs */
    private function htmlify(AbstractPage $page, array $attribs, string $label): string
    {
        $attribs += [
            'title' => $this->translate($page->getTitle(), $page->getTextDomain()),
            'role' => $page->get('role'),
            'data-bs-toggle' => $page->get('data-bs-toggle'),
            'aria-expanded' => $page->get('aria-expanded'),
            'aria-current' => $page->isActive() ? 'page' : null,
        ];

        $element = 'span';
        $href = $page->getHref();
        // Pages with a destination use a link. A dropdown without one needs a focusable button.
        // @mago-expect lint:no-else-clause(1)
        if ($href) {
            $element = 'a';
            $attribs['href'] = $href;
            $attribs['target'] = $page->getTarget();
        } elseif ($attribs['data-bs-toggle'] === 'dropdown') {
            $element = 'button';
            $attribs['type'] = 'button';
        }

        $attribs = array_filter(
            array_map(
                Assert::nullOrScalar(...),
                array_combine(array_map(Assert::string(...), array_keys($attribs)), $attribs),
            ),
            static fn($value): bool => $value !== null && $value !== '',
        );
        return '<' . $element . (string) ($this->htmlAttributes)($attribs) . '>' . $label . '</' . $element . '>';
    }

    /**
     * @param Closure(AbstractPage): bool $accept
     * @return list<array{page: AbstractPage, depth: int}>
     */
    private function getRenderablePages(
        AbstractContainer $container,
        int $minDepth,
        ?int $maxDepth,
        Closure $accept,
    ): array {
        $iterator = new RecursiveIteratorIterator(iterator: $container, mode: RecursiveIteratorIterator::SELF_FIRST);
        if ($maxDepth !== null) {
            $iterator->setMaxDepth($maxDepth);
        }

        $pages = [];
        foreach ($iterator as $page) {
            $depth = $iterator->getDepth();
            if ($depth < $minDepth || !$accept($page)) {
                continue;
            }

            $pages[] = ['page' => $page, 'depth' => $depth - $minDepth];
        }

        return $pages;
    }

    /** @param array{page: AbstractPage, depth: int}|null $found */
    private function isInActiveBranch(AbstractPage $page, ?array $found, ?int $maxDepth, bool $renderInvisible): bool
    {
        if ($found === null) {
            return false;
        }

        $activePage = $found['page'];
        return (
            $activePage->hasPage($page)
            || $activePage->getParent()?->hasPage($page) === true
            && (!$activePage->hasPages(!$renderInvisible) || $found['depth'] === $maxDepth)
        );
    }

    /**
     * @param list<array{page: AbstractPage, depth: int}> $pages
     * @return array{page: AbstractPage, depth: int}|null
     */
    private function findActive(array $pages): ?array
    {
        $found = null;

        foreach ($pages as $item) {
            if (!$item['page']->isActive(true) || $found !== null && $item['depth'] < $found['depth']) {
                continue;
            }

            $found = $item;
        }

        return $found;
    }

    private function translate(?string $text, ?string $textDomain = null): string
    {
        if ($text === null) {
            return '';
        }

        if ($this->translator === null) {
            return $text;
        }

        return $this->translator->translate($text, $textDomain ?? TranslatorInterface::DEFAULT_TEXT_DOMAIN);
    }
}
