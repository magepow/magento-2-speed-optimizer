<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\ViewModel;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;

/**
 * Provides the CSP-safe lazy loading bootstrap script for storefront templates.
 */
class LazyLoadScript implements ArgumentInterface
{
    /**
     * Bootstrap script executed once the DOM is ready.
     */
    private const SCRIPT = <<<'JAVASCRIPT'
        require([
            'jquery',
            'magepow/lazyload',
            'domReady!'
            ], function ($, LazyLoad) {
            "use strict";
            var loadImages = function () {
                document.body.querySelectorAll('.lazyload:not(.loaded)').forEach(function (img) {
                    img.addEventListener("load", function () {
                        if (img.classList.contains("loaded")) {
                            return;
                        }
                        if (img.getAttribute('src') === img.dataset.src) {
                            img.classList.add('loaded');
                        } else {
                            new LazyLoad([img]);
                        }
                        if ($.equalheight) {
                            $.fn.equalheight();
                        }
                    });
                    new LazyLoad([img]);
                });
            };
            loadImages();
            document.body.addEventListener('contentUpdated', loadImages);
            document.body.classList.remove('loading_body');
        });
        JAVASCRIPT;

    /**
     * @var SecureHtmlRenderer
     */
    private $secureRenderer;

    /**
     * @param SecureHtmlRenderer $secureRenderer
     */
    public function __construct(SecureHtmlRenderer $secureRenderer)
    {
        $this->secureRenderer = $secureRenderer;
    }

    /**
     * Render the lazy loading bootstrap script tag.
     *
     * @return string
     */
    public function getScriptHtml(): string
    {
        return $this->secureRenderer->renderTag(
            'script',
            ['type' => 'text/javascript'],
            self::SCRIPT,
            false
        );
    }
}
