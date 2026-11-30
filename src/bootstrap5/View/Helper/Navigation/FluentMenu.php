<?php

declare(strict_types=1);

namespace Jield\Bootstrap5\View\Helper\Navigation;

use Jield\Mvc\Navigation\View\Navigation\Menu as MvcMenu;
use Laminas\Navigation\AbstractContainer;

final class FluentMenu extends MvcMenu
{
    protected string $ulClass = 'nav';

    public function __construct(
        private readonly Menu $menu,
    ) {
    }

    // Match the inherited rendering signature used by the fluent menu API.
    // @mago-expect lint:excessive-parameter-list(1)
    protected function renderNormalMenu(
        AbstractContainer $container,
        string $ulClass,
        string $indent,
        ?int $minDepth,
        ?int $maxDepth,
        bool $onlyActive,
        bool $escapeLabels,
        bool $addClassToListItem,
        string $liActiveClass,
    ): string {
        return ($this->menu)(
            $container,
            [
                'ulClass' => $ulClass,
                'indent' => $indent,
                'minDepth' => $minDepth,
                'maxDepth' => $maxDepth,
                'onlyActive' => $onlyActive,
                'escapeLabels' => $escapeLabels,
                'addClassToListItem' => $addClassToListItem,
                'liActiveClass' => $liActiveClass,
                'renderInvisible' => $this->getRenderInvisible(),
            ],
            $this->accept(...),
        );
    }
}
