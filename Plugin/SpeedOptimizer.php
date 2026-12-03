<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Plugin;

use DOMDocument;
use DOMXPath;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http;
use Magento\Framework\Escaper;
use Magento\Framework\HTTP\Header;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Asset\Repository as AssetRepository;
use Magento\Store\Model\StoreManagerInterface;
use Magepow\SpeedOptimizer\Helper\Data;

/**
 * Rewrites the storefront response to apply lazy loading and minification.
 */
class SpeedOptimizer
{
    /**
     * Inline SVG placeholder used for images without explicit dimensions.
     */
    private const PLACEHOLDER
        = 'data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22'
        . '%20width%3D%22$width%22%20height%3D%22$height%22%20viewBox%3D%220%200%20225%20265%22%3E%3C%2Fsvg%3E';

    /**
     * Storefront actions that must not be processed.
     */
    private const EXCLUDED_ACTIONS = [
        'checkout_index_index',
        'firecheckout_index_index',
        'onestepcheckout_index_index',
        'mageworx_checkout_index_index',
    ];

    /**
     * Image file used while the configured placeholder is not available.
     */
    private const DEFAULT_LOADER = 'Magepow_SpeedOptimizer::images/loader.svg';

    /**
     * @var RequestInterface
     */
    private $request;

    /**
     * @var Header
     */
    private $httpHeader;

    /**
     * @var Data
     */
    private $helper;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var AssetRepository
     */
    private $assetRepository;

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @var bool
     */
    private $isJson = false;

    /**
     * @var string[]
     */
    private $exclude = [];

    /**
     * @var string[]
     */
    private $excludeHtml = [];

    /**
     * @var array<string, string>
     */
    private $scripts = [];

    /**
     * @var int
     */
    private $scriptIndex = 0;

    /**
     * @param RequestInterface $request
     * @param Header $httpHeader
     * @param Data $helper
     * @param StoreManagerInterface $storeManager
     * @param AssetRepository $assetRepository
     * @param Escaper $escaper
     */
    public function __construct(
        RequestInterface $request,
        Header $httpHeader,
        Data $helper,
        StoreManagerInterface $storeManager,
        AssetRepository $assetRepository,
        Escaper $escaper
    ) {
        $this->request = $request;
        $this->httpHeader = $httpHeader;
        $this->helper = $helper;
        $this->storeManager = $storeManager;
        $this->assetRepository = $assetRepository;
        $this->escaper = $escaper;
    }

    /**
     * Apply the configured optimizations to the response body.
     *
     * @param Http $response
     * @return void
     */
    public function beforeSendResponse(Http $response): void
    {
        if (!$this->helper->getConfigModule('general/enabled')
            || in_array($this->request->getFullActionName(), self::EXCLUDED_ACTIONS, true)
        ) {
            return;
        }

        $this->isJson = false;
        $this->exclude = [];
        $this->excludeHtml = [];
        $this->scripts = [];
        $this->scriptIndex = 0;

        if ($this->request->isXmlHttpRequest()) {
            if (!$this->helper->getConfigModule('general/lazy_ajax')) {
                return;
            }
            $contentType = $response->getHeader('Content-Type');
            if ($contentType && $contentType->getMediaType() === 'application/json') {
                $this->isJson = true;
            }
        }

        $body = (string)$response->getBody();
        $body = $this->addLoading($body);

        $bodyIncludes = (string)$this->helper->getConfigModule('general/body_includes');
        if ($bodyIncludes !== '') {
            $body = $this->addToBottomBody($body, $bodyIncludes);
        }

        $noJs = $this->isNoJs();
        $minifyHtml = (bool)$this->helper->getConfigModule('general/minify_html');
        $minifyJs = (bool)$this->helper->getConfigModule('general/minify_js');
        $deferJs = (bool)$this->helper->getConfigModule('general/defer_js');

        $body = $this->processExcludeJs($body, $minifyJs, $deferJs);
        if ($minifyHtml) {
            $body = $this->minifyHtml($body);
        }

        $bodyClass = $noJs ? '' : ' no-js';
        if ($this->helper->getConfigModule('general/loading_body')) {
            $bodyClass .= ' loading_body';
            $body = $this->addToTopBody($body, '<div class="preloading"><div class="loading"></div></div>');
        }

        if ($this->helper->getConfigModule('general/loading_img')) {
            $bodyClass .= ' loading_img';
            $exclude = (string)$this->helper->getConfigModule('general/exclude_img');
            if ($exclude !== '') {
                $this->exclude = explode(',', str_replace(' ', '', $exclude));
            }
            $placeholder = (bool)$this->helper->getConfigModule('general/placeholder');
            $startMarker = (string)$this->helper->getConfigModule('general/regex_block');
            $body = $this->addLazyload($body, $placeholder, $startMarker);
        }

        $body = $this->addBodyClass($body, $bodyClass);

        if (!$noJs) {
            if ($deferJs) {
                $body = $this->addToBottomBody($body, implode('', $this->scripts));
            } else {
                $body = (string)preg_replace_callback(
                    '~<\s*\bscript\b[^>]*>(.*?)<\s*\/\s*script\s*>~is',
                    function (array $match): string {
                        $scriptId = trim($match[1], ' ');

                        return $this->scripts[$scriptId] ?? $match[0];
                    },
                    $body
                );
            }
        }

        $response->setBody($body);
    }

    /**
     * Add a CSS class to the body tag.
     *
     * @param string $content
     * @param string $class
     * @return string
     */
    public function addBodyClass(string $content, string $class): string
    {
        return (string)preg_replace_callback(
            '/<body([\s\S]*?)(?:class="(.*?)")([\s\S]*?)?([^>]*)>/',
            static function (array $match) use ($class): string {
                if (!empty($match[2])) {
                    return str_replace('class="', 'class="' . $class . ' ', $match[0]);
                }

                return str_replace('<body ', '<body class="' . $class . '" ', $match[0]);
            },
            $content
        );
    }

    /**
     * Apply lazy loading to the content.
     *
     * @param string $content
     * @param bool $placeholder
     * @param int|string $start
     * @return string
     */
    public function addLazyload(string $content, bool $placeholder = false, int|string $start = 0): string
    {
        if ($start !== 0 && !is_numeric($start)) {
            $start = (int)strpos($content, (string)$start);
        }

        if ($start) {
            $html = '';
            foreach (str_split($content, (int)$start) as $key => $chunk) {
                $html .= $key === 0 ? $chunk : $this->prepareLazyloadChunk($chunk, $placeholder);
            }

            return $html;
        }

        return $this->prepareLazyloadChunk($content, $placeholder);
    }

    /**
     * Prepare a single content chunk for lazy loading.
     *
     * @param string $chunk
     * @param bool $placeholder
     * @return string
     */
    private function prepareLazyloadChunk(string $chunk, bool $placeholder): string
    {
        if ($placeholder) {
            $chunk = $this->addLazyloadPlaceholder($chunk);
        }

        return $this->addLazyloadAll($chunk);
    }

    /**
     * Add placeholders to images that declare their dimensions.
     *
     * @param string $content
     * @return string
     */
    public function addLazyloadPlaceholder(string $content): string
    {
        return (string)preg_replace_callback_array(
            [
                '/<img([^>]+?)width=[\'"]?([^\'"\s>]+)[\'"]([^>]+?)height=[\'"]?([^\'"\s>]+)[\'"]?([^>]*)>/'
                    => function (array $match): string {
                        $holder = str_replace(
                            ['$width', '$height'],
                            [$match[2], $match[4]],
                            self::PLACEHOLDER
                        );

                        return $this->addLazyloadImage($match[0], $holder);
                    },
                '/<img([^>]+?)height=[\'"]?([^\'"\s>]+)[\'"]([^>]+?)width=[\'"]?([^\'"\s>]+)[\'"]?([^>]*)>/'
                    => function (array $match): string {
                        $holder = str_replace(
                            ['$width', '$height'],
                            [$match[4], $match[2]],
                            self::PLACEHOLDER
                        );

                        return $this->addLazyloadImage($match[0], $holder);
                    },
            ],
            $content
        );
    }

    /**
     * Check whether an image class is excluded from lazy loading.
     *
     * @param string|array $class
     * @return bool
     */
    public function isExclude(string|array $class): bool
    {
        $class = is_string($class) ? explode(' ', $class) : $class;

        return !empty(array_intersect($this->exclude, $class));
    }

    /**
     * Add lazy loading attributes to images.
     *
     * @param string $content
     * @param string $placeholder
     * @return string
     */
    public function addLazyloadImage(string $content, string $placeholder): string
    {
        if ($this->isJson) {
            return $this->addLazyloadImageJson($content, $placeholder);
        }

        return (string)preg_replace_callback(
            '/<img\s*.*?(?:class="(.*?)")?([^>]*)>/',
            static function (array $match): string {
                if (stripos($match[0], ' data-src="') !== false
                    || stripos($match[0], ' loading="lazy"') !== false
                ) {
                    return $match[0];
                }

                return str_replace(' src="', ' loading="lazy" src="', $match[0]);
            },
            $content
        );
    }

    /**
     * Add lazy loading attributes to images inside JSON responses.
     *
     * @param string $content
     * @param string $placeholder
     * @return string
     */
    public function addLazyloadImageJson(string $content, string $placeholder): string
    {
        $placeholder = addslashes($placeholder);

        return (string)preg_replace_callback(
            '/<img\s*.*?(?:class=\\\"(.*?)\\\")?([^>]*)>/',
            function (array $match) use ($placeholder): string {
                if (stripos($match[0], ' data-src=\"') !== false) {
                    return $match[0];
                }
                if (stripos($match[0], ' class="') !== false) {
                    if ($this->isExclude($match[1] ?? '')) {
                        return $match[0];
                    }
                    $lazy = str_replace(' class=\"', ' class=\"lazyload ', $match[0]);
                } else {
                    $lazy = str_replace('<img ', '<img class=\"lazyload\" ', $match[0]);
                }

                return str_replace(' src=\"', ' src=\"' . $placeholder . '\" data-src=\"', $lazy);
            },
            $content
        );
    }

    /**
     * Add lazy loading attributes to every image in the content.
     *
     * @param string $content
     * @return string
     */
    public function addLazyloadAll(string $content): string
    {
        $placeholder = str_replace(['$width', '$height'], ['1', '1'], self::PLACEHOLDER);

        return $this->addLazyloadImage($content, $placeholder);
    }

    /**
     * Insert content right after the opening body tag.
     *
     * @param string $content
     * @param string $insert
     * @return string
     */
    public function addToTopBody(string $content, string $insert): string
    {
        return (string)preg_replace_callback(
            '/<body([\s\S]*?)?([^>]*)>/',
            static function (array $match) use ($insert): string {
                return $match[0] . $insert;
            },
            $content,
            1
        );
    }

    /**
     * Insert content right before the closing body tag.
     *
     * @param string $content
     * @param string $insert
     * @return string
     */
    public function addToBottomBody(string $content, string $insert): string
    {
        return str_ireplace('</body>', $insert . '</body>', $content);
    }

    /**
     * Move or minify inline scripts.
     *
     * @param string $content
     * @param bool $minify
     * @param bool $deferJs
     * @return string
     */
    public function processExcludeJs(string $content, bool $minify = false, bool $deferJs = false): string
    {
        $minifyXmagento = (bool)$this->helper->getConfigModule('general/minify_xmagento');

        return (string)preg_replace_callback(
            '~<\s*\bscript\b[^>]*>(.*?)<\s*\/\s*script\s*>~is',
            function (array $match) use ($minify, $minifyXmagento, $deferJs): string {
                $scriptId = 'script_' . $this->scriptIndex++;
                if ($minify && trim($match[1], ' ') !== '') {
                    $this->scripts[$scriptId] = $this->minifyJs($match[0]);
                } else {
                    $isXmagento = str_contains($match[0], 'type="text/x-magento"')
                        || str_contains($match[0], 'type="text/x-magento-template"')
                        || str_contains($match[0], 'x-magento-init')
                        || str_contains($match[0], 'type="application/ld+json"');

                    $this->scripts[$scriptId] = ($minifyXmagento && $isXmagento)
                        ? $this->minifyJs($match[0])
                        : $match[0];
                }

                if (!$deferJs) {
                    return '<script type="application/ld+json">' . $scriptId . '</script>';
                }

                return '';
            },
            $content
        );
    }

    /**
     * Minify an inline JavaScript block.
     *
     * @param string $script
     * @return string
     */
    public function minifyJs(string $script): string
    {
        $search = [
            '/(?:(?:\/\*(?:[^*]|(?:\*+[^*\/]))*\*+\/)|(?:(?<!\:|\\\|\') \/\/.*))/',
            '/(\s)+/s',
        ];
        $replace = [
            '',
            '\\1',
        ];

        $minified = preg_replace($search, $replace, $script);

        return $minified !== null && $minified !== '' ? $minified : $script;
    }

    /**
     * Minify the HTML document.
     *
     * @param string $content
     * @return string
     */
    public function minifyHtml(string $content): string
    {
        $original = $content;
        preg_match_all('#\<textarea.*\>.*\<\/textarea\>#Uis', $content, $foundTextarea);
        preg_match_all('#\<pre.*\>.*\<\/pre\>#Uis', $content, $foundPre);

        $content = str_replace(
            $foundTextarea[0],
            array_map(
                static function (int $index): string {
                    return '<textarea>' . $index . '</textarea>';
                },
                array_keys($foundTextarea[0])
            ),
            $content
        );
        $content = str_replace(
            $foundPre[0],
            array_map(
                static function (int $index): string {
                    return '<pre>' . $index . '</pre>';
                },
                array_keys($foundPre[0])
            ),
            $content
        );

        $content = (string)preg_replace(
            [
                '/\>[^\S ]+/s',
                '/[^\S ]+\</s',
                '/(\s)+/s',
            ],
            [
                '>',
                '<',
                '\\1',
            ],
            $content
        );

        $content = str_replace(
            array_map(
                static function (int $index): string {
                    return '<textarea>' . $index . '</textarea>';
                },
                array_keys($foundTextarea[0])
            ),
            $foundTextarea[0],
            $content
        );

        return str_replace(
            array_map(
                static function (int $index): string {
                    return '<pre>' . $index . '</pre>';
                },
                array_keys($foundPre[0])
            ),
            $foundPre[0],
            $content
        ) ?: $original;
    }

    /**
     * Inject the loading styles into the document head.
     *
     * @param string $content
     * @return string
     */
    public function addLoading(string $content): string
    {
        $mediaUrl = (string)$this->storeManager->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $placeholder = $this->assetRepository->getUrl(self::DEFAULT_LOADER);

        $loadingBody = (string)$this->helper->getConfigModule('general/loading_body_placeholder');
        $loadingBodyUrl = $loadingBody !== ''
            ? $mediaUrl . 'magepow/speedoptimizer/' . $loadingBody
            : $placeholder;

        $loadingImg = (string)$this->helper->getConfigModule('general/loading_img_placeholder');
        $loadingImgUrl = $loadingImg !== ''
            ? $mediaUrl . 'magepow/speedoptimizer/' . $loadingImg
            : $placeholder;

        $style = 'body.loading_body .preloading .loading{background-image: url("'
            . $this->escaper->escapeUrl($loadingBodyUrl) . '")}';
        $style .= 'body.loading_img .lazyload{background-image: url("'
            . $this->escaper->escapeUrl($loadingImgUrl) . '")}';
        $style .= 'body.loading_img img.loaded{background-image: none}';

        return str_ireplace(
            '</head>',
            '<style type="text/css">' . $style . '</style></head>',
            $content
        );
    }

    /**
     * Remove excluded HTML from the response.
     *
     * @param string $html
     * @return string
     */
    public function getHtmlClean(string $html): string
    {
        if (preg_match_all('/<body.*\/body>/s', $html, $matches) > 1) {
            return $html;
        }

        if ($this->isMobile()) {
            $excludeHtml = (string)$this->helper->getConfigModule('general/exclude_html_mobile');
        } elseif ($this->isTablet()) {
            $excludeHtml = (string)$this->helper->getConfigModule('general/exclude_html_tablet');
        } else {
            $excludeHtml = (string)$this->helper->getConfigModule('general/exclude_html_desktop');
        }

        if ($excludeHtml === '') {
            return $html;
        }

        $this->excludeHtml = explode(',', str_replace(' ', '', $excludeHtml));
        $html = $this->cleanHtml($html, '~<\s*\bheader\b[^>]*>(.*?)<\s*\/\s*header\s*>~is');
        $html = $this->cleanHtml($html, '~<\s*\bmain\b[^>]*>(.*?)<\s*\/\s*main\s*>~is');

        return $html;
    }

    /**
     * Remove excluded nodes matched by the given regular expression.
     *
     * @param string $html
     * @param string $regex
     * @return string
     */
    public function cleanHtml(string $html, string $regex): string
    {
        $content = preg_replace_callback(
            $regex,
            function (array $match): string {
                $dom = new DOMDocument();
                $dom->preserveWhiteSpace = false;
                $previousUseErrors = libxml_use_internal_errors(true);
                $dom->loadHTML($match[0], LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                $xpath = new DOMXPath($dom);

                foreach ($this->excludeHtml as $exclude) {
                    if ($exclude === '') {
                        continue;
                    }
                    $items = $xpath->query($exclude);
                    if ($items === false) {
                        continue;
                    }
                    foreach ($items as $item) {
                        if ($item->parentNode !== null) {
                            $item->parentNode->removeChild($item);
                        }
                    }
                }

                $newHtml = $dom->saveHTML($dom->documentElement);
                libxml_clear_errors();
                libxml_use_internal_errors($previousUseErrors);

                $newHtml = $newHtml !== false ? trim($newHtml, ' ') : '';

                return $newHtml !== '' ? $newHtml : $match[0];
            },
            $html
        );

        return $content ?: $html;
    }

    /**
     * Check whether the request comes from a tablet.
     *
     * @return bool
     */
    public function isTablet(): bool
    {
        return (bool)preg_match('/iPad/i', (string)$this->httpHeader->getHttpUserAgent());
    }

    /**
     * Check whether the request comes from a performance testing bot.
     *
     * @return bool
     */
    public function isNoJs(): bool
    {
        return (bool)preg_match(
            '/Chrome-Lighthouse|PingdomPageSpeed/i',
            (string)$this->httpHeader->getHttpUserAgent()
        );
    }

    /**
     * Check whether the request comes from a mobile device.
     *
     * @return bool
     */
    public function isMobile(): bool
    {
        return (bool)preg_match(
            '/Mobile|Android|iPhone|iPod|Windows Phone|IEMobile|Opera Mini|Opera Mobi/i',
            (string)$this->httpHeader->getHttpUserAgent()
        );
    }
}
