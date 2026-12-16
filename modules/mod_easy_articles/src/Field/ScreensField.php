<?php

/**
 * @package    Easy Articles
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Easy\Module\EasyArticles\Site\Field;

use Easy\Module\EasyArticles\Site\Helper\Screens;
use Exception;
use Joomla\CMS\Form\Field\SubformField;
use Joomla\CMS\Language\Text;
use Joomla\Registry\Registry;
use SimpleXMLElement;
use UnexpectedValueException;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The module's list of screens: Joomla's repeatable subform over Screens.
 *
 * The form of a module that holds no list shows the screens it works with; a list whose rows were all removed stays
 * empty. A row that cannot be used is refused at the save with the reason. look-editor.js reads the rows as they stand
 * in the form, so the card settings follow them before a save.
 *
 *     <field name="screens" type="screens" formsource="..." multiple="true" min="0" max="6"/>
 *
 * @since  3.0.0
 */
class ScreensField extends SubformField
{
    /**
     * @var string
     * @since  3.0.0
     */
    protected $type = 'Screens';

    /**
     * Attach the field to its form, with the default screens when the form holds no list.
     *
     * @param SimpleXMLElement $element The field's element.
     * @param mixed $value The list, '' or [] when it was emptied.
     * @param string|null $group The field's group.
     *
     * @return bool
     *
     * @since  3.0.0
     */
    public function setup(SimpleXMLElement $element, $value, $group = null)
    {
        $path = ($group ? $group . '.' : '') . $element['name'];

        if (!$this->form->getData()->exists($path)) {
            $value = array_map(static fn (array $row): array => array_replace($row, ['name' => Text::_($row['name'])]), Screens::DEFAULTS);
        }

        return parent::setup($element, $value, $group);
    }

    /**
     * Filter the posted rows, each with a key of its own.
     *
     * @param mixed $value The posted rows; '' when the list was emptied.
     * @param string|null $group The group being filtered.
     * @param Registry|null $input The whole submission.
     *
     * @return array The rows; [] for an emptied list.
     *
     * @since  3.0.0
     */
    public function filter($value, $group = null, ?Registry $input = null)
    {
        return Screens::stored((array) parent::filter($value, $group, $input));
    }

    /**
     * Refuse a list with a row that cannot be used.
     *
     * @param mixed $value The filtered rows.
     * @param string|null $group The group being validated.
     * @param Registry|null $input The whole submission, filtered.
     *
     * @return bool|Exception True, or what is wrong.
     *
     * @since  3.0.0
     */
    public function validate($value, $group = null, ?Registry $input = null)
    {
        $refusals = Screens::refusals((array) $value);

        return $refusals === [] ? parent::validate($value, $group, $input) : new UnexpectedValueException(implode(' ', $refusals));
    }
}
