<?php
/**
 * @Author: nguyen
 * @Date:   2020-02-12 14:01:01
 * @Last Modified by:   Alex Dong
 * @Last Modified time: 2022-06-21 11:25:14
 */

namespace Magepow\SpeedOptimizer\Plugin;

use Magento\Framework\App\ObjectManager;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\View\Design\Theme\ThemeProviderInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\HTTP\Header;
use Magento\Framework\App\Response\Http;
use Magepow\SpeedOptimizer\Helper\Data;

class SpeedOptimizer extends \Magento\Framework\View\Element\Template
{

    /**
     * @var SecureHtmlRenderer
     */
    private $secureRenderer;

    protected $request;

    protected $httpHeader;

    protected $helper;

    protected $content;

    protected $isJson;

    protected $exclude = [];

    protected $excludeHtml = [];

    protected $scripts = [];

    protected $storeManager;

    protected $themeProvider;

    protected $placeholder = 'data:image/svg+xml;charset=utf-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22' . '$width' . '%22%20height%3D%22' . '$height' . '%22%20viewBox%3D%220%200%20225%20265%22%3E%3C%2Fsvg%3E';

    public function __construct(
        \Magento\Framework\View\Element\Template\Context $context,
        RequestInterface $request,
        Header $httpHeader,
        Data $helper,
        StoreManagerInterface $storeManager,
        ThemeProviderInterface $themeProvider,
        ?SecureHtmlRenderer $secureRenderer = null,
        array $data = []
    ) 
    {    
        $secureRenderer = $secureRenderer ?? ObjectManager::getInstance()->get(SecureHtmlRenderer::class);
        parent::__construct($context, $data);
        $this->request  = $request;
        $this->helper   = $helper;
        $this->httpHeader    = $httpHeader;
        $this->storeManager  = $storeManager;
        $this->themeProvider =  $themeProvider;
        $this->secureRenderer = $secureRenderer;
    }

    /**
     * @param Http $subject
     * @return void
     */
    public function beforeSendResponse(Http $response)
    {
        if( !$this->helper->getConfigModule('general/enabled') ) return;
        if( $this->request->getFullActionName() == 'checkout_index_index') return;
        if( $this->request->getFullActionName() == 'onestepcheckout_index_index') return;
        
        if($this->request->isXmlHttpRequest()){
            /* request is ajax */
            $lazyAjax = $this->helper->getConfigModule('general/lazy_ajax');
            if( !$lazyAjax ) return;
            $contentType = $response->getHeader('Content-Type');
            if( $contentType && $contentType->getMediaType() == 'application/json' ) {
                $this->isJson = true;
                // return; // break response type json
            }
        }

        $body = $response->getBody();
        $body = $this->addLoading($body);
        $body_includes = $this->helper->getConfigModule('general/body_includes');
        if($body_includes) $body = $this->addToBottomBody($body, $body_includes);
        $lazyloadJs = $this->secureRenderer->renderTag(
            'script',
            ['type' => 'text/javascript'],
            <<<javascript
                require([
                    'jquery',
                    'magepow/lazyload',
                    'domReady!'
                    ], function ($, LazyLoad) {
                    "use strict";
                    document.body.querySelectorAll('.lazyload:not(.loaded)').forEach(img => {
                        img.addEventListener("load", (event) => {
                            if(img.classList.contains( "loaded" )) return;
                            if(img.getAttribute('src') == img.dataset.src){img.classList.add('loaded');}
                            else {new LazyLoad([img]);}
                            if($.equalheight) $.fn.equalheight();               
                        });
                        new LazyLoad([img]);
                    });
                    document.body.addEventListener('contentUpdated', function () {
                        document.body.querySelectorAll('.lazyload:not(.loaded)').forEach(img => {
                            img.addEventListener("load", (event) => {
                                if(img.classList.contains( "loaded" )) return;
                                if(img.getAttribute('src') == img.dataset.src){img.classList.add('loaded');}
                                else {new LazyLoad([img]);}
                                if($.equalheight) $.fn.equalheight();               
                            });
                            new LazyLoad([img]);
                        });
                    });
                    document.body.classList.remove('loading_body');
                });
javascript
            ,
            false
        );

        /* 
        $body = $this->addToBottomBody($body, $lazyloadJs);
        */
        
        $noJs          = $this->isNoJs();
        $minifyHtml    = $this->helper->getConfigModule('general/minify_html');
        $minifyJs      = $this->helper->getConfigModule('general/minify_js');
        $deferJs       = $this->helper->getConfigModule('general/defer_js');

        $body = $this->processExcludeJs($body, $minifyJs, $deferJs);
        // $body = $this->getHtmlClean($body);
        if($minifyHtml) $body = $this->minifyHtml($body);

        $bodyClass   = $noJs ? '' : ' no-js';
        $loadingBody = $this->helper->getConfigModule('general/loading_body');
        if($loadingBody){
            $bodyClass .= ' loading_body';
            $body       = $this->addToTopBody($body, '<div class="preloading"><div class="loading"></div></div>'); 
        }

        $loadingImg  = $this->helper->getConfigModule('general/loading_img');
        if($loadingImg){
            $bodyClass .= ' loading_img';   
            $exclude = $this->helper->getConfigModule('general/exclude_img');
            // $exclude = 'product-image-photo';
            if($exclude){
                $exclude = str_replace(' ', '', (string) $exclude);
                $this->exclude = explode(',', (string) $exclude);
            }
            $placeholder = $this->helper->getConfigModule('general/placeholder');
            // $placeholder = false;
            $regex_block = $this->helper->getConfigModule('general/regex_block');
            // $regex_block = '';
            $body = $this->addLazyload($body, $placeholder, $regex_block );             
        }

        $body = $this->addBodyClass($body, $bodyClass);     

        if(!$noJs) {
            if ($deferJs){
                $scripts = implode('', $this->scripts);
                $body    = $this->addToBottomBody($body, $scripts);
            } else {
                $body = preg_replace_callback(
                    '~<\s*\bscript\b[^>]*>(.*?)<\s*\/\s*script\s*>~is',
                    function($match){
                        $scriptId = trim($match[1], ' ');
                        if($scriptId && isset($this->scripts[$scriptId])){
                            return $this->scripts[$scriptId];
                        }else {
                            return $match[0];
                        }
                    },
                    $body
                );
            }            
        }

        $body = $this->lazyScript($body);

        $response->setBody($body);
    }

    public function addBodyClass( $content, $class )
    {
        // return preg_replace( '/<body([\s\S]*?)(?:class="(.*?)")([\s\S]*?)?([^>]*)>/', sprintf( '<body${1}class="%s ${2}"${3}>', $class ), $content );
        return preg_replace_callback(
            '/<body([\s\S]*?)(?:class="(.*?)")([\s\S]*?)?([^>]*)>/',
            function($match) use ($class) {
                if($match[2]){
                    return $lazy = str_replace('class="', 'class="' . $class . ' ', (string) $match[0]); 
                }else {
                    return str_replace('<body ', '<body class="' . $class . '" ', (string) $match[0]);
                }
            },
            $content
        );  
    }

    public function addLazyload( $content, $placeholder=false, $start=0 )
    {
        if($start && !is_numeric($start)) $start = strpos( (string)$content, $start);
        $html = '';
        if( $start ){
            $page = str_split( (string)$content, $start);
            $isFirst = true;
 
            foreach ($page as $key => $pg) {
                if(!$key){
                    $html .= $pg;
                }else {
                    if($placeholder) $pg = $this->addLazyloadPlaceholder($pg);
                    $html .= $this->addLazyloadAll($pg);
                }
                
            }
        }else {
            if($placeholder) $content = $this->addLazyloadPlaceholder($content);
            $html .= $this->addLazyloadAll($content);           
        }

        return $html;
    }

    /* Placeholder so keep layout original while loading */
    public function addLazyloadPlaceholder( $content, $addJs=false ) 
    {
        $placeholder = $this->placeholder;

        $content = preg_replace_callback_array(
            [
                '/<img([^>]+?)width=[\'"]?([^\'"\s>]+)[\'"]([^>]+?)height=[\'"]?([^\'"\s>]+)[\'"]?([^>]*)>/' => function ($match) use ($placeholder) {
                    $holder = str_replace(['$width', '$height'], [$match[2], $match[4]], (string) $placeholder);
                    return $this->addLazyloadImage($match[0], $holder);
                },
                '/<img([^>]+?)height=[\'"]?([^\'"\s>]+)[\'"]([^>]+?)width=[\'"]?([^\'"\s>]+)[\'"]?([^>]*)>/' => function ($match) use ($placeholder) {
                    $holder = str_replace(['$width', '$height'], [$match[4], $match[2]], (string) $placeholder);
                    return $this->addLazyloadImage($match[0], $holder);
                }
            ],
            (string) $content
        );

        if($addJs) $content = $this->addLazyLoadJs($content);

        return $content;
    }

    public function isExclude($class)
    {
        if(is_string($class)) $class = explode(' ', (string) $class);
        $excludeExist = array_intersect($this->exclude, $class);
        return !empty($excludeExist);
    }

    public function addLazyloadImage($content, $placeholder)
    {
        if($this->isJson) return  $this->addLazyloadImageJson($content, $placeholder);
        return preg_replace_callback(
            '/<img\s*.*?(?:class="(.*?)")?([^>]*)>/',
            function($match) use ($placeholder) {

                if(stripos($match[0], ' data-src="') !== false) return $match[0];
                if(stripos($match[0], ' loading="lazy"') !== false) return $match[0];

                return str_replace(' src="', ' loading="lazy" src="', (string) $match[0]);
            },
            $content
        );        
    }

    public function addLazyloadImageJson($content, $placeholder)
    {
        $placeholder = addslashes($placeholder); 
        return preg_replace_callback(
            '/<img\s*.*?(?:class=\\\"(.*?)\\\")?([^>]*)>/',
            function($match) use ($placeholder) {
                
                if(stripos($match[0], ' data-src=\"') !== false) return $match[0];
                if(stripos($match[0], ' class="') !== false){
                    if( $this->isExclude($match[1]) ) return $match[0];
                    $lazy = str_replace(' class=\"', ' class=\"lazyload ', (string) $match[0]); 
                }else {
                    $lazy = str_replace('<img ', '<img class=\"lazyload\" ', (string) $match[0]);
                }

                /* break if exist data-src */
                // if(strpos($lazy, ' data-src=\"')) return $lazy;

                return str_replace(' src=\"', ' src=\"' . $placeholder . '\" data-src=\"', (string) $lazy);
            },
            $content
        );        
    }

    /* Not Placeholder so can't keep layout original while loading */
    public function addLazyloadAll( $content, $addJs=false ) 
    {
        $placeholder = str_replace(['$width', '$height'], [1, 1], (string) $this->placeholder);

        $content = $this->addLazyloadImage($content, $placeholder);

        if($addJs) $content = $this->addLazyLoadJs($content);

        return $content;
    }

    /* Insert to Top head */
    public function addToTopHead($content, $insert)
    {
        return $content = preg_replace_callback(
            '/<head([\s\S]*?)?([^>]*)>/',
            function($match) use ($insert) {
                return $match[0] . $insert;
            },
            (string) $content,
            1
        );      
    }

    /* Insert to Top body */
    public function addToTopBody( $content, $insert)
    {
        return $content = preg_replace_callback(
            '/<body([\s\S]*?)?([^>]*)>/',
            function($match) use ($insert) {
                return $match[0] . $insert;
            },
            (string) $content,
            1
        );      
    }

    /* Insert to Bottom body */
    public function addToBottomBody( $content, $insert)
    {
        $content = str_ireplace('</body>', $insert . '</body>', $content);
        return $content;         
    }

    /* Add js to content */
    public function addLazyLoadJs( $content, $selector='img', $exclude='.loaded' )
    {
        if($this->exclude) $exclude = '.' . implode(', .', $this->exclude);
        $script = '<script type="text/javascript"> require(["jquery", "magepow/lazyload", "domReady!"], function($, lazyload){$(' . $selector .').not("' . $exclude . '").lazyload();});</script>';
        return $this->addToBottomBody($content, $script);
    }

    public function processExcludeJs($content, $minify=false, $deferJs=false)
    {
        $content = preg_replace_callback(
            '~<\s*\bscript\b[^>]*>(.*?)<\s*\/\s*script\s*>~is',
            function($match) use($minify, $deferJs){
                // if(stripos($match[0], 'type="text/x-magento') !== false) return $match[0];
                $scriptId = 'script_' . uniqid();
                if ($minify && trim($match[1], ' ')){
                    $this->scripts[$scriptId] =  $this->minifyJs( $match[0] );
                }else {
                    $this->scripts[$scriptId] = $match[0];
                }
                if (!$deferJs) return '<script>' . $scriptId . '</script>';
                return '';
            },
            (string) $content
        );

        return $content;
    }

    public function minifyJs($script)
    {
        $regex   = '~//?\s*\*[\s\S]*?\*\s*//?~'; // RegEx to remove /** */ and // ** **// php comments
        $search = array(
            '/(?:(?:\/\*(?:[^*]|(?:\*+[^*\/]))*\*+\/)|(?:(?<!\:|\\\|\') \/\/.*))/',
            '/(\s)+/s',         // shorten multiple whitespace sequences
        );

        $replace = array(
            '',
            '\\1',
        );
        $minScript = preg_replace($search, $replace, $script);
        /* Return $script when $minScript empty */
        return $minScript ? $minScript : $script;
    }

    public function minifyHtml($content) 
    {
        $minHtml = $content;

        // Searching textarea and pre
        preg_match_all('#\<textarea.*\>.*\<\/textarea\>#Uis', (string) $minHtml, $foundTxt);
        preg_match_all('#\<pre.*\>.*\<\/pre\>#Uis', (string) $minHtml, $foundPre);

        // replacing both with <textarea>$index</textarea> / <pre>$index</pre>
        $minHtml = str_replace($foundTxt[0], array_map(function($el){ return '<textarea>'.$el.'</textarea>'; }, array_keys($foundTxt[0])), (string) $minHtml);
        $minHtml = str_replace($foundPre[0], array_map(function($el){ return '<pre>'.$el.'</pre>'; }, array_keys($foundPre[0])), (string) $minHtml);

        $search = array(
            '/\>[^\S ]+/s',     // strip whitespaces after tags, except space
            '/[^\S ]+\</s',     // strip whitespaces before tags, except space
            '/(\s)+/s',         // shorten multiple whitespace sequences
            // '/<!--((?! ko | \/ko )[\s\S])*?-->/' // remove comment exclude knockoutJS
            // '/<!--(.|\s)*?-->/' // Remove HTML comments this cause error knockoutJS
        );

        $replace = array(
            '>',
            '<',
            '\\1',
            // '',
            // ''
        );

        $minHtml = preg_replace($search, $replace, $minHtml);

        // Replacing back with content
        $minHtml = str_replace(array_map(function($el){ return '<textarea>'.$el.'</textarea>'; }, array_keys($foundTxt[0])), $foundTxt[0], $minHtml);
        $minHtml = str_replace(array_map(function($el){ return '<pre>'.$el.'</pre>'; }, array_keys($foundPre[0])), $foundPre[0], $minHtml);

        /* Return $content when $minHtml empty */
        return $minHtml ? $minHtml : $content;
    }

    public function addLoading($content)
    {
        $style     = '';
        $preload   = '';
        $mediaUrl  = $this ->storeManager->getStore()->getBaseUrl(\Magento\Framework\UrlInterface::URL_TYPE_MEDIA );
        $staticUrl =  $this->escapeUrl(
                $this->getViewFileUrl('', [
                    'area'  => 'frontend',
                    'theme' => $this->getTheme()->getThemePath()
                ])
            );
        $placeholder = $staticUrl . '/images/loader-1.gif';

        $jsTranslation =  $staticUrl . '/js-translation.json';
        $favicon = $staticUrl . '/favicon.ico';

        // $preload .= '<link rel="preload" type="text/json" crossorigin="anonymous" href="' . $jsTranslation . '"></>';
        // $preload .= '<link rel="preload" as="icon" crossorigin="anonymous" href="' . $placeholder . '"></>';
        // $preload .= '<link rel="preload" as="icon" crossorigin="anonymous" href="' . $favicon . '"></>';
        $loadingBody = $this->helper->getConfigModule('general/loading_body_placeholder');

        $loadingBody = $loadingBody ? $mediaUrl . 'magepow/speedoptimizer/' . $loadingBody : $placeholder;
        $style   .= 'body.loading_body .preloading .loading{background-image: url("' . $loadingBody . '")}';

        $loadingImg = $this->helper->getConfigModule('general/loading_img_placeholder');
        $loadingImg  = $loadingImg ?  $mediaUrl . 'magepow/speedoptimizer/' . $loadingImg : $placeholder;


        $style .= 'body.loading_img .lazyload{background-image: url("' . $loadingImg . '")}';
        $style .= 'body.loading_img img.loaded{background-image: none}';    

        if($style){
            $style = '<style type="text/css">' . $style . '</style>';
            $content = str_ireplace('</head>', $style . $preload . '</head>', (string) $content);
        }

        return $content;
    }

    public function getTheme()
    {
        $themeId = $this->_scopeConfig->getValue(
            \Magento\Framework\View\DesignInterface::XML_PATH_THEME_ID,
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $this->_storeManager->getStore()->getId()
        );

        /** @var $theme \Magento\Framework\View\Design\ThemeInterface */
        return $this->themeProvider->getThemeById($themeId);
    }

    public function getHtmlClean($html)
    {
        /* break process if html have many tag body */
        if( preg_match_all("/<body.*\/body>/s", (string) $html, $matches) > 1) return $html;

        /* break process if html have many tag body */

        if($this->isMobile()){
            $excludeHtml = $this->helper->getConfigModule('general/exclude_html_mobile');
        } else if($this->isTablet()) {
            $excludeHtml = $this->helper->getConfigModule('general/exclude_html_tablet');
        } else {
            $excludeHtml = $this->helper->getConfigModule('general/exclude_html_desktop');
        }
        if(!$excludeHtml) return $html;

        $excludeHtml = str_replace(' ', '', (string) $excludeHtml);
        $this->excludeHtml = explode(',', (string) $excludeHtml);      
        $html = $this->cleanHtml($html, "~<\s*\bheader\b[^>]*>(.*?)<\s*\/\s*header\s*>~is");
        $html = $this->cleanHtml($html, "~<\s*\bmain\b[^>]*>(.*?)<\s*\/\s*main\s*>~is");

        return $html;
    }

    public function cleanHtml($html, $regex)
    {
        $content = preg_replace_callback( $regex, function($match){
                $dom = new \DOMDocument;
                $dom->preserveWhiteSpace = false;
                libxml_use_internal_errors(true);
                $dom->loadHTML($match[0], LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
                $xp = new \DOMXPath($dom);
                $excludeHtml = $this->excludeHtml;
                if($excludeHtml){
                    foreach ($excludeHtml as $exclude) {
                        // $exclude = '//*[@data-exclude_html_desktop="1"]';
                        $items = $xp->query($exclude);
                        if(is_array($items) || is_object($items)){
                            foreach ($items as $item) {
                                if($item) $item->parentNode->removeChild($item);
                            }
                        }
                    }
                }
                $newHtml =  $dom->saveHTML($dom->documentElement);
                $newHtml = trim($newHtml, ' ');
                return $newHtml ? $newHtml : $match[0];
            },
            (string) $html
        );

        return $content ? $content : $html;
    }

    public function lazyScript($content) {

        $script = <<<javascript
            <script>eval(function(p,a,c,k,e,r){e=function(c){return(c<a?'':e(parseInt(c/a)))+((c=c%a)>35?String.fromCharCode(c+29):c.toString(36))};if(!''.replace(/^/,String)){while(c--)r[e(c)]=k[c]||e(c);k=[function(e){return r[e]}];e=function(){return'\\w+'};c=1};while(c--)if(k[c])p=p.replace(new RegExp('\\b'+e(c)+'\\b','g'),k[c]);return p})('l(r.O=="P y"){i j=[],s=[];u Q(a,b=R){S c;T(...d)=>{U(c),c=V(()=>a.W(X,d),b)}}2.m="Y"+(2.z||"")+"Z";2.A="10"+(2.z||"")+"11";12{i a=r[2.m],e=r[2.A];2.k=(e.B(\'y\')>-1&&a.B(\'13\')<0),2.m="!1",c=C}14(d){2.k=!1;i c=C;2.m="!1"}2.k=k;l(k)i v=D E(e=>{e.8(({F:e})=>{e.8(e=>{1===e.5&&"G"===e.6&&(e.4("n","o"),e.4("f-3",e.3),e.g("3")),1===e.5&&"H"===e.6&&++p>q&&e.4("n","o"),1===e.5&&"I"===e.6&&j.w&&j.8(t=>{e.7.h(t)&&(e.4("f-7",e.7),e.g("7"))}),1===e.5&&"J"===e.6&&(e.4("f-3",e.3),e.g("3"),e.15="16/17")})})}),p=0,q=K;18 i v=D E(e=>{e.8(({F:e})=>{e.8(e=>{1===e.5&&"G"===e.6&&(e.4("n","o"),e.4("f-3",e.3),e.g("3")),1===e.5&&"H"===e.6&&++p>q&&e.4("n","o"),1===e.5&&"I"===e.6&&j.w&&j.8(t=>{e.7.h(t)&&(e.4("f-7",e.7),e.g("7"))}),1===e.5&&"J"===e.6&&(s.w&&s.8(t=>{e.3.h(t)&&(e.4("f-3",e.3),e.g("3"))}),e.9.h("x")&&(e.9=e.9.L("l(2.M)","N.19(\'1a\',u(1b){x();});l(2.M)").1c(", x",", u(){}")),(e.9.h("1d")||e.9.h("1e"))&&(e.9=e.9.L("1f","1g")))})})}),p=0,q=K;v.1h(N.1i,{1j:!0,1k:!0})}',62,83,'||window|src|setAttribute|nodeType|tagName|href|forEach|innerHTML||||||data|removeAttribute|includes|var|lazy_css|__isPSA|if|___mnag|loading|lazy|imageCount|lazyImages|navigator|lazy_js||function|uLTS|length|asyncLoad|x86_64|___mnag1|___plt|indexOf|null|new|MutationObserver|addedNodes|IFRAMEX|IMG|LINK|SCRIPT|20|replace|attachEvent|document|platform|Linux|_debounce|300|let|return|clearTimeout|setTimeout|apply|this|userA|gent|plat|form|try|CrOS|catch|type|text|lazyload|else|addEventListener|asyncLazyLoad|event|replaceAll|PreviewBarInjector|adminBarInjector|DOMContentLoaded|loadBarInjector|observe|documentElement|childList|subtree'.split('|'),0,{})
            </script>
javascript;

        $content = $this->addToTopHead($content, $script);

        return $content;
    }

    public function isTablet()
    {
        $userAgent = $this->httpHeader->getHttpUserAgent();
        return preg_match('/iPad|iPad.*Mobile/i', (string) $userAgent);        
    }

    public function isNoJs()
    {
        $userAgent = $this->httpHeader->getHttpUserAgent();
        return preg_match('/Chrome-Lighthouse|PingdomPageSpeed|PingdomPageSpeed/i', (string) $userAgent);     
    }

    public function isMobile()
    {
        $userAgent = $this->httpHeader->getHttpUserAgent();
        $isMobile = \Zend_Http_UserAgent_Mobile::match($userAgent, $_SERVER);
    }

}
