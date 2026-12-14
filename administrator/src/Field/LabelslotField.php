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
use Joomla\CMS\Form\Form;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use SimpleXMLElement;

/**
 * Where a label sits: the slots a badge may take on a catalogue card (context="list") or on the product page
 * (context="item"), the same list wherever a label or a discount's sale tag is set up ({@see LabelSlots}). With
 * none="LANGUAGE_KEY" an empty choice comes last, after the real places, as a section's placement list has it: Not
 * shown automatically, the label drawn nowhere by itself in that context, kept in the product's labels for a template
 * override (Labels::carried()). That choice is kept as it was
 * posted and as it is stored, though the field's default names a slot: Joomla's form reads an empty value as a value
 * not given and hands a field its default in its place, which would turn Not shown automatically into the default slot.
 *
 *   <field name="list_slot" type="labelslot" context="list" none="COM_ALFA_LABEL_SLOT_NONE" default="image" label="..." />
 *   <field name="item_slot" type="labelslot" context="item" none="COM_ALFA_LABEL_SLOT_NONE" default="image" label="..." />
 *
 * @since  3.0.0
 */
class LabelslotField extends ListField
{
    /**
     * The field type.
     *
     * @var string
     * @since  3.0.0
     */
    protected $type = 'Labelslot';

    /**
     * The options: the context's slots that have a place for a badge, the image first, then the empty choice when asked
     * for, last, as a section's placement list ends with Not shown automatically.
     *
     * @return object[]
     *
     * @since  3.0.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();

        foreach (LabelSlots::of(isListing: (string) ($this->element['context'] ?? '') !== 'item') as $slot => $text) {
            $options[] = HTMLHelper::_('select.option', $slot, Text::_($text));
        }

        $none = trim((string) ($this->element['none'] ?? ''));

        if ($none !== '') {
            $options[] = HTMLHelper::_('select.option', '', Text::_($none));
        }

        return $options;
    }

    /**
     * The field as the form draws it: a stored or posted empty choice shows as Not shown automatically, not as the
     * default slot.
     *
     * @param SimpleXMLElement $element The field's XML element.
     * @param mixed $value The value the form hands the field (its default in place of an empty one).
     * @param string|null $group The field's group.
     *
     * @since  3.0.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        if (!parent::setup($element, $value, $group)) {
            return false;
        }

        if ($this->offersNone() && $this->form instanceof Form && self::givenEmpty(data: $this->form->getData(), path: $this->dataPath())) {
            $this->value = '';
        }

        return true;
    }

    /**
     * The posted choice: Not shown automatically is kept empty, not saved as the default slot.
     *
     * @param mixed $value The value the form's filter hands the field (its default in place of an empty one).
     * @param string|null $group The field's group.
     * @param Registry|null $input The data being filtered, as posted.
     *
     * @return mixed
     *
     * @since  3.0.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        if ($this->offersNone() && $input !== null && self::givenEmpty(data: $input, path: $this->dataPath())) {
            return '';
        }

        return parent::filter($value, $group, $input);
    }

    /**
     * Whether the field offers the empty choice (none="...").
     *
     * @since  3.0.0
     */
    private function offersNone(): bool
    {
        return trim((string) ($this->element['none'] ?? '')) !== '';
    }

    /**
     * Where the field's value lies in the form's data: the names of its fields groups in the form's XML, then its own.
     *
     * @since  3.0.0
     */
    private function dataPath(): string
    {
        $groups = array_map('strval', $this->element->xpath('ancestor::fields[@name]/@name') ?: []);

        return implode('.', [...$groups, (string) $this->element['name']]);
    }

    /**
     * Whether the data holds the path with an empty text: given and empty, not left out. The registry answers a
     * default for both, so only a path it holds and answers nothing for is an empty value.
     *
     * @param Registry $data The form's data.
     * @param string $path The value's path in it.
     *
     * @since  3.0.0
     */
    private static function givenEmpty(Registry $data, string $path): bool
    {
        return $data->exists($path) && $data->get($path) === null;
    }
}
