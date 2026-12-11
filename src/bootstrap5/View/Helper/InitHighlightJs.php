<?php

declare(strict_types=1);

namespace Jield\Bootstrap5\View\Helper;

use Jield\AssetMapper\View\Helper\Asset;
use Laminas\View\Helper\HeadLink;
use Laminas\View\Helper\HeadScript;
use Laminas\View\Helper\InlineScript;

final readonly class InitHighlightJs
{
    public function __construct(
        private HeadScript $headScript,
        private HeadLink $headLink,
        private InlineScript $inlineScript,
        private Asset $asset,
    ) {
    }

    public function __invoke(): static
    {
        $this->headScript->appendFile(($this->asset)('jield-bootstrap5/highlight.js/highlight.min.js'));
        $this->headLink->appendStylesheet(($this->asset)('jield-bootstrap5/highlight.js/default.min.css'));
        $this->headLink->appendStylesheet(($this->asset)('jield-bootstrap5/highlight.js/github.css'));

        $this->inlineScript->appendScript('jQuery(document).ready(function() {hljs.highlightAll();});');

        return $this;
    }
}
