<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Helper;

use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Store\Model\ScopeInterface;

/**
 * Configuration and page helpers for the Speed Optimizer module.
 */
class Data extends AbstractHelper
{
    /**
     * @var PageConfig
     */
    private $pageConfig;

    /**
     * @var array
     */
    private $configModule;

    /**
     * @param Context $context
     * @param PageConfig $pageConfig
     */
    public function __construct(
        Context $context,
        PageConfig $pageConfig
    ) {
        parent::__construct($context);
        $this->pageConfig = $pageConfig;
        $this->configModule = (array)$this->getConfig(strtolower((string)$this->_getModuleName()));
    }

    /**
     * Retrieve a store configuration value or the scope configuration object.
     *
     * @param string $path
     * @return mixed
     */
    public function getConfig(string $path = '')
    {
        if ($path !== '') {
            return $this->scopeConfig->getValue($path, ScopeInterface::SCOPE_STORE);
        }

        return $this->scopeConfig;
    }

    /**
     * Retrieve a node from the current module configuration array.
     *
     * @param string $path
     * @param mixed $default
     * @return mixed
     */
    public function getConfigModule(string $path = '', $default = null)
    {
        $values = $this->configModule;
        if ($path === '') {
            return $values;
        }

        $segments = explode('/', $path);
        $lastIndex = count($segments) - 1;
        $result = $default;
        foreach ($segments as $index => $segment) {
            if (!is_array($values) || !isset($values[$segment])) {
                return $default;
            }
            if ($index === $lastIndex) {
                $result = $values[$segment];
            } else {
                $values = $values[$segment];
            }
        }

        return $result;
    }

    /**
     * Add a CSS class to the page body.
     *
     * @param string $class
     * @return void
     */
    public function addBodyClass(string $class): void
    {
        $this->pageConfig->addBodyClass($class);
    }

    /**
     * Retrieve the current page layout handle.
     *
     * @return string|null
     */
    public function getPageLayout(): ?string
    {
        return $this->pageConfig->getPageLayout();
    }
}
