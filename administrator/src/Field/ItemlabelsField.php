<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\RecordPickerPolicy;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelCorner;
use Alfa\Component\Alfa\Site\Service\Catalog\Labels;
use Alfa\Component\Alfa\Site\Service\Catalog\LabelSlots;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;

/**
 * The product's Labels tab's tick table: a row per label of the Labels screen, in their order, each with a tick (the
 * product shows it), a place on the card, a place on the product page and a corner of the image for this product ('' =
 * the label's own). Each row states the label's own places, so the table names what "as the label" means and offers
 * the corner only where the label sits in the image. The value is by label id: {on, corner, list_slot, item_slot}
 * (ItemLabels::formValue(), ItemLabels::posted()).
 *
 * The labels are listed by the one rule of the record pickers (RecordPickerPolicy): a published one plainly, an
 * unpublished one or one outside its dates marked, so products are ticked before its day, and an archived or trashed
 * one only while the product ticks it, marked: a save keeps it, and unticking it takes it off.
 *
 *   <field name="labels" type="itemlabels" filter="array" label="..." />
 *
 * @since  2.3.0
 */
class ItemlabelsField extends FormField
{
    /**
     * The field type.
     *
     * @var string
     * @since  2.3.0
     */
    protected $type = 'Itemlabels';

    /**
     * The layout: a table of the labels, their ticks, their places and their corners.
     *
     * @var string
     * @since  2.3.0
     */
    protected $layout = 'form.field.itemlabels';

    /**
     * The renderer of com_alfa's layout, whichever component the page that draws the form is: the template's
     * html/layouts/com_alfa first, then the component's layouts.
     *
     * @param string $layoutId The layout.
     *
     * @since  2.3.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        $renderer = parent::getRenderer($layoutId);
        $renderer->setComponent('com_alfa');
        $renderer->setClient('admin');

        return $renderer;
    }

    /**
     * The input: the layout.
     *
     * @return string
     *
     * @since  2.3.0
     */
    protected function getInput()
    {
        return $this->getRenderer($this->layout)->render($this->getLayoutData());
    }

    /**
     * The layout's data: the rows (id, name, colours, the label's own card and product page places, '' where it is not
     * shown, its own corner, the words of its state, '' for a label published within its dates), the places of the card
     * and of the product page to choose from, by value with their names, the corners to choose from, and the value by
     * label id.
     *
     * @return array<string, mixed>
     *
     * @since  2.3.0
     */
    protected function getLayoutData()
    {
        $value = [];

        foreach ((array) $this->value as $labelId => $choice) {
            $choice = (array) $choice;
            $value[(int) $labelId] = [
                'on' => (int) !empty($choice['on']),
                'corner' => (string) ($choice['corner'] ?? ''),
                'list_slot' => (string) ($choice['list_slot'] ?? ''),
                'item_slot' => (string) ($choice['item_slot'] ?? ''),
            ];
        }

        $rows = [];

        foreach (Labels::all() as $id => $record) {
            $reason = RecordPickerPolicy::stateReason(state: $record->state, publishUp: $record->publish_up, publishDown: $record->publish_down);

            if (!RecordPickerPolicy::lists(reason: $reason, held: ($value[(int) $id]['on'] ?? 0) === 1)) {
                continue;
            }

            $label = $record->label;
            $rows[] = [
                'id' => (int) $id,
                'name' => $label->name,
                'bg' => $label->bg,
                'color' => $label->color,
                'card' => $label->shownOn(true) ? $label->slotFor(true)->value : '',
                'page' => $label->shownOn(false) ? $label->slotFor(false)->value : '',
                'corner' => $label->corner->value,
                'mark' => RecordPickerPolicy::words($reason),
            ];
        }

        $slots = [];
        $cardSlots = [];

        foreach (LabelSlots::of(isListing: false) as $slot => $text) {
            $slots[$slot] = Text::_($text);
        }

        foreach (LabelSlots::of(isListing: true) as $slot => $text) {
            $cardSlots[$slot] = Text::_($text);
        }

        $corners = [];

        foreach (LabelCorner::cases() as $corner) {
            $corners[$corner->value] = Text::_($corner->text());
        }

        return array_merge(parent::getLayoutData(), [
            'rows' => $rows,
            'slots' => $slots,
            'cardSlots' => $cardSlots,
            'corners' => $corners,
            'value' => $value,
        ]);
    }
}
