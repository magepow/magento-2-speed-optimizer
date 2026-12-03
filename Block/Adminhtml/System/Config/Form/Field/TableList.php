<?php
/**
 * Copyright © Magepow. All rights reserved.
 * See LICENSE for license details.
 */
declare(strict_types=1);

namespace Magepow\SpeedOptimizer\Block\Adminhtml\System\Config\Form\Field;

use Magento\Config\Block\System\Config\Form\Field;
use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Renders the cleanup table list as a tall text area.
 */
class TableList extends Field
{
    /**
     * Number of visible text area rows.
     */
    private const ROWS = 12;

    /**
     * @inheritdoc
     */
    public function render(AbstractElement $element): string
    {
        $element->setRows(self::ROWS);

        return parent::render($element);
    }
}
