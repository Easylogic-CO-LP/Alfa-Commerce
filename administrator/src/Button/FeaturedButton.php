<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Button;

\defined('_JEXEC') or die;

use Joomla\CMS\Button\FeaturedButton as JoomlaFeaturedButton;
use Joomla\CMS\Language\Text;

/**
 * The star of a list whose records can be featured (products, categories, manufacturers): Joomla's featured button,
 * which draws it and posts the row's task, with words of the component's own. Joomla's words name an article in some
 * languages, and here a product, a category or a manufacturer is featured. A click runs the list's featured or
 * unfeatured task on its row ({@see \Alfa\Component\Alfa\Administrator\Controller\Traits\HasFeaturedTasks}).
 *
 *     echo (new FeaturedButton())->render((int) $item->featured, $i, ['task_prefix' => 'items.', 'disabled' => !$canChange]);
 *
 * @since  2.3.0
 */
final class FeaturedButton extends JoomlaFeaturedButton
{
    /**
     * The two states: not featured, where a click features the row, and featured, where a click takes it off.
     *
     * @return void
     *
     * @since  2.3.0
     */
    protected function preprocess()
    {
        $this->addState(
            value:   0,
            task:    'featured',
            icon:    'icon-unfeatured',
            title:   Text::_('COM_ALFA_FEATURED_TOGGLE'),
            options: ['tip_title' => Text::_('COM_ALFA_FEATURED_NO')],
        );
        $this->addState(
            value:   1,
            task:    'unfeatured',
            icon:    'icon-color-featured icon-star',
            title:   Text::_('COM_ALFA_FEATURED_TOGGLE'),
            options: ['tip_title' => Text::_('COM_ALFA_FEATURED_YES')],
        );
    }
}
