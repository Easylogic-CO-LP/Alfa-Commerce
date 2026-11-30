<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Site\Service\Catalog\LabelSlots;
use Joomla\CMS\Form\Field\ListField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * Where a label sits: the slots a badge may take on a catalogue card (context="list") or on the product page
 * (context="item"), the same list wherever a label or a discount's sale tag is set up ({@see LabelSlots}). With
 * none="LANGUAGE_KEY" an empty choice leads: the label is not shown in that context.
 *
 *   <field name="list_slot" type="labelslot" context="list" none="COM_ALFA_LABEL_SLOT_NONE" default="image" label="..." />
 *   <field name="item_slot" type="labelslot" context="item" none="COM_ALFA_LABEL_SLOT_NONE" default="image" label="..." />
 *
 * @since  2.3.0
 */
class LabelslotField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Labelslot';

    /**
     * The options: the empty choice when asked for, then the context's slots that have a place for a badge, the image
     * first.
     *
     * @return object[]
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $none = trim((string) ($this->element['none'] ?? ''));

        if ($none !== '') {
            $options[] = HTMLHelper::_('select.option', '', Text::_($none));
        }

        foreach (LabelSlots::of(isListing: (string) ($this->element['context'] ?? '') !== 'item') as $slot => $text) {
            $options[] = HTMLHelper::_('select.option', $slot, Text::_($text));
        }

        return $options;
    }
}
